<?php

namespace Modules\News\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The news tab: the resource is the ordered list of sections.
 */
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
