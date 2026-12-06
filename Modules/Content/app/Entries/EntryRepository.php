<?php

namespace Modules\Content\Entries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Content\Blueprints\Blueprint;
use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Collections\CollectionDefinition;
use Modules\Content\Collections\Collections;
use Modules\Content\Exceptions\StaleEntry;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\ResourceCatalogs;
use Modules\Content\Models\Entry;
use Modules\Content\Sites\Sites;
use Modules\Management\Models\Organisation;

/**
 * Creates, finds, saves and deletes entries.
 *
 * - An entry is created in the collection's origin site; with `propagate: true` its collection's
 *   other sites get an empty localization, published like the origin at that moment.
 * - Values pass through the field pipeline. A localization stores only the localizable fields it
 *   was given; the rest it inherits (EntryInheritance). Leaving a field out inherits it again.
 * - Every write raises `version` and only succeeds against the version the editor loaded
 *   (compare-and-swap); otherwise StaleEntry.
 * - Validation and the write share one transaction, so locks fieldtypes take while validating
 *   (such as on the assets a field refers to) hold until the values are stored.
 *
 * The `slug` field, when a blueprint has one, is stored in the `slug` column, not in `data`.
 */
final readonly class EntryRepository
{
    public const string SLUG = 'slug';

    public function __construct(
        private Collections $collections,
        private BlueprintRegistry $blueprints,
        private Sites $sites,
        private FieldPipeline $pipeline,
        private EntryInheritance $inheritance,
        private ResourceCatalogs $catalogs,
        private LocalizationOverrides $overrides,
    ) {}

    /**
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    public function create(Organisation $organisation, string $collection, array $values, bool $published = false, ?string $blueprint = null, ?int $createdBy = null): Entry
    {
        $definition = $this->collections->get($collection);
        $blueprint ??= $definition->defaultBlueprint();

        if (! $definition->hasBlueprint($blueprint)) {
            throw new InvalidArgumentException("The collection '{$collection}' has no blueprint '{$blueprint}'.");
        }

        $entry = new Entry([
            'site' => $definition->originSite(),
            'collection' => $collection,
            'blueprint' => $blueprint,
            'published' => $published,
        ]);
        $entry->organisation_id = $organisation->getKey();
        $entry->created_by = $createdBy;
        $entry->setRelation('organisation', $organisation);

        return DB::transaction(function () use ($entry, $values, $definition): Entry {
            $validated = $this->validated($entry, $values);
            $entry->fill(['data' => $validated['data'], 'slug' => $validated['slug']]);
            $this->persist($entry);

            if ($definition->propagate) {
                foreach (array_slice($definition->sites, 1) as $site) {
                    $this->persist($this->newLocalization($entry, $site, [], $this->freeSlug($entry, $site, $entry->slug)));
                }
            }

            return $entry;
        });
    }

    /**
     * Creates the localization of an origin entry in another of its collection's sites.
     *
     * @param  array<string, mixed>  $values  the fields the localization overrides
     *
     * @throws ValidationException
     */
    public function localize(Entry $origin, string $site, array $values = []): Entry
    {
        $definition = $this->collection($origin);

        if ($origin->isLocalization()) {
            throw new InvalidArgumentException('Only an origin entry can be localized.');
        }

        if (! $definition->hasSite($site) || $site === $origin->site) {
            throw new InvalidArgumentException("The entry cannot be localized into the site '{$site}'.");
        }

        if ($this->localization($origin, $site) !== null) {
            throw new InvalidArgumentException("The entry already has a localization in the site '{$site}'.");
        }

        $localization = $this->newLocalization($origin, $site, [], $origin->slug);

        return DB::transaction(function () use ($localization, $origin, $values): Entry {
            $validated = $this->validated($localization, $this->blueprint($origin)->has(self::SLUG) ? [self::SLUG => $origin->slug, ...$values] : $values);
            $localization->fill(['data' => $validated['data'], 'slug' => $validated['slug']]);

            return $this->persist($localization);
        });
    }

    /**
     * The organisation's origin entry in the collection, with its organisation set. Null for an
     * unknown id, a localization or an entry of another collection.
     */
    public function findOrigin(Organisation $organisation, string $collection, string $id): ?Entry
    {
        if (! Str::isUuid($id)) {
            return null;
        }

        $origin = Entry::query()
            ->ownedBy($organisation)
            ->where('collection', $collection)
            ->whereNull('origin_id')
            ->whereKey($id)
            ->first();
        $origin?->setRelation('organisation', $organisation);

        return $origin;
    }

    /**
     * The entry with the slug in the site. Without one there, the entry with the slug in the
     * collection's origin site. A localization that is missing or, if asked, unpublished falls
     * back to its origin.
     */
    public function find(Organisation $organisation, string $collection, string $slug, string $site, bool $publishedOnly = false): ?Entry
    {
        $definition = $this->collections->get($collection);
        $query = fn (string $site): Builder => Entry::query()
            ->ownedBy($organisation)
            ->where('collection', $collection)
            ->where('site', $site)
            ->where('slug', $slug);

        $entry = $query($site)->first();

        if ($entry !== null) {
            $chain = $this->chain($entry);
            $origin = $chain[count($chain) - 1];

            return $entry->published || ! $publishedOnly ? $entry : $this->forSite($origin, $origin->site, true);
        }

        if ($site === $definition->originSite()) {
            return null;
        }

        $origin = $query($definition->originSite())->whereNull('origin_id')->first();

        return $origin === null ? null : $this->forSite($origin, $site, $publishedOnly);
    }

    /**
     * The origin's localization in the site, falling back to the origin when there is none (or
     * no published one, if asked). Null when even the origin does not qualify: a page whose
     * origin is offline is offline in every site.
     */
    public function forSite(Entry $origin, string $site, bool $publishedOnly = false): ?Entry
    {
        if ($publishedOnly && ! $origin->published) {
            return null;
        }

        $localization = $site === $origin->site ? $origin : $this->localization($origin, $site);

        if ($localization !== null && (! $publishedOnly || $localization->published)) {
            return $localization;
        }

        return $origin;
    }

    /**
     * The organisation's origin entries in the collection with the ids, each in the site as
     * forSite() finds it, in two queries. Ids without such an entry are left out.
     *
     * @param  list<string>  $ids
     * @return array<string, array{origin: Entry, entry: Entry}> by origin id
     */
    public function manyForSite(Organisation $organisation, string $collection, array $ids, string $site, bool $publishedOnly = false): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn (string $id): bool => Str::isUuid($id))));

        if ($ids === []) {
            return [];
        }

        $origins = Entry::query()->ownedBy($organisation)->where('collection', $collection)->whereKey($ids)->whereNull('origin_id')->get();
        $localizations = Entry::query()
            ->whereIn('origin_id', $origins->modelKeys())
            ->where('site', $site)
            ->get()
            ->keyBy('origin_id');
        $found = [];

        foreach ($origins as $origin) {
            if ($publishedOnly && ! $origin->published) {
                continue;
            }

            $localization = $site === $origin->site ? $origin : $localizations->get($origin->getKey());

            $entry = $localization !== null && (! $publishedOnly || $localization->published) ? $localization : $origin;
            $found[$origin->getKey()] = ['origin' => $origin, 'entry' => $entry];
        }

        return $found;
    }

    public function localization(Entry $origin, string $site): ?Entry
    {
        return Entry::query()->where('origin_id', $origin->getKey())->where('site', $site)->first();
    }

    /**
     * Validates the values and writes them to the entry.
     *
     * @param  array<string, mixed>  $values  for a localization: the fields it overrides
     *
     * @throws ValidationException
     * @throws StaleEntry
     */
    public function save(Entry $entry, array $values, int $expectedVersion): Entry
    {
        return DB::transaction(function () use ($entry, $values, $expectedVersion): Entry {
            $validated = $this->validated($entry, $values);

            return $this->write($entry, $expectedVersion, ['data' => $validated['data'], 'slug' => $validated['slug']]);
        });
    }

    /**
     * Soft deletes the entry and, for an origin, its localizations.
     *
     * @throws StaleEntry
     */
    public function delete(Entry $entry, int $expectedVersion): void
    {
        DB::transaction(function () use ($entry, $expectedVersion): void {
            $this->write($entry, $expectedVersion, []);

            if (! $entry->isLocalization()) {
                $entry->localizations()->get()->each(fn (Entry $localization): ?bool => $localization->delete());
            }

            $entry->delete();
        });
    }

    /**
     * Runs the values through the blueprint's fields. A localization's values are checked
     * together with what it inherits, so required fields may come from the origin.
     *
     * @param  array<string, mixed>  $values
     * @return array{data: array<string, mixed>, slug: string|null}
     *
     * @throws ValidationException
     */
    public function validated(Entry $entry, array $values): array
    {
        $blueprint = $this->blueprint($entry);
        $context = $this->context($entry->organisation, $entry->site);
        $hasSlug = $blueprint->has(self::SLUG);
        $slug = $hasSlug ? ($values[self::SLUG] ?? null) : null;
        $own = $hasSlug ? array_diff_key($values, [self::SLUG => true]) : $values;
        $errors = [];
        $merged = $own;

        if ($entry->isLocalization()) {
            $chain = $this->chain($entry);
            $origin = $chain[1];
            $ancestors = array_map(fn (Entry $ancestor): array => $ancestor->data, array_slice($chain, 1));
            ['overrides' => $own, 'errors' => $errors] = $this->overrides->separate($own, $this->inheritance->resolve($ancestors, $blueprint), $blueprint, $context);

            if ($hasSlug && ! array_key_exists(self::SLUG, $values)) {
                $slug = $origin->slug;
            }

            if ($hasSlug && ! $blueprint->isLocalizable(self::SLUG)) {
                if ($slug !== null && $slug !== $origin->slug) {
                    $errors[self::SLUG][] = LocalizationOverrides::SHARED_FIELD;
                }

                $slug = $origin->slug;
            }

            $merged = $this->inheritance->resolve([$own, ...$ancestors], $blueprint);
        }

        if ($hasSlug) {
            $merged[self::SLUG] = $slug;
        }

        try {
            $processed = $this->pipeline->process($merged, $blueprint->fields, $context);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(array_merge_recursive($errors, $exception->errors()));
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $slug = $hasSlug ? ($processed[self::SLUG] ?? null) : null;
        unset($processed[self::SLUG]);

        if ($slug !== null && $this->slugTaken($entry, $entry->site, $slug)) {
            throw $this->slugTakenError();
        }

        return [
            'data' => $entry->isLocalization() ? $this->overrides->stored($processed, $own, $blueprint, $merged) : $processed,
            'slug' => $slug,
        ];
    }

    /**
     * Writes attributes (`data`, `slug`, `published`) and raises the version, if the entry still
     * has the expected version. With no attributes, only the version rises.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws StaleEntry
     * @throws ModelNotFoundException<Entry>
     */
    public function write(Entry $entry, int $expectedVersion, array $attributes): Entry
    {
        if (array_key_exists('data', $attributes)) {
            $attributes['data'] = json_encode($attributes['data'], JSON_THROW_ON_ERROR);
        }

        try {
            $updated = DB::transaction(fn (): int => Entry::query()
                ->whereKey($entry->getKey())
                ->where('version', $expectedVersion)
                ->update([...$attributes, 'version' => $expectedVersion + 1]));
        } catch (UniqueConstraintViolationException) {
            throw $this->slugTakenError();
        }

        if ($updated === 0) {
            if (! Entry::query()->whereKey($entry->getKey())->exists()) {
                throw (new ModelNotFoundException)->setModel(Entry::class, [$entry->getKey()]);
            }

            throw StaleEntry::for($entry->getKey(), $expectedVersion);
        }

        return $entry->refresh();
    }

    /**
     * The entry's values with everything it inherits, and its slug.
     *
     * @param  array<string, mixed>|null  $data  stored data to use instead of the entry's own, such as a working copy
     * @return array<string, mixed>
     */
    public function values(Entry $entry, ?array $data = null, ?string $slug = null): array
    {
        $chain = array_map(fn (Entry $ancestor): array => $ancestor->data, $this->chain($entry));
        $chain[0] = $data ?? $chain[0];
        $values = $this->inheritance->resolve($chain, $this->blueprint($entry));

        if ($this->blueprint($entry)->has(self::SLUG)) {
            $values[self::SLUG] = $data === null ? $entry->slug : $slug;
        }

        return $values;
    }

    /**
     * The entry, then its origin, up to the root origin, read fresh from the database so that
     * validation never works with an outdated origin.
     *
     * @return list<Entry>
     */
    public function chain(Entry $entry): array
    {
        $chain = [$entry];

        while (end($chain)->origin_id !== null) {
            if (count($chain) >= EntryInheritance::MAX_DEPTH) {
                throw new InvalidArgumentException('The entry has too many levels of origins.');
            }

            $current = end($chain);
            $origin = $current->origin()->withTrashed()->first();
            $chain[] = $origin ?? throw (new ModelNotFoundException)->setModel(Entry::class, [$current->origin_id]);
        }

        return $chain;
    }

    public function blueprint(Entry $entry): Blueprint
    {
        return $this->blueprints->get($this->collection($entry)->blueprintKey($entry->blueprint));
    }

    public function collection(Entry $entry): CollectionDefinition
    {
        return $this->collections->get($entry->collection);
    }

    public function context(Organisation $organisation, string $site): FieldContext
    {
        return new FieldContext($organisation, $this->sites->get($site), $this->catalogs);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function newLocalization(Entry $origin, string $site, array $data, ?string $slug): Entry
    {
        $localization = new Entry([
            'site' => $site,
            'origin_id' => $origin->getKey(),
            'collection' => $origin->collection,
            'blueprint' => $origin->blueprint,
            'published' => $origin->published,
            'slug' => $slug,
            'data' => $data,
        ]);
        $localization->organisation_id = $origin->organisation_id;
        $localization->created_by = $origin->created_by;
        $localization->setRelation('organisation', $origin->organisation);
        $localization->setRelation('origin', $origin);

        return $localization;
    }

    private function persist(Entry $entry): Entry
    {
        try {
            DB::transaction(fn (): bool => $entry->save());
        } catch (UniqueConstraintViolationException) {
            throw $this->slugTakenError();
        }

        return $entry;
    }

    private function slugTakenError(): ValidationException
    {
        return ValidationException::withMessages([self::SLUG => ['Ein anderer Eintrag in dieser Sprache hat schon diese URL.']]);
    }

    private function freeSlug(Entry $entry, string $site, ?string $slug): ?string
    {
        return $slug !== null && $this->slugTaken($entry, $site, $slug) ? null : $slug;
    }

    /**
     * Whether another entry of the collection in the site has the slug.
     */
    public function slugTaken(Entry $entry, string $site, string $slug): bool
    {
        return Entry::query()
            ->where('organisation_id', $entry->organisation_id)
            ->where('collection', $entry->collection)
            ->where('site', $site)
            ->where('slug', $slug)
            ->when($entry->exists, fn (Builder $query): Builder => $query->whereKeyNot($entry->getKey()))
            ->exists();
    }
}
