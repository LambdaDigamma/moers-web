<?php

namespace Modules\Content\Collections;

use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Sites\Sites;
use Modules\Content\Support\YamlDefinitions;
use Modules\Content\Support\YamlFile;

/**
 * The collection configs in `content/collections`. A config has `title`, `sites`, `propagate`,
 * `revisions` and optionally `blueprints`; without it, every blueprint in
 * `resources/blueprints/collections/{handle}` belongs to the collection.
 *
 * @extends YamlDefinitions<CollectionDefinition>
 */
final class Collections extends YamlDefinitions
{
    /**
     * The collection of the pages the apps show.
     */
    public const string PAGES = 'pages';

    public function __construct(
        string $path,
        private readonly Sites $sites,
        private readonly BlueprintRegistry $blueprints,
    ) {
        parent::__construct($path);
    }

    protected function directory(): string
    {
        return 'collections';
    }

    protected function kind(): string
    {
        return 'collection';
    }

    protected function load(string $handle, string $file): CollectionDefinition
    {
        $config = YamlFile::read($file);
        YamlFile::assertKeys($config, ['title', 'sites', 'propagate', 'revisions', 'blueprints'], $file);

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

        $blueprints = array_key_exists('blueprints', $config)
            ? YamlFile::assertHandleList($config['blueprints'], $file.' blueprints')
            : $this->blueprints->collectionBlueprints($handle);

        if ($blueprints === []) {
            throw InvalidContentDefinition::at($file, "The collection has no blueprint in resources/blueprints/collections/{$handle}.");
        }

        foreach ($blueprints as $blueprint) {
            if (! $this->blueprints->exists("collections.{$handle}.{$blueprint}")) {
                throw InvalidContentDefinition::at($file.' blueprints', "There is no blueprint collections/{$handle}/{$blueprint}.yaml.");
            }
        }

        return new CollectionDefinition(
            handle: $handle,
            title: YamlFile::assertText($config['title'] ?? $handle, $file.' title'),
            sites: $sites,
            propagate: YamlFile::assertBoolean($config['propagate'] ?? false, $file.' propagate'),
            revisions: YamlFile::assertBoolean($config['revisions'] ?? false, $file.' revisions'),
            blueprints: $blueprints,
        );
    }
}
