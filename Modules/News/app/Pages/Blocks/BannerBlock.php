<?php

namespace Modules\News\Pages\Blocks;

use Modules\News\Models\Post;

/**
 * A large picture with a title that may lead somewhere: an address (`url`), a post or a page.
 * A link whose post or page cannot be shown (any more) is left out, the banner stays.
 */
final readonly class BannerBlock implements PageBlock
{
    /**
     * @param  array{url: string, width: int|null, height: int|null, alt: string|null, credits: string|null}  $image
     * @param  array{id: string, title: string}|null  $page
     */
    public function __construct(
        public string $id,
        public array $image,
        public string $title,
        public ?string $subtitle = null,
        public ?string $url = null,
        public ?Post $post = null,
        public ?array $page = null,
    ) {}

    public function type(): PageBlockType
    {
        return PageBlockType::Banner;
    }
}
