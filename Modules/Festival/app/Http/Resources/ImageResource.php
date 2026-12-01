<?php

namespace Modules\Festival\Http\Resources;

use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin Media
 */
#[OA\Schema(
    schema: 'Image',
    description: 'A picture sized for phones, at most 1200 px wide.',
    required: ['url', 'width', 'height', 'alt', 'credits'],
    properties: [
        new OA\Property(property: 'url', type: 'string', format: 'uri'),
        new OA\Property(property: 'width', description: 'In pixels; null when unknown.', type: 'integer', nullable: true),
        new OA\Property(property: 'height', description: 'In pixels; null when unknown.', type: 'integer', nullable: true),
        new OA\Property(property: 'alt', type: 'string', nullable: true),
        new OA\Property(property: 'credits', description: 'Who took or owns the picture.', type: 'string', nullable: true),
    ],
    type: 'object',
)]
class ImageResource extends JsonResource
{
    /**
     * A resource for the media, or null when it is no picture or its file is missing.
     */
    public static function fromMedia(?Media $media): ?self
    {
        if ($media === null || ! str_starts_with((string) $media->mime_type, 'image/')) {
            return null;
        }

        return self::urlFor($media) === '' ? null : new self($media);
    }

    /**
     * The URL of the phone conversion, or of the original while the conversion is missing.
     */
    public static function urlFor(Media $media): string
    {
        return $media->getFullUrl(self::conversionFor($media));
    }

    /**
     * @param  Request  $request
     * @return array{url: string, width: int|null, height: int|null, alt: string|null, credits: string|null}
     */
    public function toArray($request): array
    {
        $conversionName = self::conversionFor($this->resource);
        $size = $conversionName === ''
            ? ['width' => $this->getCustomProperty('width'), 'height' => $this->getCustomProperty('height')]
            : $this->getCustomProperty($conversionName, []);

        return [
            'url' => self::urlFor($this->resource),
            'width' => isset($size['width']) ? (int) $size['width'] : null,
            'height' => isset($size['height']) ? (int) $size['height'] : null,
            'alt' => $this->alt ?: null,
            'credits' => $this->credits ?: null,
        ];
    }

    private static function conversionFor(Media $media): string
    {
        return $media->existsOnDisk(Media::PHONE_CONVERSION) ? Media::PHONE_CONVERSION : '';
    }
}
