<?php

namespace Modules\Content\Blueprints;

use Illuminate\Support\Str;
use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Fields\Fieldtype;
use Modules\Content\Fields\FieldtypeRegistry;
use Modules\Content\Fields\Types\ReplicatorFieldtype;
use Modules\Content\Support\YamlFile;

/**
 * Compiles blueprint and fieldset YAML into plain field definitions.
 *
 * Supported: `tabs → sections → fields`; fields given inline (`{handle, field: {type, …}}`), as a
 * reference into a fieldset (`{handle, field: fieldset.field, config: {…overrides}}`) or imported
 * whole (`{import: fieldset, prefix: x_}`); replicator `sets` in groups (a flat map of sets is
 * wrapped into the group `main`); `if`/`unless` conditions. Anything else, including unknown
 * keys, fieldtypes and validation rules, throws InvalidContentDefinition.
 *
 * @phpstan-import-type CompiledField from Fieldtype
 */
final readonly class BlueprintCompiler
{
    public const array COMMON_KEYS = [
        'type', 'display', 'instructions', 'localizable', 'default', 'validate', 'required', 'width',
        ...FieldConditions::KEYS,
    ];

    /**
     * Allowed validation rules and how many parameters they take (null: one or more).
     *
     * @var array<string, int|null>
     */
    public const array RULES = [
        'required' => 0, 'nullable' => 0, 'string' => 0, 'integer' => 0, 'numeric' => 0, 'boolean' => 0,
        'email' => 0, 'url' => 0, 'alpha_dash' => 0, 'lowercase' => 0,
        'min' => 1, 'max' => 1, 'between' => 2, 'in' => null,
    ];

    public const int MAX_IMPORT_DEPTH = 5;

    private const array WIDTHS = [25, 33, 50, 66, 75, 100];

    public function __construct(
        private FieldtypeRegistry $types,
        private string $fieldsetsPath,
    ) {}

    public function compile(string $path, string $handle): Blueprint
    {
        $definition = YamlFile::read($path);
        YamlFile::assertKeys($definition, ['title', 'tabs'], $path);
        YamlFile::assertMap($definition['tabs'] ?? null, $path.' tabs');

        $tabs = [];
        $fields = [];

        foreach ($definition['tabs'] as $tabHandle => $tab) {
            $tabContext = "{$path} tabs.{$tabHandle}";
            YamlFile::assertHandle($tabHandle, $tabContext);
            YamlFile::assertMap($tab, $tabContext);
            YamlFile::assertKeys($tab, ['display', 'instructions', 'sections'], $tabContext);

            if (! is_array($tab['sections'] ?? null) || ! array_is_list($tab['sections'])) {
                throw InvalidContentDefinition::at($tabContext.'.sections', 'Expected a list of sections.');
            }

            $sections = [];

            foreach ($tab['sections'] as $index => $section) {
                $sectionContext = "{$tabContext}.sections.{$index}";
                YamlFile::assertMap($section, $sectionContext);
                YamlFile::assertKeys($section, ['display', 'instructions', 'fields'], $sectionContext);

                $sectionFields = $this->compileFields($section['fields'] ?? [], $sectionContext.'.fields', []);

                foreach ($sectionFields as $fieldHandle => $field) {
                    if (array_key_exists($fieldHandle, $fields)) {
                        throw InvalidContentDefinition::at($sectionContext, "The field handle '{$fieldHandle}' is used twice.");
                    }

                    $fields[$fieldHandle] = $field;
                }

                $sections[] = [
                    ...$this->labels($section, $sectionContext),
                    'fields' => array_keys($sectionFields),
                ];
            }

            $tabs[] = [
                'handle' => $tabHandle,
                'display' => YamlFile::assertText($tab['display'] ?? Str::headline($tabHandle), $tabContext.'.display'),
                ...$this->labels(array_intersect_key($tab, ['instructions' => true]), $tabContext),
                'sections' => $sections,
            ];
        }

        $this->assertConditionTargets($fields, $path);

        return new Blueprint(
            handle: $handle,
            title: YamlFile::assertText($definition['title'] ?? Str::headline($handle), $path.' title'),
            tabs: $tabs,
            fields: $fields,
        );
    }

    /**
     * Compiles a fieldset on its own.
     *
     * @return array<string, array<string, mixed>>
     */
    public function compileFieldset(string $handle): array
    {
        $fields = [];

        foreach ($this->fieldsetEntries($handle, "fieldset {$handle}", []) as $entry) {
            $this->add($fields, $entry['handle'], $this->compileField($entry['handle'], $entry['config'], $entry['context'], $entry['imports']), $entry['context']);
        }

        $this->assertConditionTargets($fields, "fieldset {$handle}");

        return $fields;
    }

    /**
     * @param  list<string>  $imports  the fieldsets being imported, outermost first
     * @return array<string, array<string, mixed>>
     */
    private function compileFields(mixed $entries, string $context, array $imports): array
    {
        $fields = [];

        foreach ($this->entries($entries, $context, $imports) as $entry) {
            $this->add($fields, $entry['handle'], $this->compileField($entry['handle'], $entry['config'], $entry['context'], $entry['imports']), $entry['context']);
        }

        return $fields;
    }

    /**
     * Resolves imports and fieldset references into raw field configs, so that `config`
     * overrides apply before a field is compiled.
     *
     * @param  list<string>  $imports
     * @return list<array{handle: string, config: mixed, context: string, imports: list<string>}>
     */
    private function entries(mixed $entries, string $context, array $imports): array
    {
        if (! is_array($entries) || ! array_is_list($entries)) {
            throw InvalidContentDefinition::at($context, 'Expected a list of fields.');
        }

        $resolved = [];

        foreach ($entries as $index => $entry) {
            $entryContext = "{$context}.{$index}";
            YamlFile::assertMap($entry, $entryContext);

            if (array_key_exists('import', $entry)) {
                YamlFile::assertKeys($entry, ['import', 'prefix'], $entryContext);
                $prefix = $entry['prefix'] ?? '';

                if (! is_string($prefix) || ($prefix !== '' && preg_match('/^[a-z][a-z0-9_]*$/D', $prefix) !== 1)) {
                    throw InvalidContentDefinition::at($entryContext.'.prefix', 'Expected a lowercase prefix.');
                }

                foreach ($this->fieldsetEntries($entry['import'], $entryContext, $imports) as $imported) {
                    $resolved[] = [...$imported, 'handle' => $prefix.$imported['handle'], 'config' => $this->prefixConditions($imported['config'], $prefix)];
                }

                continue;
            }

            YamlFile::assertKeys($entry, ['handle', 'field', 'config'], $entryContext);
            YamlFile::assertHandle($entry['handle'] ?? null, $entryContext.'.handle');

            if (is_string($entry['field'] ?? null)) {
                $resolved[] = $this->referencedField($entry, $entryContext, $imports);

                continue;
            }

            if (array_key_exists('config', $entry)) {
                throw InvalidContentDefinition::at($entryContext.'.config', 'config only overrides a field referenced from a fieldset.');
            }

            $resolved[] = ['handle' => $entry['handle'], 'config' => $entry['field'] ?? null, 'context' => $entryContext, 'imports' => $imports];
        }

        return $resolved;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  list<string>  $imports
     * @return array{handle: string, config: mixed, context: string, imports: list<string>}
     */
    private function referencedField(array $entry, string $context, array $imports): array
    {
        $reference = $entry['field'];
        $separator = strrpos($reference, '.');

        if ($separator === false) {
            throw InvalidContentDefinition::at($context.'.field', "Use 'fieldset.field' to refer to a field of a fieldset.");
        }

        $fieldset = substr($reference, 0, $separator);
        $handle = substr($reference, $separator + 1);
        $source = null;

        foreach ($this->fieldsetEntries($fieldset, $context, $imports) as $candidate) {
            if ($candidate['handle'] === $handle) {
                $source = $candidate;
            }
        }

        if ($source === null) {
            throw InvalidContentDefinition::at($context.'.field', "The fieldset '{$fieldset}' has no field '{$handle}'.");
        }

        $overrides = $entry['config'] ?? [];
        YamlFile::assertMap($overrides, $context.'.config');
        YamlFile::assertMap($source['config'], $source['context']);

        return [
            'handle' => $entry['handle'],
            'config' => array_replace($source['config'], $overrides),
            'context' => $context,
            'imports' => $source['imports'],
        ];
    }

    /**
     * @param  list<string>  $imports
     * @return list<array{handle: string, config: mixed, context: string, imports: list<string>}>
     */
    private function fieldsetEntries(mixed $handle, string $context, array $imports): array
    {
        if (! is_string($handle) || preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)*$/D', $handle) !== 1) {
            throw InvalidContentDefinition::at($context, 'Expected a fieldset handle, got '.json_encode($handle).'.');
        }

        if (in_array($handle, $imports, true)) {
            throw InvalidContentDefinition::at($context, 'Fieldsets import each other in a cycle: '.implode(' → ', [...$imports, $handle]).'.');
        }

        if (count($imports) >= self::MAX_IMPORT_DEPTH) {
            throw InvalidContentDefinition::at($context, 'Fieldset imports are nested deeper than '.self::MAX_IMPORT_DEPTH.' levels.');
        }

        $path = $this->fieldsetsPath.'/'.str_replace('.', '/', $handle).'.yaml';
        $fieldset = YamlFile::read($path);
        YamlFile::assertKeys($fieldset, ['title', 'fields'], $path);

        if (array_key_exists('title', $fieldset)) {
            YamlFile::assertText($fieldset['title'], $path.' title');
        }

        return $this->entries($fieldset['fields'] ?? [], $path.' fields', [...$imports, $handle]);
    }

    private function prefixConditions(mixed $config, string $prefix): mixed
    {
        if ($prefix === '' || ! is_array($config)) {
            return $config;
        }

        foreach (FieldConditions::KEYS as $key) {
            if (isset($config[$key]) && is_array($config[$key])) {
                $prefixed = [];

                foreach ($config[$key] as $handle => $condition) {
                    $prefixed[$prefix.$handle] = $condition;
                }

                $config[$key] = $prefixed;
            }
        }

        return $config;
    }

    /**
     * @param  list<string>  $imports
     * @return CompiledField
     */
    private function compileField(string $handle, mixed $config, string $context, array $imports): array
    {
        YamlFile::assertHandle($handle, $context.'.handle');
        YamlFile::assertMap($config, $context.'.field');
        $type = $config['type'] ?? null;

        if (! $this->types->has($type)) {
            throw InvalidContentDefinition::at($context, 'Unknown fieldtype '.json_encode($type).'. Known: '.implode(', ', $this->types->types()).'.');
        }

        $fieldtype = $this->types->get($type);
        YamlFile::assertKeys($config, [...self::COMMON_KEYS, ...$fieldtype->configKeys()], $context.'.field');

        $rules = $this->compileRules($config['validate'] ?? [], $context.'.validate');
        $required = YamlFile::assertBoolean($config['required'] ?? false, $context.'.required') || in_array('required', $rules, true);

        $field = [
            'handle' => $handle,
            'type' => $type,
            'display' => YamlFile::assertText($config['display'] ?? Str::headline($handle), $context.'.display'),
            ...$this->labels(array_intersect_key($config, ['instructions' => true]), $context),
            'localizable' => YamlFile::assertBoolean($config['localizable'] ?? false, $context.'.localizable'),
            'required' => $required,
            'validate' => array_values(array_diff($rules, ['required', 'nullable'])),
        ];

        if (array_key_exists('width', $config)) {
            if (! in_array($config['width'], self::WIDTHS, true)) {
                throw InvalidContentDefinition::at($context.'.width', 'Expected one of '.implode(', ', self::WIDTHS).'.');
            }

            $field['width'] = $config['width'];
        }

        foreach (FieldConditions::KEYS as $key) {
            if (array_key_exists($key, $config)) {
                $field[$key] = FieldConditions::compile($config[$key], $context.'.'.$key);
            }
        }

        $typeConfig = array_intersect_key($config, array_flip($fieldtype->configKeys()));

        if ($fieldtype instanceof ReplicatorFieldtype) {
            [$sets, $groups] = $this->compileSets($typeConfig['sets'] ?? null, $context.'.sets', $imports);
            $field['config'] = [...$fieldtype->compileConfig(array_diff_key($typeConfig, ['sets' => true]), $context), 'groups' => $groups, 'sets' => $sets];
        } else {
            $field['config'] = $fieldtype->compileConfig($typeConfig, $context);
        }

        if (array_key_exists('default', $config)) {
            if (! $fieldtype->acceptsDefault($config['default'], $field)) {
                throw InvalidContentDefinition::at($context.'.default', "The default is not a valid {$type} value.");
            }

            $field['default'] = $config['default'];
        }

        return $field;
    }

    /**
     * @param  list<string>  $imports
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>}
     */
    private function compileSets(mixed $sets, string $context, array $imports): array
    {
        YamlFile::assertMap($sets, $context);

        if ($sets === []) {
            throw InvalidContentDefinition::at($context, 'Define at least one set.');
        }

        $grouped = array_filter($sets, fn (mixed $set): bool => is_array($set) && array_key_exists('sets', $set));

        if ($grouped === []) {
            $sets = ['main' => ['display' => 'Main', 'sets' => $sets]];
        } elseif (count($grouped) !== count($sets)) {
            throw InvalidContentDefinition::at($context, 'Either group every set or none.');
        }

        $compiledSets = [];
        $compiledGroups = [];

        foreach ($sets as $groupHandle => $group) {
            $groupContext = "{$context}.{$groupHandle}";
            YamlFile::assertHandle($groupHandle, $groupContext);
            YamlFile::assertMap($group, $groupContext);
            YamlFile::assertKeys($group, ['display', 'instructions', 'icon', 'sets'], $groupContext);
            YamlFile::assertMap($group['sets'], $groupContext.'.sets');

            $compiledGroups[$groupHandle] = [
                'handle' => $groupHandle,
                'display' => YamlFile::assertText($group['display'] ?? Str::headline($groupHandle), $groupContext.'.display'),
                ...$this->labels(array_intersect_key($group, ['instructions' => true, 'icon' => true]), $groupContext),
            ];

            foreach ($group['sets'] as $setHandle => $set) {
                $setContext = "{$groupContext}.sets.{$setHandle}";
                YamlFile::assertHandle($setHandle, $setContext);
                YamlFile::assertMap($set, $setContext);
                YamlFile::assertKeys($set, ['display', 'instructions', 'icon', 'fields'], $setContext);

                if (array_key_exists($setHandle, $compiledSets)) {
                    throw InvalidContentDefinition::at($setContext, "The set handle '{$setHandle}' is used twice.");
                }

                $fields = $this->compileFields($set['fields'] ?? [], $setContext.'.fields', $imports);

                foreach (ReplicatorFieldtype::ROW_KEYS as $reserved) {
                    if (array_key_exists($reserved, $fields)) {
                        throw InvalidContentDefinition::at($setContext, "A set field cannot be called '{$reserved}'.");
                    }
                }

                $this->assertConditionTargets($fields, $setContext);

                $compiledSets[$setHandle] = [
                    'handle' => $setHandle,
                    'display' => YamlFile::assertText($set['display'] ?? Str::headline($setHandle), $setContext.'.display'),
                    'group' => $groupHandle,
                    ...$this->labels(array_intersect_key($set, ['instructions' => true, 'icon' => true]), $setContext),
                    'fields' => $fields,
                ];
            }
        }

        return [$compiledSets, $compiledGroups];
    }

    /**
     * @return list<string>
     */
    private function compileRules(mixed $value, string $context): array
    {
        $rules = is_string($value) ? array_values(array_filter(explode('|', $value), fn (string $rule): bool => $rule !== '')) : $value;

        if (! is_array($rules) || ! array_is_list($rules)) {
            throw InvalidContentDefinition::at($context, 'Expected a list of validation rules.');
        }

        foreach ($rules as $rule) {
            if (! is_string($rule)) {
                throw InvalidContentDefinition::at($context, 'Expected rules as text.');
            }

            [$name, $parameters] = array_pad(explode(':', $rule, 2), 2, null);

            if (! array_key_exists($name, self::RULES)) {
                throw InvalidContentDefinition::at($context, "The validation rule '{$name}' is not supported. Supported: ".implode(', ', array_keys(self::RULES)).'.');
            }

            $count = self::RULES[$name];
            $values = $parameters === null || $parameters === '' ? [] : explode(',', $parameters);

            $valid = match (true) {
                $count === null => $values !== [],
                default => count($values) === $count && array_filter($values, fn (string $number): bool => ! is_numeric($number)) === [],
            };

            if (! $valid) {
                throw InvalidContentDefinition::at($context, "The validation rule '{$rule}' has the wrong parameters.");
            }
        }

        return array_values(array_unique($rules));
    }

    /**
     * @param  array<string, CompiledField>  $fields
     */
    private function assertConditionTargets(array $fields, string $context): void
    {
        foreach ($fields as $handle => $field) {
            foreach (FieldConditions::references($field) as $target) {
                if (! array_key_exists($target, $fields) || $target === $handle) {
                    throw InvalidContentDefinition::at($context, "The field '{$handle}' has a condition on '{$target}', which is not a field next to it.");
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private function labels(array $values, string $context): array
    {
        $labels = [];

        foreach (['display', 'instructions', 'icon'] as $key) {
            if (array_key_exists($key, $values)) {
                $labels[$key] = YamlFile::assertText($values[$key], $context.'.'.$key);
            }
        }

        return $labels;
    }

    /**
     * @param  array<string, CompiledField>  $fields
     * @param  CompiledField  $field
     */
    private function add(array &$fields, string $handle, array $field, string $context): void
    {
        if (array_key_exists($handle, $fields)) {
            throw InvalidContentDefinition::at($context, "The field handle '{$handle}' is used twice.");
        }

        $fields[$handle] = $field;
    }
}
