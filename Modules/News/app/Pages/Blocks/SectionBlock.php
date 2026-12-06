<?php

namespace Modules\News\Pages\Blocks;

use Illuminate\Support\Collection;
use Modules\News\Models\Post;
use Modules\News\NewsTab\NewsSectionLayout;

/**
 * A row of posts drawn with a layout: a feed section filled from its feeds, or picked posts.
 */
final readonly class SectionBlock implements PageBlock
{
    /**
     * @param  Collection<int, Post>  $items
     * @param  array{title: string, url: string}|null  $link
     */
    public function __construct(
        public string $id,
        public NewsSectionLayout $layout,
        public ?string $title,
        public Collection $items,
        public ?array $link = null,
    ) {}

    public function type(): PageBlockType
    {
        return PageBlockType::Section;
    }
}
