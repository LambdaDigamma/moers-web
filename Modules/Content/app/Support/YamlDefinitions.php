<?php

namespace Modules\Content\Support;

use Modules\Content\Exceptions\InvalidContentDefinition;

/**
 * A directory of YAML configs under `content/`, one file per handle (`content/collections/pages.yaml`).
 * Configs are read on first use and kept; a handle that is not lowercase or has no file does
 * not exist.
 *
 * @template TDefinition of object
 */
abstract class YamlDefinitions
{
    /**
     * @var array<string, TDefinition>
     */
    private array $loaded = [];

    public function __construct(private readonly string $path) {}

    /**
     * The directory below `content/`, such as `collections`.
     */
    abstract protected function directory(): string;

    /**
     * What a config defines, for error messages, such as `collection`.
     */
    abstract protected function kind(): string;

    /**
     * @return TDefinition
     *
     * @throws InvalidContentDefinition
     */
    abstract protected function load(string $handle, string $file): object;

    public function exists(string $handle): bool
    {
        return preg_match('/^[a-z][a-z0-9_]*$/D', $handle) === 1 && is_file($this->file($handle));
    }

    /**
     * @return TDefinition
     *
     * @throws InvalidContentDefinition
     */
    public function get(string $handle): object
    {
        if (! $this->exists($handle)) {
            throw new InvalidContentDefinition("There is no {$this->kind()} '{$handle}'.");
        }

        return $this->loaded[$handle] ??= $this->load($handle, $this->file($handle));
    }

    /**
     * @return list<string>
     */
    public function handles(): array
    {
        $handles = array_map(fn (string $file): string => basename($file, '.yaml'), glob($this->path.'/'.$this->directory().'/*.yaml') ?: []);
        sort($handles);

        return $handles;
    }

    private function file(string $handle): string
    {
        return $this->path.'/'.$this->directory().'/'.$handle.'.yaml';
    }
}
