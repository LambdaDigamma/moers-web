<?php

namespace Modules\Content\Blueprints;

use Modules\Content\Exceptions\InvalidContentDefinition;

/**
 * Finds and compiles blueprints by key, the way their files are laid out:
 *
 * - `collections.{collection}.{blueprint}` → `collections/{collection}/{blueprint}.yaml`
 * - `globals.{handle}` → `globals/{handle}.yaml`
 * - `assets.{container}` → `assets/{container}.yaml`
 *
 * Each blueprint is compiled once per instance.
 */
final class BlueprintRegistry
{
    public const array NAMESPACES = ['collections' => 3, 'globals' => 2, 'assets' => 2];

    /**
     * @var array<string, Blueprint>
     */
    private array $compiled = [];

    public function __construct(
        private readonly BlueprintCompiler $compiler,
        private readonly string $path,
    ) {}

    public function get(string $key): Blueprint
    {
        return $this->compiled[$key] ??= $this->compiler->compile($this->file($key), $key);
    }

    public function exists(string $key): bool
    {
        return $this->parse($key) !== null && is_file($this->file($key));
    }

    /**
     * The blueprint handles of a collection, sorted.
     *
     * @return list<string>
     */
    public function collectionBlueprints(string $collection): array
    {
        $files = glob($this->path.'/collections/'.$collection.'/*.yaml') ?: [];
        $handles = array_map(fn (string $file): string => basename($file, '.yaml'), $files);
        sort($handles);

        return $handles;
    }

    /**
     * The keys of every blueprint file.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        $keys = [];

        foreach (glob($this->path.'/collections/*/*.yaml') ?: [] as $file) {
            $keys[] = 'collections.'.basename(dirname($file)).'.'.basename($file, '.yaml');
        }

        foreach (['globals', 'assets'] as $namespace) {
            foreach (glob($this->path.'/'.$namespace.'/*.yaml') ?: [] as $file) {
                $keys[] = $namespace.'.'.basename($file, '.yaml');
            }
        }

        sort($keys);

        return $keys;
    }

    public function file(string $key): string
    {
        $segments = $this->parse($key) ?? throw InvalidContentDefinition::at($key, 'Expected a blueprint key such as collections.pages.page, globals.app_screens or assets.pages.');

        return $this->path.'/'.implode('/', $segments).'.yaml';
    }

    /**
     * @return list<string>|null
     */
    private function parse(string $key): ?array
    {
        $segments = explode('.', $key);
        $expected = self::NAMESPACES[$segments[0]] ?? null;

        if ($expected === null || count($segments) !== $expected) {
            return null;
        }

        foreach (array_slice($segments, 1) as $segment) {
            if (preg_match('/^[a-z][a-z0-9_]*$/D', $segment) !== 1) {
                return null;
            }
        }

        return $segments;
    }
}
