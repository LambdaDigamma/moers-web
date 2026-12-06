<?php

namespace App\Api\Changes;

use App\Api\VersionChange;
use Illuminate\Http\Request;
use Modules\News\NewsTab\NewsSectionLayout;
use Modules\News\Pages\Blocks\PageBlockType;

/**
 * A version that adds a page block type or a section layout. Older clients reject what they do
 * not know, so the blocks are left out of the pages they receive. A concrete change names its
 * types or layouts and is registered for its version in config/api.php.
 */
abstract class DropPageBlocks extends VersionChange
{
    /**
     * The block types of the first version of the pages API; every later type is claimed by a
     * DropPageBlocks change.
     *
     * @var list<string>
     */
    public const array BASE_TYPES = ['section', 'text', 'banner'];

    /**
     * The section layouts of the first version of the pages API.
     *
     * @var list<string>
     */
    public const array BASE_LAYOUTS = ['hero', 'videos', 'list', 'grid'];

    /**
     * The block types older clients do not know.
     *
     * @return list<PageBlockType>
     */
    public function types(): array
    {
        return [];
    }

    /**
     * The section layouts older clients do not know; sections drawn with them are left out.
     *
     * @return list<NewsSectionLayout>
     */
    public function layouts(): array
    {
        return [];
    }

    public function routes(): array
    {
        return ['festival.v2.pages.show', 'festival.v2.screens.*'];
    }

    public function downgrade(array $payload, Request $request): array
    {
        $blocks = $payload['data']['blocks'] ?? null;

        if (! is_array($blocks)) {
            return $payload;
        }

        $payload['data']['blocks'] = array_values(array_filter($blocks, fn (mixed $block): bool => ! $this->drops($block)));

        return $payload;
    }

    private function drops(mixed $block): bool
    {
        if (! is_array($block)) {
            return false;
        }

        $types = array_map(fn (PageBlockType $type): string => $type->value, $this->types());
        $layouts = array_map(fn (NewsSectionLayout $layout): string => $layout->value, $this->layouts());

        return in_array($block['type'] ?? null, $types, true)
            || (($block['type'] ?? null) === PageBlockType::Section->value && in_array($block['layout'] ?? null, $layouts, true));
    }
}
