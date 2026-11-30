<?php

namespace Modules\News\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * The news tab: the resource is the ordered list of sections.
 */
#[OA\Schema(
    schema: 'NewsFeed',
    description: 'The news tab of the festival app.',
    required: ['sections'],
    properties: [
        new OA\Property(property: 'sections', description: 'The sections that have posts, in display order.', type: 'array', items: new OA\Items(ref: '#/components/schemas/NewsSection')),
    ],
    type: 'object',
)]
class NewsFeed extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array{sections: mixed}
     */
    public function toArray($request): array
    {
        return [
            'sections' => NewsSection::collection($this->resource),
        ];
    }
}
