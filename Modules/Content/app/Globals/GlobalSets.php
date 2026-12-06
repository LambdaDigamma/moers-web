<?php

namespace Modules\Content\Globals;

use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Sites\Sites;
use Modules\Content\Support\YamlFile;

/**
 * The global set configs in `content/globals`, each with `title` and `sites`.
 */
final class GlobalSets
{
    /**
     * @var array<string, GlobalSetDefinition>
     */
    private array $loaded = [];

    public function __construct(
        private readonly string $path,
        private readonly Sites $sites,
        private readonly BlueprintRegistry $blueprints,
    ) {}

    public function exists(string $handle): bool
    {
        return preg_match('/^[a-z][a-z0-9_]*$/D', $handle) === 1 && is_file($this->file($handle));
    }

    public function get(string $handle): GlobalSetDefinition
    {
        if (! $this->exists($handle)) {
            throw new InvalidContentDefinition("There is no global set '{$handle}'.");
        }

        return $this->loaded[$handle] ??= $this->load($handle);
    }

    /**
     * @return list<string>
     */
    public function handles(): array
    {
        $handles = array_map(fn (string $file): string => basename($file, '.yaml'), glob($this->path.'/globals/*.yaml') ?: []);
        sort($handles);

        return $handles;
    }

    private function file(string $handle): string
    {
        return $this->path.'/globals/'.$handle.'.yaml';
    }

    private function load(string $handle): GlobalSetDefinition
    {
        $file = $this->file($handle);
        $config = YamlFile::read($file);
        YamlFile::assertKeys($config, ['title', 'sites'], $file);

        $sites = YamlFile::assertHandleList($config['sites'] ?? [$this->sites->default()->handle], $file.' sites');

        foreach ($sites as $site) {
            if (! $this->sites->has($site)) {
                throw InvalidContentDefinition::at($file.' sites', "There is no site '{$site}'.");
            }
        }

        $default = $this->sites->default()->handle;

        if (in_array($default, $sites, true)) {
            $sites = [$default, ...array_values(array_diff($sites, [$default]))];
        }

        if (! $this->blueprints->exists('globals.'.$handle)) {
            throw InvalidContentDefinition::at($file, "There is no blueprint globals/{$handle}.yaml.");
        }

        return new GlobalSetDefinition(
            handle: $handle,
            title: YamlFile::assertText($config['title'] ?? $handle, $file.' title'),
            sites: $sites,
        );
    }
}
