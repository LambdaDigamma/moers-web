<?php

namespace Modules\Festival\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Festival\Content\ContentBlocks;
use Modules\News\Models\Post;
use OpenApi\Attributes as OA;

/**
 * @mixin Post
 */
#[OA\Schema(
    schema: 'NewsArticle',
    description: 'A post with its body.',
    required: ['item', 'blocks'],
    properties: [
        new OA\Property(property: 'item', ref: '#/components/schemas/NewsItem'),
        new OA\Property(property: 'blocks', type: 'array', items: new OA\Items(ref: '#/components/schemas/ContentBlock')),
    ],
    type: 'object',
)]
class NewsArticleResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'item' => new NewsItemResource($this->resource),
            'blocks' => app(ContentBlocks::class)->forPost($this->resource),
        ];
    }
}
