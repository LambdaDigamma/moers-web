<?php

namespace App\Services\MediaLibrary;

use Illuminate\Support\Collection;
use Spatie\MediaLibrary\ResponsiveImages\WidthCalculator\FileSizeOptimizedWidthCalculator;

class ResponsiveImageWidthCalculator extends FileSizeOptimizedWidthCalculator
{
    private const int LARGE_IMAGE_PIXELS = 20_000_000;

    private const int MAX_LONG_EDGE = 2048;

    /**
     * GD holds both bitmaps during a resize. A second full-size copy of a 42 MP
     * city photo exceeds the 256 MiB worker limit. Keep the smaller sizes.
     *
     * @return Collection<int, int>
     */
    public function calculateWidths(int $fileSize, int $width, int $height): Collection
    {
        $widths = parent::calculateWidths(fileSize: $fileSize, width: $width, height: $height);

        if (config('media-library.image_driver') !== 'gd' || $width * $height <= self::LARGE_IMAGE_PIXELS) {
            return $widths;
        }

        $maxWidth = max(1, (int) floor(self::MAX_LONG_EDGE * $width / max($width, $height)));

        return $widths
            ->map(fn (int $target): int => min($target, $maxWidth))
            ->unique()
            ->values();
    }
}
