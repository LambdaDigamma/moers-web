<?php

namespace Modules\Content\Assets;

use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Support\YamlFile;

/**
 * The asset container configs in `content/assets`: `title`, `disk` (default: the media
 * library's disk), `source_preset` and `warm_presets`. Presets must exist in
 * `config('content.presets')`.
 */
final class AssetContainers
{
    /**
     * @var array<string, AssetContainer>
     */
    private array $loaded = [];

    public function __construct(
        private readonly string $path,
        private readonly Presets $presets,
        private readonly BlueprintRegistry $blueprints,
        private readonly string $defaultDisk,
    ) {}

    public function exists(string $handle): bool
    {
        return preg_match('/^[a-z][a-z0-9_]*$/', $handle) === 1 && is_file($this->file($handle));
    }

    public function get(string $handle): AssetContainer
    {
        if (! $this->exists($handle)) {
            throw new InvalidContentDefinition("There is no asset container '{$handle}'.");
        }

        return $this->loaded[$handle] ??= $this->load($handle);
    }

    /**
     * @return list<string>
     */
    public function handles(): array
    {
        $handles = array_map(fn (string $file): string => basename($file, '.yaml'), glob($this->path.'/assets/*.yaml') ?: []);
        sort($handles);

        return $handles;
    }

    private function file(string $handle): string
    {
        return $this->path.'/assets/'.$handle.'.yaml';
    }

    private function load(string $handle): AssetContainer
    {
        $file = $this->file($handle);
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
