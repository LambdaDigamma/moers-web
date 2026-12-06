<?php

namespace Modules\Content\Fields\Types;

use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\Fieldtype;
use Modules\Content\Fields\ResourceCatalog;
use Modules\Content\Support\YamlFile;

/**
 * Picked items of the resources named in `collections`: entry collections such as `pages`, or
 * other catalogs such as `feeds` and `posts`. Stores a list of ids, or a single id with
 * `max_items: 1`. Every id must be owned by the organisation, as its catalog says.
 */
class EntriesFieldtype extends Fieldtype
{
    private const int LIMIT = 1000;

    public function configKeys(): array
    {
        return ['collections', 'max_items', 'min_items'];
    }

    public function compileConfig(array $config, string $context): array
    {
        $compiled = ['collections' => YamlFile::assertHandleList($config['collections'] ?? null, $context.'.collections')];

        foreach (['max_items', 'min_items'] as $key) {
            if (array_key_exists($key, $config)) {
                if (! is_int($config[$key]) || $config[$key] < ($key === 'max_items' ? 1 : 0) || $config[$key] > self::LIMIT) {
                    throw InvalidContentDefinition::at($context.'.'.$key, 'Expected a whole number up to '.self::LIMIT.'.');
                }

                $compiled[$key] = $config[$key];
            }
        }

        if (isset($compiled['min_items'], $compiled['max_items']) && $compiled['min_items'] > $compiled['max_items']) {
            throw InvalidContentDefinition::at($context, 'min_items must not be greater than max_items.');
        }

        return $compiled;
    }

    public function prepare(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        return $this->ids($value);
    }

    public function metadata(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        $ids = array_values(array_filter($this->ids($value), 'is_string'));
        $items = [];

        foreach ($field['config']['collections'] as $resource) {
            $catalog = $context->catalog($resource);

            if ($catalog === null || $ids === []) {
                continue;
            }

            foreach ($catalog->describe($context->organisation, $ids, $context->site) as $item) {
                $items[$item['id']] ??= [...$item, 'resource' => $resource];
            }
        }

        return ['items' => array_values(array_filter(array_map(fn (string $id): ?array => $items[$id] ?? null, $ids)))];
    }

    public function process(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        $ids = $this->ids($value);
        $max = $field['config']['max_items'] ?? self::LIMIT;
        $min = $field['config']['min_items'] ?? 0;

        if (! array_is_list($ids) || array_filter($ids, fn (mixed $id): bool => ! is_string($id) || $id === '' || strlen($id) > 100) !== []) {
            $this->invalid($context, 'Wähle Einträge über ihre ID.');
        }

        if (count(array_unique($ids)) !== count($ids)) {
            $this->invalid($context, 'Wähle jeden Eintrag nur einmal.');
        }

        if (count($ids) > $max || count($ids) < $min) {
            $this->invalid($context, $max === 1 ? 'Wähle einen Eintrag.' : "Wähle {$min} bis {$max} Einträge.");
        }

        $remaining = $ids;

        foreach ($field['config']['collections'] as $resource) {
            $catalog = $context->catalog($resource);

            if ($catalog !== null && $remaining !== []) {
                $remaining = array_values(array_diff($remaining, $catalog->owned($context->organisation, $remaining)));
            }
        }

        if ($remaining !== []) {
            $this->invalid($context, 'Wähle Einträge dieser Organisation.');
        }

        return $max === 1 ? $ids[0] : $ids;
    }

    public function references(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        $ids = array_values(array_filter($this->ids($value), 'is_string'));
        $references = [];

        foreach ($field['config']['collections'] as $resource) {
            $catalog = $context->catalog($resource);

            if (! $catalog instanceof ResourceCatalog || $ids === []) {
                continue;
            }

            $owned = $catalog->owned($context->organisation, $ids);

            foreach ($owned as $id) {
                $references[] = $catalog->referenceType().'::'.$id;
            }

            $ids = array_values(array_diff($ids, $owned));
        }

        return $references;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function ids(mixed $value): array
    {
        return match (true) {
            $value === null, $value === '' => [],
            is_array($value) => $value,
            default => [$value],
        };
    }
}
