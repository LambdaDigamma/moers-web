<?php

namespace Modules\News\Http\Resources;

use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\News\Models\Post;
use OpenApi\Attributes as OA;

/**
 * A picture sized for phones: the phone conversion with its real size, or the original
 * while the conversion has not been generated.
 *
 * @mixin Media
 */
#[OA\Schema(
    schema: 'NewsImage',
    required: ['url', 'width', 'height', 'alt'],
    properties: [
        new OA\Property(property: 'url', type: 'string', format: 'uri'),
        new OA\Property(property: 'width', type: 'integer', nullable: true),
        new OA\Property(property: 'height', type: 'integer', nullable: true),
        new OA\Property(property: 'alt', type: 'string', nullable: true),
    ],
    type: 'object',
)]
class NewsImage extends JsonResource
{
    /**
     * A resource for the media, or null when its file is missing.
     */
    public static function fromMedia(?Media $media): ?self
    {
        if ($media === null || ! str_starts_with((string) $media->mime_type, 'image/')) {
            return null;
        }

        return self::urlFor($media) === '' ? null : new self($media);
    }

    public static function urlFor(Media $media): string
    {
        return $media->getFullUrl(self::conversionFor($media));
    }

    /**
     * @param  Request  $request
     * @return array{url: string, width: int|null, height: int|null, alt: string|null}
     */
    public function toArray($request): array
    {
        $conversionName = self::conversionFor($this->resource);
        $size = $conversionName === ''
            ? [
                'width' => $this->getCustomProperty('width') ?? $this->responsive_width,
                'height' => $this->getCustomProperty('height') ?? $this->responsive_height,
            ]
            : $this->getCustomProperty($conversionName, []);

        return [
            'url' => self::urlFor($this->resource),
            'width' => isset($size['width']) ? (int) $size['width'] : null,
            'height' => isset($size['height']) ? (int) $size['height'] : null,
            'alt' => $this->alt ?: null,
        ];
    }

    private static function conversionFor(Media $media): string
    {
        return $media->existsOnDisk(Post::PHONE_CONVERSION) ? Post::PHONE_CONVERSION : '';
    }
}
