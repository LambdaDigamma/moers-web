<?php

namespace Modules\News\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\News\Actions\BuildPostBlocks;
use Modules\News\Models\Post;
use OpenApi\Attributes as OA;

/**
 * A post with its body as a list of typed blocks.
 *
 * @mixin Post
 */
#[OA\Schema(
    schema: 'NewsArticle',
    description: 'A post with its body as a list of typed blocks.',
    required: ['item', 'blocks'],
    properties: [
        new OA\Property(property: 'item', ref: '#/components/schemas/NewsItem', description: 'The post as it appears in the feed.'),
        new OA\Property(property: 'blocks', type: 'array', items: new OA\Items(ref: '#/components/schemas/NewsBlock')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'NewsBlock',
    oneOf: [
        new OA\Schema(ref: '#/components/schemas/NewsTextBlock'),
        new OA\Schema(ref: '#/components/schemas/NewsQuoteBlock'),
        new OA\Schema(ref: '#/components/schemas/NewsImageBlock'),
        new OA\Schema(ref: '#/components/schemas/NewsGalleryBlock'),
        new OA\Schema(ref: '#/components/schemas/NewsVideoBlock'),
        new OA\Schema(ref: '#/components/schemas/NewsLinkBlock'),
    ],
    discriminator: new OA\Discriminator(
        propertyName: 'type',
        mapping: [
            'text' => '#/components/schemas/NewsTextBlock',
            'quote' => '#/components/schemas/NewsQuoteBlock',
            'image' => '#/components/schemas/NewsImageBlock',
            'gallery' => '#/components/schemas/NewsGalleryBlock',
            'video' => '#/components/schemas/NewsVideoBlock',
            'link' => '#/components/schemas/NewsLinkBlock',
        ],
    ),
)]
#[OA\Schema(
    schema: 'NewsTextBlock',
    required: ['type', 'text'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['text']),
        new OA\Property(property: 'text', type: 'object', description: 'A ProseMirror document (`type: doc`) with headings, paragraphs, lists and marks.'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'NewsQuoteBlock',
    required: ['type', 'text', 'source'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['quote']),
        new OA\Property(property: 'text', type: 'string'),
        new OA\Property(property: 'source', type: 'string', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'NewsImageBlock',
    required: ['type', 'image', 'caption'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['image']),
        new OA\Property(property: 'image', ref: '#/components/schemas/NewsImage'),
        new OA\Property(property: 'caption', type: 'string', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'NewsGalleryBlock',
    required: ['type', 'images'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['gallery']),
        new OA\Property(property: 'images', type: 'array', items: new OA\Items(ref: '#/components/schemas/NewsImage')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'NewsVideoBlock',
    required: ['type', 'video', 'caption'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['video']),
        new OA\Property(property: 'video', ref: '#/components/schemas/NewsVideo'),
        new OA\Property(property: 'caption', type: 'string', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'NewsLinkBlock',
    required: ['type', 'title', 'url'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['link']),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'url', type: 'string', format: 'uri'),
    ],
    type: 'object',
)]
class NewsArticle extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array{item: NewsItem, blocks: array<int, array<string, mixed>>}
     */
    public function toArray($request): array
    {
        return [
            'item' => new NewsItem($this->resource),
            'blocks' => app(BuildPostBlocks::class)->execute($this->resource),
        ];
    }
}
