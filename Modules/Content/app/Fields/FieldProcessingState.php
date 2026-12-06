<?php

namespace Modules\Content\Fields;

use Modules\Content\Models\Asset;

/**
 * What one pass over an entry's values has seen so far. Replicator row ids must be unique across
 * the whole entry, and a delivery loads the assets of all rows at once, so the state travels
 * with every nested context of the pass.
 */
final class FieldProcessingState
{
    /**
     * @var array<string, true>
     */
    public array $rowIds = [];

    public int $rowCount = 0;

    /**
     * Assets looked up in this pass by container and path; null for a path without an asset.
     *
     * @var array<string, array<string, Asset|null>>
     */
    public array $assets = [];
}
