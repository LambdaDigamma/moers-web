<?php

namespace Modules\Content\Fields;

/**
 * What one pass over an entry's values has seen so far. Replicator row ids must be unique across
 * the whole entry, so the state travels with every nested context of the pass.
 */
final class FieldProcessingState
{
    /**
     * @var array<string, true>
     */
    public array $rowIds = [];

    public int $rowCount = 0;
}
