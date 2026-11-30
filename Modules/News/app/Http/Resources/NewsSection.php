<?php

namespace Modules\News\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A section of the news tab. The resource is the array built by FestivalNewsController:
 * `id`, `layout`, `title`, `link` and the `posts` of the section.
 */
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
