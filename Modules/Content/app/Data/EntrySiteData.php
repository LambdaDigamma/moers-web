<?php

namespace Modules\Content\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One site of an entry's collection and the entry's version in it, if there is one.
 */
#[TypeScript]
final class EntrySiteData extends Data
{
    public function __construct(
        public string $handle,
        public string $name,
        public string $lang,
        public ?string $entryId,
        public bool $published,
        public bool $isOrigin,
    ) {}
}
