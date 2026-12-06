<?php

namespace Modules\Content\Fields\Types;

use Modules\Content\Assets\AssetContainers;
use Modules\Content\Assets\AssetRepository;
use Modules\Content\Data\AssetData;
use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\Fieldtype;
use Modules\Content\Models\Asset;
use Modules\Content\Support\YamlFile;

/**
 * Images of an asset container, stored by their path in the container. With `max_files: 1` the
 * field stores one path, otherwise a list. Only assets of the content's organisation are
 * accepted; another organisation's path counts as missing. Processing locks the chosen assets
 * against deletion until the save's transaction ends.
 */
class AssetsFieldtype extends Fieldtype
{
    private const int LIMIT = 100;

    public function configKeys(): array
    {
        return ['container', 'max_files', 'min_files'];
    }

    public function compileConfig(array $config, string $context): array
    {
        YamlFile::assertHandle($config['container'] ?? null, $context.'.container');
        $compiled = ['container' => $config['container']];

        foreach (['max_files', 'min_files'] as $key) {
            if (array_key_exists($key, $config)) {
                if (! is_int($config[$key]) || $config[$key] < ($key === 'max_files' ? 1 : 0) || $config[$key] > self::LIMIT) {
                    throw InvalidContentDefinition::at($context.'.'.$key, 'Expected a whole number up to '.self::LIMIT.'.');
                }

                $compiled[$key] = $config[$key];
            }
        }

        if (isset($compiled['min_files'], $compiled['max_files']) && $compiled['min_files'] > $compiled['max_files']) {
            throw InvalidContentDefinition::at($context, 'min_files must not be greater than max_files.');
        }

        return $compiled;
    }

    public function prepare(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        return $this->paths($value);
    }

    public function metadata(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        $paths = array_values(array_filter($this->paths($value), 'is_string'));
        $found = $this->assets()->findMany($context->organisation, $field['config']['container'], $paths);

        return [
            'container' => $field['config']['container'],
            'assets' => array_values(array_map(
                fn (string $path): array => AssetData::fromAsset($found[$path], $this->assets())->toArray(),
                array_filter($paths, fn (string $path): bool => isset($found[$path])),
            )),
        ];
    }

    public function process(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        $paths = $this->paths($value);
        $max = $field['config']['max_files'] ?? self::LIMIT;
        $min = $field['config']['min_files'] ?? 0;

        if (! array_is_list($paths) || array_filter($paths, fn (mixed $path): bool => ! is_string($path) || strlen($path) > 255 || preg_match(AssetRepository::PATH, $path) !== 1) !== []) {
            $this->invalid($context, 'Wähle Bilder über ihren Pfad.');
        }

        if (count(array_unique($paths)) !== count($paths)) {
            $this->invalid($context, 'Wähle jedes Bild nur einmal.');
        }

        if (count($paths) > $max || count($paths) < $min) {
            $this->invalid($context, $max === 1 ? 'Wähle ein Bild.' : "Wähle {$min} bis {$max} Bilder.");
        }

        $container = $field['config']['container'];

        if (! app(AssetContainers::class)->exists($container)
            || count($this->assets()->lockedPaths($context->organisation, $container, $paths)) !== count($paths)) {
            $this->invalid($context, 'Wähle Bilder dieser Organisation.');
        }

        return $max === 1 ? $paths[0] : $paths;
    }

    public function deliver(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        $paths = array_values(array_filter($this->paths($value), 'is_string'));
        $found = $this->found($context, $field['config']['container'], $paths);
        $delivered = array_values(array_map(
            fn (string $path): array => $this->assets()->delivery($found[$path]),
            array_filter($paths, fn (string $path): bool => isset($found[$path])),
        ));

        return ($field['config']['max_files'] ?? null) === 1 ? ($delivered[0] ?? null) : $delivered;
    }

    public function lookups(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        return $this->references($value, $field, $context, $pipeline);
    }

    public function preload(array $lookups, FieldContext $context): void
    {
        $containers = app(AssetContainers::class);
        $paths = [];

        foreach ($lookups as $lookup) {
            [$container, $path] = array_pad(explode('::', $lookup, 2), 2, null);

            if ($path !== null && $containers->exists($container)) {
                $paths[$container][] = $path;
            }
        }

        foreach ($paths as $container => $containerPaths) {
            $this->found($context, $container, $containerPaths);
        }
    }

    public function references(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        return array_values(array_map(
            fn (string $path): string => $field['config']['container'].'::'.$path,
            array_filter($this->paths($value), 'is_string'),
        ));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function paths(mixed $value): array
    {
        return match (true) {
            $value === null, $value === '' => [],
            is_array($value) => $value,
            default => [$value],
        };
    }

    /**
     * The assets at the paths, looked up once per pass.
     *
     * @param  list<string>  $paths
     * @return array<string, Asset>
     */
    private function found(FieldContext $context, string $container, array $paths): array
    {
        $known = $context->state->assets[$container] ?? [];
        $missing = array_values(array_diff($paths, array_keys($known)));

        if ($missing !== []) {
            $loaded = $this->assets()->findMany($context->organisation, $container, $missing);

            foreach ($missing as $path) {
                $known[$path] = $loaded[$path] ?? null;
            }

            $context->state->assets[$container] = $known;
        }

        return array_filter(array_intersect_key($known, array_flip($paths)));
    }

    private function assets(): AssetRepository
    {
        return app(AssetRepository::class);
    }
}
