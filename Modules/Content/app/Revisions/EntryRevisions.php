<?php

namespace Modules\Content\Revisions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Enums\RevisionAction;
use Modules\Content\Exceptions\StaleEntry;
use Modules\Content\Models\Entry;
use Modules\Content\Models\Revision;
use Modules\Content\Sites\Sites;

/**
 * Drafts and revisions of entries in collections with `revisions: true`. Each localization has
 * its own working copy and history, under the key `collections/{collection}/{site}/{entry id}`.
 *
 * | Action          | Effect                                                                     |
 * |-----------------|----------------------------------------------------------------------------|
 * | save            | published entry: writes only the working copy; unpublished: the entry      |
 * | publish         | applies the working copy, publishes, records `publish`, drops the copy     |
 * | unpublish       | the same, unpublishing and recording `unpublish`                           |
 * | createRevision  | records a snapshot of the working copy (or the entry) with a message      |
 * | restore         | a revision becomes the working copy (published) or the entry (unpublished) |
 * | discard         | drops the working copy                                                     |
 *
 * Every action that changes the entry or its working copy raises the entry's version and needs
 * the version the editor loaded (StaleEntry otherwise). Delivery reads entries only, never the
 * working copy. In collections without revisions, save writes the entry and publish/unpublish
 * only switch `published`.
 */
final readonly class EntryRevisions
{
    public function __construct(private EntryRepository $entries, private Sites $sites) {}

    public function key(Entry $entry): string
    {
        return "collections/{$entry->collection}/{$entry->site}/{$entry->getKey()}";
    }

    public function enabled(Entry $entry): bool
    {
        return $this->entries->collection($entry)->revisions;
    }

    public function workingCopy(Entry $entry): ?Revision
    {
        return Revision::query()
            ->where('key', $this->key($entry))
            ->where('action', RevisionAction::Working)
            ->first();
    }

    /**
     * The revisions of the entry in its site, latest first. Working copies are not part of it.
     *
     * @return Collection<int, Revision>
     */
    public function history(Entry $entry): Collection
    {
        return Revision::query()
            ->where('key', $this->key($entry))
            ->where('action', '!=', RevisionAction::Working)
            ->orderByDesc('id')
            ->get();
    }

    /**
     * What the editor works on: the working copy if there is one, else the entry.
     *
     * @return array{data: array<string, mixed>, slug: string|null, workingCopy: bool}
     */
    public function editable(Entry $entry): array
    {
        $workingCopy = $this->workingCopy($entry);

        return [
            'data' => $workingCopy?->attributes['data'] ?? $entry->data,
            'slug' => $workingCopy !== null ? $workingCopy->attributes['slug'] : $entry->slug,
            'workingCopy' => $workingCopy !== null,
        ];
    }

    /**
     * @param  array<string, mixed>  $values  for a localization: the fields it overrides
     *
     * @throws ValidationException
     * @throws StaleEntry
     */
    public function save(Entry $entry, array $values, int $expectedVersion, ?Authenticatable $user = null): Entry
    {
        if (! $this->enabled($entry) || ! $entry->published) {
            return $this->entries->save($entry, $values, $expectedVersion);
        }

        return DB::transaction(function () use ($entry, $values, $expectedVersion, $user): Entry {
            $validated = $this->entries->validated($entry, $values);
            $entry = $this->entries->write($entry, $expectedVersion, []);
            $this->storeWorkingCopy($entry, $validated['data'], $validated['slug'], $user);

            return $entry;
        });
    }

    /**
     * Publishes the working copy (or the entry, without one), validated again: what goes live
     * must still fit the blueprint and point to things that exist. A localization goes live
     * only while its origin is.
     *
     * @throws ValidationException
     * @throws StaleEntry
     */
    public function publish(Entry $entry, int $expectedVersion, ?string $message = null, ?Authenticatable $user = null): Entry
    {
        return DB::transaction(function () use ($entry, $expectedVersion, $message, $user): Entry {
            if ($entry->origin_id !== null) {
                $origin = Entry::query()->whereKey($entry->origin_id)->sharedLock()->firstOrFail();

                if (! $origin->published) {
                    throw ValidationException::withMessages([
                        'page' => "Veröffentliche zuerst die Seite in {$this->sites->get($origin->site)->name}.",
                    ]);
                }
            }

            return $this->apply($entry, $expectedVersion, true, RevisionAction::Publish, $message, $user);
        });
    }

    /**
     * Takes the entry offline, with the working copy applied as it was saved. Nothing is
     * validated again, so an entry whose links point to something deleted since can still be
     * taken offline. If another entry has taken the working copy's slug meanwhile, the entry
     * keeps its own.
     *
     * An origin takes its published localizations offline with it, each the same way and with
     * the same message.
     *
     * @throws StaleEntry
     */
    public function unpublish(Entry $entry, int $expectedVersion, ?string $message = null, ?Authenticatable $user = null): Entry
    {
        return DB::transaction(function () use ($entry, $expectedVersion, $message, $user): Entry {
            $entry = $this->apply($entry, $expectedVersion, false, RevisionAction::Unpublish, $message, $user);

            if ($entry->origin_id === null) {
                $localizations = Entry::query()->where('origin_id', $entry->getKey())->where('published', true)->lockForUpdate()->get();

                foreach ($localizations as $localization) {
                    $this->apply($localization, $localization->version, false, RevisionAction::Unpublish, $message, $user);
                }
            }

            return $entry;
        });
    }

    /**
     * Records the working copy (or the entry, without one) as a revision. Changes neither, so
     * the version stays, but it must still be the one the editor loaded.
     *
     * @throws StaleEntry
     */
    public function createRevision(Entry $entry, int $expectedVersion, ?string $message = null, ?Authenticatable $user = null): Revision
    {
        $this->requireEnabled($entry);

        return DB::transaction(function () use ($entry, $expectedVersion, $message, $user): Revision {
            $current = Entry::query()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();

            if ($current->version !== $expectedVersion) {
                throw StaleEntry::for($entry->getKey(), $expectedVersion);
            }

            $editable = $this->editable($current);

            return $this->record($current, RevisionAction::Revision, $editable['data'], $editable['slug'], $message, $user);
        });
    }

    /**
     * @throws ValidationException when the revision no longer fits the blueprint
     * @throws StaleEntry
     */
    public function restore(Entry $entry, Revision $revision, int $expectedVersion, ?Authenticatable $user = null): Entry
    {
        $this->requireEnabled($entry);

        if ($revision->key !== $this->key($entry) || $revision->action === RevisionAction::Working) {
            throw new InvalidArgumentException('The revision does not belong to this entry.');
        }

        $values = $this->values($entry, $revision->attributes['data'], $revision->attributes['slug']);

        if (! $entry->published) {
            return $this->entries->save($entry, $values, $expectedVersion);
        }

        return DB::transaction(function () use ($entry, $values, $expectedVersion, $user): Entry {
            $validated = $this->entries->validated($entry, $values);
            $entry = $this->entries->write($entry, $expectedVersion, []);
            $this->storeWorkingCopy($entry, $validated['data'], $validated['slug'], $user);

            return $entry;
        });
    }

    /**
     * @throws StaleEntry
     */
    public function discardWorkingCopy(Entry $entry, int $expectedVersion): Entry
    {
        return DB::transaction(function () use ($entry, $expectedVersion): Entry {
            $entry = $this->entries->write($entry, $expectedVersion, []);
            $this->deleteWorkingCopy($entry);

            return $entry;
        });
    }

    private function apply(Entry $entry, int $expectedVersion, bool $published, RevisionAction $action, ?string $message, ?Authenticatable $user): Entry
    {
        if (! $this->enabled($entry)) {
            return $this->entries->write($entry, $expectedVersion, ['published' => $published]);
        }

        return DB::transaction(function () use ($entry, $expectedVersion, $published, $action, $message, $user): Entry {
            $editable = $this->editable($entry);
            $attributes = $published
                ? $this->entries->validated($entry, $this->values($entry, $editable['data'], $editable['slug']))
                : ['data' => $editable['data'], 'slug' => $this->freeSlug($entry, $editable['slug'])];
            $entry = $this->entries->write($entry, $expectedVersion, [...$attributes, 'published' => $published]);
            $this->record($entry, $action, $entry->data, $entry->slug, $message, $user);
            $this->deleteWorkingCopy($entry);

            return $entry;
        });
    }

    private function freeSlug(Entry $entry, ?string $slug): ?string
    {
        return $slug !== null && $this->entries->slugTaken($entry, $entry->site, $slug) ? $entry->slug : $slug;
    }

    /**
     * Stored data as editor values again, with the slug where the blueprint has one.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function values(Entry $entry, array $data, ?string $slug): array
    {
        return $this->entries->blueprint($entry)->has(EntryRepository::SLUG) ? [...$data, EntryRepository::SLUG => $slug] : $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeWorkingCopy(Entry $entry, array $data, ?string $slug, ?Authenticatable $user): void
    {
        $attributes = [
            'user' => $user?->getAuthIdentifier(),
            'attributes' => $this->attributes($entry, $data, $slug),
        ];

        $workingCopy = $this->workingCopy($entry);

        if ($workingCopy !== null) {
            $workingCopy->update($attributes);

            return;
        }

        Revision::query()->create([...$attributes, 'key' => $this->key($entry), 'action' => RevisionAction::Working]);
    }

    private function deleteWorkingCopy(Entry $entry): void
    {
        Revision::query()->where('key', $this->key($entry))->where('action', RevisionAction::Working)->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function record(Entry $entry, RevisionAction $action, array $data, ?string $slug, ?string $message, ?Authenticatable $user): Revision
    {
        return Revision::query()->create([
            'key' => $this->key($entry),
            'action' => $action,
            'user' => $user?->getAuthIdentifier(),
            'message' => $message,
            'attributes' => $this->attributes($entry, $data, $slug),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{id: string, slug: string|null, published: bool, data: array<string, mixed>}
     */
    private function attributes(Entry $entry, array $data, ?string $slug): array
    {
        return [
            'id' => $entry->getKey(),
            'slug' => $slug,
            'published' => $entry->published,
            'data' => $data,
        ];
    }

    private function requireEnabled(Entry $entry): void
    {
        if (! $this->enabled($entry)) {
            throw new LogicException("The collection '{$entry->collection}' does not keep revisions.");
        }
    }
}
