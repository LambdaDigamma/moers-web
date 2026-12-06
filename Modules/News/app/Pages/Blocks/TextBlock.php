<?php

namespace Modules\News\Pages\Blocks;

/**
 * Rich text with an optional heading.
 */
final readonly class TextBlock implements PageBlock
{
    /**
     * @param  list<array<string, mixed>>  $text  the rich text nodes, as the bard field delivers them
     */
    public function __construct(
        public string $id,
        public ?string $heading,
        public array $text,
    ) {}

    public function type(): PageBlockType
    {
        return PageBlockType::Text;
    }
}
