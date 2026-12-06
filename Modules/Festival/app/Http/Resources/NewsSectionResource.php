<?php

namespace Modules\Festival\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\News\Pages\Blocks\SectionBlock;
use OpenApi\Attributes as OA;

/**
 * @mixin SectionBlock
 */
#[OA\Schema(
    schema: 'NewsSection',
    description: 'A section of the news tab, drawn with its layout.',
    required: ['id', 'layout', 'title', 'items'],
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'featured'),
        new OA\Property(property: 'layout', type: 'string', enum: ['hero', 'videos', 'list', 'grid']),
        new OA\Property(property: 'title', type: 'string', nullable: true),
        new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/NewsItem')),
        new OA\Property(property: 'link', ref: '#/components/schemas/Link', description: 'A link for the section header, e.g. the Instagram profile. Left out when there is none.'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'Link',
    required: ['title', 'url'],
    properties: [
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'url', type: 'string', format: 'uri'),
    ],
    type: 'object',
)]
class NewsSectionResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'layout' => $this->layout->value,
            'title' => $this->title,
            'items' => NewsItemResource::collection($this->items),
            'link' => $this->whenNotNull($this->link),
        ];
    }
}
