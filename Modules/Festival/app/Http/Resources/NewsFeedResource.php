<?php

namespace Modules\Festival\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Modules\News\Pages\Blocks\SectionBlock;
use OpenApi\Attributes as OA;

/**
 * The resource is the list of sections.
 */
#[OA\Schema(
    schema: 'NewsFeed',
    description: 'The news tab: sections that have posts, in display order.',
    required: ['sections'],
    properties: [
        new OA\Property(property: 'sections', description: 'The sections that have posts, in display order.', type: 'array', items: new OA\Items(ref: '#/components/schemas/NewsSection')),
    ],
    type: 'object',
)]
class NewsFeedResource extends JsonResource
{
    /**
     * @param  Collection<int, SectionBlock>  $sections
     */
    public function __construct(Collection $sections)
    {
        parent::__construct($sections);
    }

    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'sections' => NewsSectionResource::collection($this->resource),
        ];
    }
}
