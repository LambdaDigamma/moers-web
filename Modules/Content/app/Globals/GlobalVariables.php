<?php

namespace Modules\Content\Globals;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Content\Blueprints\Blueprint;
use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Entries\EntryInheritance;
use Modules\Content\Entries\LocalizationOverrides;
use Modules\Content\Exceptions\StaleEntry;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\ResourceCatalogs;
use Modules\Content\Models\GlobalSetVariables;
use Modules\Content\Sites\Sites;
use Modules\Management\Models\Organisation;

/**
 * Reads and writes the values of an organisation's global sets. The set's first site holds the
 * values; another site stores only the localizable fields it overrides and inherits the rest,
 * as entries do. Writes go through the field pipeline and need the version that was loaded
 * (0 while nothing is stored yet); validation and the write share one transaction.
 */
final readonly class GlobalVariables
{
    public function __construct(
        private GlobalSets $sets,
        private BlueprintRegistry $blueprints,
        private FieldPipeline $pipeline,
        private EntryInheritance $inheritance,
        private Sites $sites,
        private ResourceCatalogs $catalogs,
        private LocalizationOverrides $overrides,
    ) {}

    public function variables(Organisation $organisation, string $handle, string $site): ?GlobalSetVariables
    {
        return GlobalSetVariables::query()
            ->ownedBy($organisation)
            ->where('handle', $handle)
            ->where('locale', $site)
            ->first();
    }

    public function version(Organisation $organisation, string $handle, string $site): int
    {
        return $this->variables($organisation, $handle, $site)->version ?? 0;
    }

    /**
     * The values of the set in the site, with what the site inherits.
     *
     * @return array<string, mixed>
     */
    public function values(Organisation $organisation, string $handle, ?string $site = null): array
    {
        $definition = $this->sets->get($handle);
        $site ??= $definition->originSite();
        $this->assertSite($definition, $site);

        $origin = $this->variables($organisation, $handle, $definition->originSite())->data ?? [];

        if ($site === $definition->originSite()) {
            return $origin;
        }

        return $this->inheritance->resolve([$this->variables($organisation, $handle, $site)->data ?? [], $origin], $this->blueprint($handle));
    }

    /**
     * @param  array<string, mixed>  $values  in a site other than the first: the fields it overrides
     *
     * @throws ValidationException
     * @throws StaleEntry
     */
    public function save(Organisation $organisation, string $handle, string $site, array $values, int $expectedVersion): GlobalSetVariables
    {
        $definition = $this->sets->get($handle);
        $this->assertSite($definition, $site);
        $blueprint = $this->blueprint($handle);
        $isOrigin = $site === $definition->originSite();
        $context = new FieldContext($organisation, $this->sites->get($site), $this->catalogs);

        return DB::transaction(function () use ($organisation, $handle, $site, $values, $expectedVersion, $definition, $blueprint, $isOrigin, $context): GlobalSetVariables {
            $errors = [];
            $merged = $values;

            if (! $isOrigin) {
                $inherited = $this->values($organisation, $handle, $definition->originSite());
                ['overrides' => $values, 'errors' => $errors] = $this->overrides->separate($values, $inherited, $blueprint, $context);
                $merged = $this->inheritance->resolve([$values, $inherited], $blueprint);
            }

            try {
                $processed = $this->pipeline->process($merged, $blueprint->fields, $context);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages(array_merge_recursive($errors, $exception->errors()));
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            return $this->write($organisation, $handle, $site, $isOrigin ? $processed : $this->overrides->stored($processed, $values, $blueprint, $merged), $expectedVersion);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function write(Organisation $organisation, string $handle, string $site, array $data, int $expectedVersion): GlobalSetVariables
    {
        if ($expectedVersion === 0) {
            try {
                return DB::transaction(fn (): GlobalSetVariables => GlobalSetVariables::query()->create([
                    'organisation_id' => $organisation->getKey(),
                    'handle' => $handle,
                    'locale' => $site,
                    'data' => $data,
                    'version' => 1,
                ]));
            } catch (UniqueConstraintViolationException) {
                throw StaleEntry::for("{$handle}/{$site}", $expectedVersion);
            }
        }

        $updated = GlobalSetVariables::query()
            ->ownedBy($organisation)
            ->where('handle', $handle)
            ->where('locale', $site)
            ->where('version', $expectedVersion)
            ->update(['data' => json_encode($data, JSON_THROW_ON_ERROR), 'version' => $expectedVersion + 1]);

        if ($updated === 0) {
            throw StaleEntry::for("{$handle}/{$site}", $expectedVersion);
        }

        return $this->variables($organisation, $handle, $site);
    }

    private function blueprint(string $handle): Blueprint
    {
        return $this->blueprints->get($this->sets->get($handle)->blueprintKey());
    }

    private function assertSite(GlobalSetDefinition $definition, string $site): void
    {
        if (! $definition->hasSite($site)) {
            throw new InvalidArgumentException("The global set '{$definition->handle}' has no site '{$site}'.");
        }
    }
}
