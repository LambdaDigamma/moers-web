<?php

namespace Modules\Festival\News;

use Illuminate\Support\Collection;
use Modules\News\Models\Post;

final readonly class NewsSection
{
    /**
     * @param  array{title: string, url: string}|null  $link
     * @param  Collection<int, Post>  $posts
     */
    public function __construct(
        public string $id,
        public NewsSectionLayout $layout,
        public ?string $title,
        public ?array $link,
        public Collection $posts,
    ) {}
}
