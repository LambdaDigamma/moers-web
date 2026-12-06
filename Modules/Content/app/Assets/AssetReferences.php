<?php

namespace Modules\Content\Assets;

use Illuminate\Database\Eloquent\Builder;
use Modules\Content\Models\Asset;
use Modules\Content\Models\Entry;
use Modules\Content\Models\GlobalSetVariables;
use Modules\Content\Models\Revision;

/**
 * Whether content of an organisation refers to an asset: its entries (deleted ones too, they can
 * come back), their working copies and revisions, and its global sets.
 *
 * Assets fields store the asset's path, so any string in the stored values equal to the path
 * counts, wherever it sits. That is on purpose wider than what the blueprints declare today: a
 * row of a set or a field that was removed from a blueprint still holds the path and could be
 * restored. A text that happens to equal the path keeps the asset too, which errs on the safe
 * side. Each place is one query, whatever the number of entries.
 */
final class AssetReferences
{
    private const string CONTAINS_STRING = "jsonb_path_exists(%s, '$.** ? (@ == \$value)', jsonb_build_object('value', ?::text))";

    public function isReferenced(Asset $asset): bool
    {
        $entries = Entry::withTrashed()->where('organisation_id', $asset->organisation_id);

        return $this->containing((clone $entries), 'data', $asset->path)->exists()
            || $this->containing(Revision::query(), "attributes->'data'", $asset->path)
                ->whereIn('key', $entries->selectRaw("concat('collections/', collection, '/', site, '/', id)"))
                ->exists()
            || $this->containing(GlobalSetVariables::query()->where('organisation_id', $asset->organisation_id), 'data', $asset->path)->exists();
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function containing(Builder $query, string $column, string $value): Builder
    {
        return $query->whereRaw(sprintf(self::CONTAINS_STRING, $column), [$value]);
    }
}
