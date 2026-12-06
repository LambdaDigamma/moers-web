<?php

namespace Modules\Content\Globals;

use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Sites\Sites;
use Modules\Content\Support\YamlDefinitions;
use Modules\Content\Support\YamlFile;

/**
 * The global set configs in `content/globals`, each with `title` and `sites`.
 *
 * @extends YamlDefinitions<GlobalSetDefinition>
 */
final class GlobalSets extends YamlDefinitions
{
    public function __construct(
        string $path,
        private readonly Sites $sites,
        private readonly BlueprintRegistry $blueprints,
    ) {
        parent::__construct($path);
    }

    protected function directory(): string
    {
        return 'globals';
    }

    protected function kind(): string
    {
        return 'global set';
    }

    protected function load(string $handle, string $file): GlobalSetDefinition
    {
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
