<?php

namespace Modules\Content\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Content\Assets\AssetRepository;

/**
 * Makes the presets of an uploaded or replaced asset. Skips assets that were replaced (or
 * deleted) after it was queued; the newer upload queued its own job.
 */
class WarmAssetPresets implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $assetId,
        public string $version,
    ) {}

    public function handle(AssetRepository $assets): void
    {
        $assets->warm($this->assetId, $this->version);
    }
}
