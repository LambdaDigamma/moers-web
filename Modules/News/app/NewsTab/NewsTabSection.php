<?php

namespace Modules\News\NewsTab;

use Illuminate\Support\Collection;
use Modules\News\Models\Post;

/**
 * A section of the news tab as the apps receive it: filled with the posts it shows.
 */
final readonly class NewsTabSection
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
