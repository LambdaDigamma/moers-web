<?php

namespace Modules\Content\Assets;

use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\ResourceCatalogs;
use Modules\Content\Globals\GlobalSets;
use Modules\Content\Models\Asset;
use Modules\Content\Models\Entry;
use Modules\Content\Models\GlobalSetVariables;
use Modules\Content\Models\Revision;
use Modules\Content\Revisions\EntryRevisions;
use Modules\Content\Sites\Sites;

/**
 * Whether content of an organisation refers to an asset: its entries (deleted ones too, they can
 * come back), their working copies and revisions, and its global sets. The references come from
 * the fieldtypes, read through each entry's blueprint.
 */
final readonly class AssetReferences
{
    public function __construct(
        private EntryRepository $entries,
        private EntryRevisions $revisions,
        private GlobalSets $globalSets,
        private BlueprintRegistry $blueprints,
        private FieldPipeline $pipeline,
        private ResourceCatalogs $catalogs,
        private Sites $sites,
    ) {}

    public function isReferenced(Asset $asset): bool
    {
        $reference = $asset->reference();
        $organisation = $asset->organisation;
        $found = false;

        Entry::withTrashed()->ownedBy($organisation)->chunkById(100, function ($entries) use ($reference, &$found): bool {
            $keys = [];

            foreach ($entries as $entry) {
                $keys[$this->revisions->key($entry)] = $entry;

                if ($this->refersTo($entry, $entry->data, $reference)) {
                    $found = true;

                    return false;
                }
            }

            foreach (Revision::query()->whereIn('key', array_keys($keys))->lazyById(100) as $revision) {
                if ($this->refersTo($keys[$revision->key], $revision->attributes['data'] ?? [], $reference)) {
                    $found = true;

                    return false;
                }
            }

            return true;
        });

        if ($found) {
            return true;
        }

        foreach (GlobalSetVariables::query()->ownedBy($organisation)->get() as $variables) {
            if (! $this->globalSets->exists($variables->handle)) {
                continue;
            }

            $fields = $this->blueprints->get($this->globalSets->get($variables->handle)->blueprintKey())->fields;
            $context = new FieldContext($organisation, $this->sites->get($variables->locale), $this->catalogs);

            if (in_array($reference, $this->pipeline->references($variables->data, $fields, $context), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function refersTo(Entry $entry, array $data, string $reference): bool
    {
        $context = $this->entries->context($entry->organisation, $entry->site);

        return in_array($reference, $this->pipeline->references($data, $this->entries->blueprint($entry)->fields, $context), true);
    }
}
