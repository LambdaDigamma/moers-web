<?php

namespace Modules\Content\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A replicator set: the kind of row an editor can add, with its fields and their defaults.
 */
#[TypeScript]
final class SetData extends Data
{
    /**
     * @param  list<FieldData>  $fields
     * @param  array<string, mixed>  $defaults
     */
    public function __construct(
        public string $handle,
        public string $display,
        public string $group,
        public ?string $icon,
        public ?string $instructions,
        #[DataCollectionOf(FieldData::class)]
        public array $fields,
        #[LiteralTypeScriptType('Record<string, unknown>')]
        public array $defaults,
    ) {}

    /**
     * @param  array<string, mixed>  $set
     * @param  array<string, mixed>  $defaults
     */
    public static function fromSet(array $set, array $defaults): self
    {
        return new self(
            handle: $set['handle'],
            display: $set['display'],
            group: $set['group'],
            icon: $set['icon'] ?? null,
            instructions: $set['instructions'] ?? null,
            fields: array_values(array_map(FieldData::fromField(...), $set['fields'])),
            defaults: $defaults,
        );
    }
}
