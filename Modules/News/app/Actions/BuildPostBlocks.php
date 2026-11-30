<?php

namespace Modules\News\Actions;

use App\Blocks\VimeoVideo;
use App\Blocks\YoutubeVideo;
use App\Models\PageBlock;
use Modules\News\Http\Resources\NewsImage;
use Modules\News\Models\Post;

/**
 * Turns the body of a post into the typed blocks the apps render: `text` (a ProseMirror
 * document), `image`, `gallery`, `quote` and `link`.
 *
 * The body is the page linked to the post. Block quotes inside a text become `quote`
 * blocks, so a text block never holds one. A post without a page body yields its summary.
 */
class BuildPostBlocks
{
    /*
     * The image block is named here rather than through App\Blocks\ImageCollection: that class
     * needs Media Library Pro, which is not installed, and cannot be loaded.
     */
    private const IMAGE_BLOCK_TYPE = 'image-collection';

    private const IMAGE_COLLECTION = 'images';

    /**
     * @return array<int, array<string, mixed>>
     */
    public function execute(Post $post): array
    {
        $post->loadMissing(['page.blocks.media']);

        $blocks = collect($post->page?->blocks ?? [])
            ->flatMap(fn (PageBlock $block): array => $this->blocksForPageBlock($block))
            ->values()
            ->all();

        if ($blocks !== []) {
            return $blocks;
        }

        $summary = trim((string) $post->summary);

        return $summary === '' ? [] : [$this->textBlock($this->paragraphs($summary))];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function blocksForPageBlock(PageBlock $pageBlock): array
    {
        $data = $pageBlock->getTranslation('data', app()->getLocale());
        $data = is_array($data) ? $data : [];
        $blocks = [];

        if (is_string($data['title'] ?? null) && trim($data['title']) !== '') {
            $blocks[] = $this->textBlock([[
                'type' => 'heading',
                'attrs' => ['level' => 2],
                'content' => [['type' => 'text', 'text' => trim($data['title'])]],
            ]]);
        }

        if (is_array($data['text'] ?? null)) {
            array_push($blocks, ...$this->blocksForDocument($data['text']));
        }

        if ($pageBlock->type === self::IMAGE_BLOCK_TYPE) {
            array_push($blocks, ...$this->imageBlocks($pageBlock));
        }

        $videoId = $data['video_id'] ?? null;

        if ((is_string($videoId) || is_int($videoId)) && (string) $videoId !== '') {
            $link = match ($pageBlock->type) {
                YoutubeVideo::typeIdentifier() => ['title' => 'YouTube', 'url' => 'https://www.youtube.com/watch?v='.$videoId],
                VimeoVideo::typeIdentifier() => ['title' => 'Vimeo', 'url' => 'https://vimeo.com/'.$videoId],
                default => null,
            };

            if ($link !== null) {
                $blocks[] = ['type' => 'link', ...$link];
            }
        }

        foreach ($pageBlock->children as $child) {
            array_push($blocks, ...$this->blocksForPageBlock($child));
        }

        return $blocks;
    }

    /**
     * Splits a document at its block quotes.
     *
     * @param  array<string, mixed>  $document
     * @return array<int, array<string, mixed>>
     */
    private function blocksForDocument(array $document): array
    {
        $blocks = [];
        $nodes = [];

        foreach ($document['content'] ?? [] as $node) {
            if (! is_array($node)) {
                continue;
            }

            if (($node['type'] ?? null) !== 'blockquote') {
                $nodes[] = $node;

                continue;
            }

            $blocks[] = $this->textBlock($nodes);
            $blocks[] = $this->quoteBlock($node);
            $nodes = [];
        }

        $blocks[] = $this->textBlock($nodes);

        return array_values(array_filter($blocks));
    }

    /**
     * @param  array<int, array<string, mixed>>  $nodes
     * @return array<string, mixed>|null
     */
    private function textBlock(array $nodes): ?array
    {
        $document = ['type' => 'doc', 'content' => $nodes];

        if (trim($this->plainText($document)) === '') {
            return null;
        }

        return ['type' => 'text', 'text' => $document];
    }

    /**
     * A quote with its source: a last paragraph that starts with a dash names the source.
     *
     * @param  array<string, mixed>  $blockquote
     * @return array<string, mixed>|null
     */
    private function quoteBlock(array $blockquote): ?array
    {
        $lines = collect($blockquote['content'] ?? [])
            ->filter(fn (mixed $node): bool => is_array($node))
            ->map(fn (array $node): string => trim($this->plainText($node)))
            ->filter()
            ->values();

        $source = null;

        if ($lines->count() > 1 && preg_match('/^[—–-]+\s*(.+)$/u', $lines->last(), $matches) === 1) {
            $source = $matches[1];
            $lines->pop();
        }

        if ($lines->isEmpty()) {
            return null;
        }

        return ['type' => 'quote', 'text' => $lines->implode("\n"), 'source' => $source];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function imageBlocks(PageBlock $pageBlock): array
    {
        $images = $pageBlock->media
            ->where('collection_name', self::IMAGE_COLLECTION)
            ->sortBy('order_column')
            ->map(fn ($image): ?NewsImage => NewsImage::fromMedia($image))
            ->filter()
            ->values();

        if ($images->count() > 1) {
            return [['type' => 'gallery', 'images' => $images->all()]];
        }

        if ($images->count() === 1) {
            return [['type' => 'image', 'image' => $images->first(), 'caption' => $images->first()->caption ?: null]];
        }

        return [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function paragraphs(string $text): array
    {
        return collect(preg_split('/\R+/u', $text) ?: [])
            ->map(fn (string $line): string => trim($line))
            ->filter()
            ->map(fn (string $line): array => [
                'type' => 'paragraph',
                'content' => [['type' => 'text', 'text' => $line]],
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function plainText(array $node): string
    {
        if (is_string($node['text'] ?? null)) {
            return $node['text'];
        }

        return collect($node['content'] ?? [])
            ->filter(fn (mixed $child): bool => is_array($child))
            ->map(fn (array $child): string => $this->plainText($child))
            ->implode('');
    }
}
