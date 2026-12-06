<?php

namespace Modules\Content\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A tab of a blueprint.
 */
#[TypeScript]
final class TabData extends Data
{
    /**
     * @param  list<SectionData>  $sections
     */
    public function __construct(
        public string $handle,
        public string $display,
        public ?string $instructions,
        #[DataCollectionOf(SectionData::class)]
        public array $sections,
    ) {}
}
