<?php

namespace Modules\Content\Assets;

/**
 * An asset container config from `content/assets/{handle}.yaml`. Its fields (alt, credits, …)
 * are in the blueprint `resources/blueprints/assets/{handle}.yaml`.
 */
final readonly class AssetContainer
{
    /**
     * @param  string|null  $sourcePreset  the preset applied to every upload before it is stored
     * @param  list<string>  $warmPresets  the presets made right after an upload
     */
    public function __construct(
        public string $handle,
        public string $title,
        public string $disk,
        public ?string $sourcePreset,
        public array $warmPresets,
    ) {}

    public function blueprintKey(): string
    {
        return 'assets.'.$this->handle;
    }
}
