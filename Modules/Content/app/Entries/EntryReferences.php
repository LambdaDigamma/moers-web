<?php

namespace Modules\Content\Entries;

use Modules\Content\Enums\RevisionAction;
use Modules\Content\Models\Entry;
use Modules\Content\Models\GlobalSetVariables;
use Modules\Content\Models\Revision;
use Modules\Content\Screens\FixedScreens;

/**
 * Whether other content of the organisation points at an entry, so deleting it would leave a
 * screen, link or picked entry empty: a fixed screen, the values or working copies of its other
 * entries (link fields store `entry::{id}`, entries fields the id) and its global sets.
 * Revisions are history and do not count. Each place is one query.
 */
final readonly class EntryReferences
{
    private const string CONTAINS = "jsonb_path_exists(%s, '$.** ? (@ == \$link || @ == \$id)', jsonb_build_object('link', ?::text, 'id', ?::text))";

    public function __construct(private FixedScreens $screens) {}

    public function isReferenced(Entry $origin): bool
    {
        $id = $origin->getKey();
        $bindings = ["entry::{$id}", $id];
        $others = Entry::query()
            ->where('organisation_id', $origin->organisation_id)
            ->whereKeyNot($id)
            ->where(fn ($query) => $query->whereNull('origin_id')->orWhere('origin_id', '!=', $id));

        return $this->screens->showing($origin->organisation, $id) !== []
            || (clone $others)->whereRaw(sprintf(self::CONTAINS, 'data'), $bindings)->exists()
            || Revision::query()
                ->where('action', RevisionAction::Working)
                ->whereIn('key', $others->selectRaw("concat('collections/', collection, '/', site, '/', id)"))
                ->whereRaw(sprintf(self::CONTAINS, "attributes->'data'"), $bindings)
                ->exists()
            || GlobalSetVariables::query()
                ->where('organisation_id', $origin->organisation_id)
                ->whereRaw(sprintf(self::CONTAINS, 'data'), $bindings)
                ->exists();
    }
}
