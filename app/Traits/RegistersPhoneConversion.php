<?php

namespace App\Traits;

use App\Models\Media;
use Spatie\Image\Enums\Fit;

/**
 * The picture apps load: at most 1200 px wide, never upscaled. Its real size is stored on the
 * media by App\Listeners\StoreMediaDimensions.
 */
trait RegistersPhoneConversion
{
    protected function addPhoneConversion(): void
    {
        $this
            ->addMediaConversion(Media::PHONE_CONVERSION)
            ->fit(Fit::Max, 1200, 2400);
    }
}
