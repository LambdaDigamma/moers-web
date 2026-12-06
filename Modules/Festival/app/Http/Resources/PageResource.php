<?php

namespace Modules\Festival\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Content\Models\Entry;
use Modules\News\Pages\Blocks\PageBlock;
use OpenApi\Attributes as OA;

/**
 * A page in the language it was served in. `id` is the page's own id in every language.
 *
 * @property Entry $resource the page's origin
 */
#[OA\Schema(
    schema: 'Page',
    description: 'A screen of the app, built from blocks.',
    required: ['id', 'title', 'blocks'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'blocks', description: 'In display order. Blocks with nothing to show are left out.', type: 'array', items: new OA\Items(ref: '#/components/schemas/PageBlock')),
    ],
    type: 'object',
)]
class PageResource extends JsonResource
{
    /**
     * @param  list<PageBlock>  $blocks
     */
    public function __construct(Entry $origin, private readonly string $title, private readonly array $blocks)
    {
        parent::__construct($origin);
    }

    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->resource->getKey(),
            'title' => $this->title,
            'blocks' => PageBlockResource::collection($this->blocks),
        ];
    }
}
