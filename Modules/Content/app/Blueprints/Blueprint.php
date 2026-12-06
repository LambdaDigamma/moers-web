<?php

namespace Modules\Content\Blueprints;

use Modules\Content\Fields\Fieldtype;

/**
 * A compiled blueprint. `fields` holds every top-level field by handle; `tabs` keeps the layout
 * (tabs → sections → field handles) for the editor.
 *
 * @phpstan-import-type CompiledField from Fieldtype
 */
final readonly class Blueprint
{
    /**
     * @param  string  $handle  the registry key, such as `collections.pages.page`
     * @param  list<array{handle: string, display: string, instructions?: string, sections: list<array{display?: string, instructions?: string, fields: list<string>}>}>  $tabs
     * @param  array<string, CompiledField>  $fields
     */
    public function __construct(
        public string $handle,
        public string $title,
        public array $tabs,
        public array $fields,
    ) {}

    public function has(string $handle): bool
    {
        return array_key_exists($handle, $this->fields);
    }

    /**
     * @return CompiledField|null
     */
    public function field(string $handle): ?array
    {
        return $this->fields[$handle] ?? null;
    }

    public function isLocalizable(string $handle): bool
    {
        return (bool) ($this->fields[$handle]['localizable'] ?? false);
    }

    /**
     * @return list<string>
     */
    public function localizableFields(): array
    {
        return array_keys(array_filter($this->fields, fn (array $field): bool => $field['localizable']));
    }
}
