<?php

namespace Modules\News;

use Modules\News\Models\Post;

/**
 * The video of a post: the file in its `video` media collection, or a stream hosted elsewhere
 * (`extras.video`, e.g. an HLS playlist). Width, height and duration come from the editor.
 *
 * The file's URL is built from the database, like the URLs of pictures, without asking the
 * storage whether the file exists.
 */
final readonly class PostVideo
{
    public function __construct(
        public string $url,
        public ?int $width = null,
        public ?int $height = null,
        public ?float $duration = null,
        public ?string $posterUrl = null,
    ) {}

    public static function of(Post $post): ?self
    {
        $media = $post->getFirstMedia(Post::VIDEO_COLLECTION);

        if ($media !== null) {
            return self::fromValues($media->storedFullUrl(), $media->custom_properties);
        }

        $external = $post->extras?->get('video');

        if (is_array($external) && is_string($external['url'] ?? null) && $external['url'] !== '') {
            return self::fromValues($external['url'], $external);
        }

        return null;
    }

    /**
     * A video from stored values: `width`, `height` and `duration` as the editor saves them, and
     * an optional `poster_url`.
     *
     * @param  array<string, mixed>  $values
     */
    public static function fromValues(string $url, array $values): self
    {
        $posterUrl = $values['poster_url'] ?? null;

        return new self(
            url: $url,
            width: is_numeric($values['width'] ?? null) ? (int) $values['width'] : null,
            height: is_numeric($values['height'] ?? null) ? (int) $values['height'] : null,
            duration: is_numeric($values['duration'] ?? null) ? (float) $values['duration'] : null,
            posterUrl: is_string($posterUrl) && $posterUrl !== '' ? $posterUrl : null,
        );
    }
}
