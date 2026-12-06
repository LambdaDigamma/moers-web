<?php

namespace Modules\Content\Data;

use Modules\Content\Blueprints\Blueprint;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A compiled blueprint for the editor: tabs → sections → fields.
 */
#[TypeScript]
final class BlueprintData extends Data
{
    /**
     * @param  list<TabData>  $tabs
     */
    public function __construct(
        public string $handle,
        public string $title,
        #[DataCollectionOf(TabData::class)]
        public array $tabs,
    ) {}

    public static function fromBlueprint(Blueprint $blueprint): self
    {
        return new self(
            handle: $blueprint->handle,
            title: $blueprint->title,
            tabs: array_map(fn (array $tab): TabData => new TabData(
                handle: $tab['handle'],
                display: $tab['display'],
                instructions: $tab['instructions'] ?? null,
                sections: array_map(fn (array $section): SectionData => new SectionData(
                    display: $section['display'] ?? null,
                    instructions: $section['instructions'] ?? null,
                    fields: array_map(fn (string $handle): FieldData => FieldData::fromField($blueprint->fields[$handle]), $section['fields']),
                ), $tab['sections']),
            ), $blueprint->tabs),
        );
    }
}
