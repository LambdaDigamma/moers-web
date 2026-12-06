<?php

namespace Modules\Content\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What the current user may do with the entry in the editor (PagePolicy): `save` covers saving,
 * creating a revision and discarding changes; `publish` covers publishing, unpublishing and
 * restoring a revision.
 */
#[TypeScript]
final class EntryAbilitiesData extends Data
{
    public function __construct(
        public bool $save = false,
        public bool $publish = false,
        public bool $delete = false,
    ) {}
}
