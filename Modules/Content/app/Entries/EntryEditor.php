<?php

namespace Modules\Content\Entries;

use Modules\Content\Data\BlueprintData;
use Modules\Content\Data\EntryAbilitiesData;
use Modules\Content\Data\EntryEditorData;
use Modules\Content\Data\EntrySiteData;
use Modules\Content\Data\FieldMetaData;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Models\Entry;
use Modules\Content\Models\Revision;
use Modules\Content\Revisions\EntryRevisions;
use Modules\Content\Sites\Sites;

/**
 * Builds what the entry editor shows for an entry: its working copy (or stored values) with what
 * it inherits, the origin's values, which fields it overrides and the blueprint.
 */
final readonly class EntryEditor
{
    public function __construct(
        private EntryRepository $entries,
        private EntryRevisions $revisions,
        private EntryInheritance $inheritance,
        private FieldPipeline $pipeline,
        private Sites $sites,
    ) {}

    public function data(Entry $entry, EntryAbilitiesData $abilities = new EntryAbilitiesData): EntryEditorData
    {
        return $this->build($entry, $this->revisions->editable($entry), $abilities);
    }

    /**
     * The entry as the revision stored it, for a read-only preview: nothing may be done with it.
     */
    public function revision(Entry $entry, Revision $revision): EntryEditorData
    {
        return $this->build($entry, [
            'data' => $revision->attributes['data'],
            'slug' => $revision->attributes['slug'],
            'workingCopy' => false,
        ], new EntryAbilitiesData);
    }

    /**
     * @param  array{data: array<string, mixed>, slug: string|null, workingCopy: bool}  $editable
     */
    private function build(Entry $entry, array $editable, EntryAbilitiesData $abilities): EntryEditorData
    {
        $blueprint = $this->entries->blueprint($entry);
        $context = $this->entries->context($entry->organisation, $entry->site);
        $chain = $this->entries->chain($entry);
        $isLocalization = $entry->isLocalization();

        $values = $this->entries->values($entry, $editable['data'], $editable['slug']);
        $overridden = $this->inheritance->overridden($editable['data'], $blueprint, $isLocalization);
        $originValues = $isLocalization ? $this->pipeline->prepare($this->entries->values($chain[1]), $blueprint->fields, $context) : null;

        $meta = [];

        foreach ($this->pipeline->metadata($values, $blueprint->fields, $context) as $handle => $field) {
            $localizable = $blueprint->isLocalizable($handle);

            $meta[$handle] = new FieldMetaData(
                path: $field['path'],
                type: $field['type'],
                visible: $field['visible'],
                required: $field['required'],
                inherited: $isLocalization && $localizable && $handle !== EntryRepository::SLUG && ! in_array($handle, $overridden, true),
                readOnly: $isLocalization && ! $localizable,
                meta: $field['meta'],
            );
        }

        return new EntryEditorData(
            id: $entry->getKey(),
            collection: $entry->collection,
            site: $entry->site,
            sites: $this->sitesOf($entry, end($chain)),
            originId: $entry->origin_id,
            values: $this->pipeline->prepare($values, $blueprint->fields, $context),
            originValues: $originValues,
            overriddenFields: $overridden,
            version: $entry->version,
            published: $entry->published,
            hasWorkingCopy: $editable['workingCopy'],
            blueprint: BlueprintData::fromBlueprint($blueprint),
            meta: $meta,
            abilities: $abilities,
        );
    }

    /**
     * @return list<EntrySiteData>
     */
    private function sitesOf(Entry $entry, Entry $root): array
    {
        $family = $root->localizations()->get()->prepend($root)->keyBy('site');
        $sites = [];

        foreach ($this->entries->collection($entry)->sites as $handle) {
            $site = $this->sites->get($handle);
            $member = $family->get($handle);

            $sites[] = new EntrySiteData(
                handle: $site->handle,
                name: $site->name,
                lang: $site->lang,
                entryId: $member?->getKey(),
                published: (bool) $member?->published,
                isOrigin: $member !== null && ! $member->isLocalization(),
                hasWorkingCopy: $member !== null && $this->revisions->workingCopy($member) !== null,
            );
        }

        return $sites;
    }
}
