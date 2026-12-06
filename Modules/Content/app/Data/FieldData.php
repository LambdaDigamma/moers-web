<?php

namespace Modules\Content\Data;

use Modules\Content\Fields\Fieldtype;
use Modules\Content\Fields\FieldtypeRegistry;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A compiled blueprint field, as the editor renders it. `config` holds the fieldtype's own
 * settings (options, min/max, collections, …); a replicator also has its set groups and sets.
 */
#[TypeScript]
/**
 * @phpstan-import-type CompiledField from Fieldtype
 */
final class FieldData extends Data
{
    /**
     * @param  list<string>  $validate
     * @param  array<string, scalar>|null  $if
     * @param  array<string, scalar>|null  $unless
     * @param  array<string, mixed>  $config
     * @param  list<SetGroupData>|null  $groups
     * @param  list<SetData>|null  $sets
     */
    public function __construct(
        public string $handle,
        public string $type,
        public string $display,
        public ?string $instructions,
        public bool $localizable,
        public bool $required,
        #[LiteralTypeScriptType('Array<string>')]
        public array $validate,
        #[LiteralTypeScriptType('unknown')]
        public mixed $default,
        public ?int $width,
        #[LiteralTypeScriptType('Record<string, string | number | boolean> | null')]
        public ?array $if,
        #[LiteralTypeScriptType('Record<string, string | number | boolean> | null')]
        public ?array $unless,
        #[LiteralTypeScriptType('Record<string, unknown>')]
        public array $config,
        #[DataCollectionOf(SetGroupData::class)]
        public ?array $groups,
        #[DataCollectionOf(SetData::class)]
        public ?array $sets,
    ) {}

    /**
     * @param  CompiledField  $field
     */
    public static function fromField(array $field): self
    {
        $isReplicator = isset($field['config']['sets']);
        $types = app(FieldtypeRegistry::class);

        return new self(
            handle: $field['handle'],
            type: $field['type'],
            display: $field['display'],
            instructions: $field['instructions'] ?? null,
            localizable: $field['localizable'],
            required: $field['required'],
            validate: $field['validate'],
            default: $types->get($field['type'])->default($field),
            width: $field['width'] ?? null,
            if: $field['if'] ?? null,
            unless: $field['unless'] ?? null,
            config: array_diff_key($field['config'], ['sets' => true, 'groups' => true]),
            groups: $isReplicator ? array_values(array_map(SetGroupData::fromGroup(...), $field['config']['groups'])) : null,
            sets: $isReplicator ? array_values(array_map(
                fn (array $set): SetData => SetData::fromSet($set, self::defaults($set['fields'], $types)),
                $field['config']['sets'],
            )) : null,
        );
    }

    /**
     * @param  array<string, CompiledField>  $fields
     * @return array<string, mixed>
     */
    private static function defaults(array $fields, FieldtypeRegistry $types): array
    {
        $defaults = [];

        foreach ($fields as $handle => $field) {
            $default = $types->get($field['type'])->default($field);

            if ($default !== null) {
                $defaults[$handle] = $default;
            }
        }

        return $defaults;
    }
}
