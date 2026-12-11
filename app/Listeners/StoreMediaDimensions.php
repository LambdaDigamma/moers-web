<?php

namespace App\Listeners;

use App\Models\Media;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\Conversions\Events\ConversionHasBeenCompletedEvent;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;
use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;
use Throwable;

/**
 * Stores the pixel size of pictures in the custom properties of their media, so the API can
 * send a width and height without reading files while it answers a request.
 *
 * The original is stored as `width` and `height`, the phone conversion as `phone.width`
 * and `phone.height`.
 */
class StoreMediaDimensions
{
    public function handleMediaAdded(MediaHasBeenAddedEvent $event): void
    {
        $this->store($event->media, '');
    }

    public function handleConversionCompleted(ConversionHasBeenCompletedEvent $event): void
    {
        if ($event->conversion->getName() === Media::PHONE_CONVERSION) {
            $this->store($event->media, Media::PHONE_CONVERSION);
        }
    }

    /**
     * Measures the original file again, for media added before sizes were stored.
     */
    public function storeSizeOfOriginal(BaseMedia $media): bool
    {
        return $this->store($media, '');
    }

    /**
     * Measures the generated phone conversion again, for media converted before sizes were stored.
     */
    public function storeSizeOfPhoneConversion(BaseMedia $media): bool
    {
        return $this->store($media, Media::PHONE_CONVERSION);
    }

    /**
     * Whether a size was stored; false for files that are no pictures or cannot be measured.
     */
    private function store(BaseMedia $media, string $conversionName): bool
    {
        if (! str_starts_with((string) $media->mime_type, 'image/')) {
            return false;
        }

        $size = $this->imageSize($media, $conversionName);

        if ($size === null) {
            return false;
        }

        /*
         * The size is written through a fresh model: the instance of the event is still in use
         * by the media library, and saving stale custom properties from it would drop a size
         * stored by the other handler.
         */
        $freshMedia = Media::query()->find($media->getKey());

        if (! $freshMedia instanceof Media) {
            return false;
        }

        if ($conversionName === '') {
            $freshMedia->setCustomProperty('width', $size['width']);
            $freshMedia->setCustomProperty('height', $size['height']);
        } else {
            $freshMedia->setCustomProperty($conversionName, $size);
        }

        $freshMedia->save();

        return true;
    }

    /**
     * @return array{width: int, height: int}|null
     */
    private function imageSize(BaseMedia $media, string $conversionName): ?array
    {
        try {
            $disk = $conversionName === '' ? $media->disk : ($media->conversions_disk ?: $media->disk);
            $contents = Storage::disk($disk)->get($media->getPathRelativeToRoot($conversionName));
            $size = is_string($contents) ? getimagesizefromstring($contents) : false;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        return ['width' => $size[0], 'height' => $size[1]];
    }
}
