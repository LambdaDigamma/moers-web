<?php

namespace Modules\Festival\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\News\Pages\Blocks\BannerBlock;
use Modules\News\Pages\Blocks\PageBlock;
use Modules\News\Pages\Blocks\SectionBlock;
use Modules\News\Pages\Blocks\TextBlock;
use OpenApi\Attributes as OA;

/**
 * @property PageBlock $resource
 */
#[OA\Schema(
    schema: 'PageBlock',
    description: 'One block of a page, drawn in order. A new block type or section layout comes with a new API version; clients pinned to an older version never receive it.',
    oneOf: [
        new OA\Schema(ref: '#/components/schemas/PageSectionBlock'),
        new OA\Schema(ref: '#/components/schemas/PageTextBlock'),
        new OA\Schema(ref: '#/components/schemas/PageBannerBlock'),
    ],
    discriminator: new OA\Discriminator(
        propertyName: 'type',
        mapping: [
            'section' => '#/components/schemas/PageSectionBlock',
            'text' => '#/components/schemas/PageTextBlock',
            'banner' => '#/components/schemas/PageBannerBlock',
        ],
    ),
)]
#[OA\Schema(
    schema: 'PageSectionBlock',
    description: 'Posts drawn with a layout: the newest posts of feeds, or posts picked by the editors.',
    required: ['type', 'id', 'layout', 'items'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['section']),
        new OA\Property(property: 'id', description: 'Stays the same while the block exists.', type: 'string'),
        new OA\Property(property: 'layout', type: 'string', enum: ['hero', 'videos', 'list', 'grid']),
        new OA\Property(property: 'title', description: 'Left out when the section shows no title.', type: 'string'),
        new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/NewsItem')),
        new OA\Property(property: 'link', ref: '#/components/schemas/Link', description: 'A link for the section header, e.g. the Instagram profile. Left out when there is none.'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PageTextBlock',
    description: 'Rich text with an optional heading.',
    required: ['type', 'id', 'text'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['text']),
        new OA\Property(property: 'id', type: 'string'),
        new OA\Property(property: 'heading', description: 'Left out when there is none.', type: 'string'),
        new OA\Property(property: 'text', ref: '#/components/schemas/RichTextNode', description: 'A ProseMirror document (`type: doc`).'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PageBannerBlock',
    description: 'A large picture with a title. It leads to at most one of `url`, `post` or `page`; without any, it is not tappable.',
    required: ['type', 'id', 'image', 'title'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['banner']),
        new OA\Property(property: 'id', type: 'string'),
        new OA\Property(property: 'image', ref: '#/components/schemas/Image'),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'subtitle', description: 'Left out when there is none.', type: 'string'),
        new OA\Property(property: 'url', description: 'An address on the web to open.', type: 'string', format: 'uri'),
        new OA\Property(property: 'post', ref: '#/components/schemas/NewsItem', description: 'A post to open, through `GET /v2/festival/news/{post}`.'),
        new OA\Property(property: 'page', ref: '#/components/schemas/PageReference', description: 'A page to open, through `GET /v2/festival/pages/{page}`.'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PageReference',
    description: 'A page another block leads to.',
    required: ['id', 'title'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'title', type: 'string'),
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
class PageBlockResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $block = $this->resource;

        return [
            'type' => $block->type()->value,
            ...match (true) {
                $block instanceof SectionBlock => $this->section($block),
                $block instanceof TextBlock => $this->text($block),
                $block instanceof BannerBlock => $this->banner($block),
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function section(SectionBlock $block): array
    {
        return [
            'id' => $block->id,
            'layout' => $block->layout->value,
            'title' => $this->whenNotNull($block->title),
            'items' => NewsItemResource::collection($block->items),
            'link' => $this->whenNotNull($block->link),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function text(TextBlock $block): array
    {
        return [
            'id' => $block->id,
            'heading' => $this->whenNotNull($block->heading),
            'text' => ['type' => 'doc', 'content' => $block->text],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function banner(BannerBlock $block): array
    {
        return [
            'id' => $block->id,
            'image' => $block->image,
            'title' => $block->title,
            'subtitle' => $this->whenNotNull($block->subtitle),
            'url' => $this->whenNotNull($block->url),
            'post' => $this->whenNotNull($block->post === null ? null : new NewsItemResource($block->post)),
            'page' => $this->whenNotNull($block->page),
        ];
    }
}
