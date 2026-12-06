<?php

namespace Modules\Content\Assets;

use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Support\YamlDefinitions;
use Modules\Content\Support\YamlFile;

/**
 * The asset container configs in `content/assets`: `title`, `disk` (default: the media
 * library's disk), `source_preset` and `warm_presets`. Presets must exist in
 * `config('content.presets')`.
 *
 * @extends YamlDefinitions<AssetContainer>
 */
final class AssetContainers extends YamlDefinitions
{
    public function __construct(
        string $path,
        private readonly Presets $presets,
        private readonly BlueprintRegistry $blueprints,
        private readonly string $defaultDisk,
    ) {
        parent::__construct($path);
    }

    protected function directory(): string
    {
        return 'assets';
    }

    protected function kind(): string
    {
        return 'asset container';
    }

    protected function load(string $handle, string $file): AssetContainer
    {
        $config = YamlFile::read($file);
        YamlFile::assertKeys($config, ['title', 'disk', 'source_preset', 'warm_presets'], $file);

        $disk = YamlFile::assertText($config['disk'] ?? $this->defaultDisk, $file.' disk');

        if (config("filesystems.disks.{$disk}") === null) {
            throw InvalidContentDefinition::at($file.' disk', "There is no filesystem disk '{$disk}'.");
        }

        $sourcePreset = $config['source_preset'] ?? null;
        $warmPresets = array_key_exists('warm_presets', $config) ? YamlFile::assertHandleList($config['warm_presets'], $file.' warm_presets') : [];

        foreach (array_filter([$sourcePreset, ...$warmPresets]) as $preset) {
            if (! is_string($preset) || ! $this->presets->has($preset)) {
                throw InvalidContentDefinition::at($file, 'There is no preset '.json_encode($preset).' in config/content.php.');
            }
        }

        if (! $this->blueprints->exists('assets.'.$handle)) {
            throw InvalidContentDefinition::at($file, "There is no blueprint assets/{$handle}.yaml.");
        }

        return new AssetContainer(
            handle: $handle,
            title: YamlFile::assertText($config['title'] ?? $handle, $file.' title'),
            disk: $disk,
            sourcePreset: $sourcePreset,
            warmPresets: $warmPresets,
        );
    }
}
