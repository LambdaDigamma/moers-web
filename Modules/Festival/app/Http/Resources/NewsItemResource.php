<?php

namespace Modules\Festival\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use Modules\Festival\News\NewsItemKind;
use Modules\News\Models\Post;
use OpenApi\Attributes as OA;

/**
 * @mixin Post
 */
#[OA\Schema(
    schema: 'NewsItem',
    description: 'A post as the news tab shows it.',
    required: ['id', 'kind', 'title', 'summary', 'published_at', 'url'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'kind', type: 'string', enum: ['article', 'video', 'instagram']),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'summary', type: 'string', nullable: true),
        new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'image', ref: '#/components/schemas/Image', description: 'Left out when the post has no picture.'),
        new OA\Property(property: 'video', ref: '#/components/schemas/Video', description: 'Left out when the post has no video.'),
        new OA\Property(property: 'url', description: 'Where the post lives on the web: its own link, such as the Instagram post, or else its page on the Mein Moers website.', type: 'string', format: 'uri'),
    ],
    type: 'object',
)]
class NewsItemResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $isInstagram = $this->extras?->get('type') === 'instagram';
        $video = VideoResource::ofPost($this->resource);
        $title = trim((string) $this->title);
        $summary = trim((string) $this->summary);

        $kind = match (true) {
            $isInstagram => NewsItemKind::Instagram,
            $video !== null => NewsItemKind::Video,
            default => NewsItemKind::Article,
        };

        if ($isInstagram && str_ends_with($title, '...')) {
            $title = Str::of($title)->beforeLast('...')->append('…')->toString();
        }

        return [
            'id' => $this->id,
            'kind' => $kind->value,
            'title' => $title,
            'summary' => $summary === '' ? null : $summary,
            'published_at' => $this->published_at?->toIso8601ZuluString(),
            'image' => $this->whenNotNull(ImageResource::fromMedia($this->getFirstMedia(Post::HEADER_COLLECTION))),
            'video' => $this->whenNotNull($video),
            'url' => $this->external_href ?: route('news.show', ['anypost' => $this->id]),
        ];
    }
}
