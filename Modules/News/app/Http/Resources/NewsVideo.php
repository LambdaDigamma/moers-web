<?php

namespace Modules\News\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\News\Models\Post;

/**
 * The video of a post: the file in its `video` media collection, or the URL in
 * `extras.video` for a stream hosted elsewhere, such as an HLS playlist.
 *
 * Width, height and duration (seconds) are the custom properties of the video media,
 * or the keys of `extras.video`.
 *
 * @mixin Post
 */
class NewsVideo extends JsonResource
{
    /**
     * A resource for the post, or null when it has no video.
     */
    public static function fromPost(Post $post): ?self
    {
        return self::source($post) === null ? null : new self($post);
    }

    /**
     * @param  Request  $request
     * @return array{url: string, poster_url: string|null, width: int|null, height: int|null, duration: float|null}
     */
    public function toArray($request): array
    {
        $source = self::source($this->resource) ?? [];
        $poster = $this->getFirstMedia('video_poster') ?? $this->getFirstMedia('header');
        $posterUrl = $poster === null ? '' : NewsImage::urlFor($poster);

        return [
            'url' => $source['url'],
            'poster_url' => ($source['poster_url'] ?? null) ?: ($posterUrl ?: null),
            'width' => is_numeric($source['width'] ?? null) ? (int) $source['width'] : null,
            'height' => is_numeric($source['height'] ?? null) ? (int) $source['height'] : null,
            'duration' => is_numeric($source['duration'] ?? null) ? (float) $source['duration'] : null,
        ];
    }

    /**
     * @return array{url: string, poster_url?: mixed, width?: mixed, height?: mixed, duration?: mixed}|null
     */
    private static function source(Post $post): ?array
    {
        $media = $post->getFirstMedia('video');
        $url = $media?->getFullUrl() ?? '';

        if ($url !== '') {
            return [
                'url' => $url,
                'width' => $media->getCustomProperty('width'),
                'height' => $media->getCustomProperty('height'),
                'duration' => $media->getCustomProperty('duration'),
            ];
        }

        $external = $post->extras?->get('video');

        if (is_array($external) && is_string($external['url'] ?? null) && $external['url'] !== '') {
            return $external;
        }

        return null;
    }
}
