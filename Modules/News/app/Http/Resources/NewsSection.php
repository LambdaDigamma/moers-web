<?php

namespace Modules\News\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * A section of the news tab. The resource is the array built by FestivalNewsController:
 * `id`, `layout`, `title`, `link` and the `posts` of the section.
 */
#[OA\Schema(
    schema: 'NewsSection',
    required: ['id', 'layout', 'title', 'items', 'link'],
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'featured'),
        new OA\Property(property: 'layout', type: 'string', enum: ['hero', 'videos', 'list', 'grid']),
        new OA\Property(property: 'title', type: 'string', nullable: true),
        new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/NewsItem')),
        new OA\Property(
            property: 'link',
            required: ['title', 'url'],
            properties: [
                new OA\Property(property: 'title', type: 'string'),
                new OA\Property(property: 'url', type: 'string', format: 'uri'),
            ],
            type: 'object',
            nullable: true,
        ),
    ],
    type: 'object',
)]
class NewsSection extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->resource['id'],
            'layout' => $this->resource['layout'],
            'title' => $this->resource['title'],
            'items' => NewsItem::collection($this->resource['posts']),
            'link' => $this->resource['link'],
        ];
    }
}
