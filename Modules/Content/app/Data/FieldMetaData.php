<?php

namespace Modules\Content\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The editor state of one field: where its errors go (`path`), whether its conditions show it,
 * whether a localization inherits it from the origin or cannot edit it, and what the fieldtype
 * adds (`meta`: labels of picked items, replicator rows, allowed rich text nodes).
 */
#[TypeScript]
final class FieldMetaData extends Data
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $path,
        public string $type,
        public bool $visible,
        public bool $required,
        public bool $inherited,
        public bool $readOnly,
        #[LiteralTypeScriptType('Record<string, unknown>')]
        public array $meta,
    ) {}
}
