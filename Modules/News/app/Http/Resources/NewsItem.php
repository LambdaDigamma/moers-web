<?php

namespace Modules\News\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use Modules\News\Models\Post;
use OpenApi\Attributes as OA;

/**
 * A post as the apps show it in the news tab.
 *
 * @mixin Post
 */
#[OA\Schema(
    schema: 'NewsItem',
    required: ['id', 'kind', 'title', 'summary', 'published_at', 'image', 'video', 'url'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'kind', type: 'string', enum: ['article', 'video', 'instagram']),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'summary', type: 'string', nullable: true),
        new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'image', nullable: true, oneOf: [new OA\Schema(ref: '#/components/schemas/NewsImage')]),
        new OA\Property(property: 'video', nullable: true, oneOf: [new OA\Schema(ref: '#/components/schemas/NewsVideo')]),
        new OA\Property(property: 'url', type: 'string', format: 'uri'),
    ],
    type: 'object',
)]
class NewsItem extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $isInstagram = $this->extras?->get('type') === 'instagram';
        $video = NewsVideo::fromPost($this->resource);
        $title = trim((string) $this->title);
        $summary = trim((string) $this->summary);

        if ($isInstagram && str_ends_with($title, '...')) {
            $title = Str::of($title)->beforeLast('...')->append('…')->toString();
        }

        return [
            'id' => $this->id,
            'kind' => match (true) {
                $isInstagram => 'instagram',
                $video !== null => 'video',
                default => 'article',
            },
            'title' => $title,
            'summary' => $summary === '' ? null : $summary,
            'published_at' => $this->published_at?->toIso8601String(),
            'image' => NewsImage::fromMedia($this->getFirstMedia('header')),
            'video' => $video,
            'url' => $this->external_href ?: route('news.show', ['anypost' => $this->id]),
        ];
    }
}
