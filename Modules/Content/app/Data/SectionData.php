<?php

namespace Modules\Content\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A section of a blueprint tab: a titled group of fields.
 */
#[TypeScript]
final class SectionData extends Data
{
    /**
     * @param  list<FieldData>  $fields
     */
    public function __construct(
        public ?string $display,
        public ?string $instructions,
        #[DataCollectionOf(FieldData::class)]
        public array $fields,
    ) {}
}
