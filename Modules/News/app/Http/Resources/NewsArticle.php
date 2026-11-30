<?php

namespace Modules\News\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\News\Actions\BuildPostBlocks;
use Modules\News\Models\Post;

/**
 * A post with its body as a list of typed blocks.
 *
 * @mixin Post
 */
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
