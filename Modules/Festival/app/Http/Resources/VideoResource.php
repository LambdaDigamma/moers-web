<?php

namespace Modules\Festival\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\News\Models\Post;
use Modules\News\PostVideo;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Video',
    description: 'A video file or an HLS playlist the system player can open.',
    required: ['url', 'poster_url', 'width', 'height', 'duration'],
    properties: [
        new OA\Property(property: 'url', type: 'string', format: 'uri'),
        new OA\Property(property: 'poster_url', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'width', description: 'In pixels.', type: 'integer', nullable: true),
        new OA\Property(property: 'height', description: 'In pixels.', type: 'integer', nullable: true),
        new OA\Property(property: 'duration', description: 'In seconds.', type: 'number', format: 'double', nullable: true),
    ],
    type: 'object',
)]
class VideoResource extends JsonResource
{
    public function __construct(PostVideo $video, private readonly ?string $fallbackPosterUrl = null)
    {
        parent::__construct($video);
    }

    /**
     * The video of a post, with its poster picture or header picture as the poster.
     */
    public static function ofPost(Post $post): ?self
    {
        $video = PostVideo::of($post);

        if ($video === null) {
            return null;
        }

        $poster = $post->getFirstMedia(Post::VIDEO_POSTER_COLLECTION) ?? $post->getFirstMedia(Post::HEADER_COLLECTION);

        return new self($video, $poster === null ? null : (ImageResource::urlFor($poster) ?: null));
    }

    /**
     * @param  Request  $request
     * @return array{url: string, poster_url: string|null, width: int|null, height: int|null, duration: float|null}
     */
    public function toArray($request): array
    {
        /** @var PostVideo $video */
        $video = $this->resource;

        return [
            'url' => $video->url,
            'poster_url' => $video->posterUrl ?? $this->fallbackPosterUrl,
            'width' => $video->width,
            'height' => $video->height,
            'duration' => $video->duration,
        ];
    }
}
