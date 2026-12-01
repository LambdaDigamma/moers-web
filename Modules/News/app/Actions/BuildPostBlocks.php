<?php

namespace Modules\News\Actions;

use App\Blocks\VimeoVideo;
use App\Blocks\YoutubeVideo;
use App\Models\Media;
use App\Models\PageBlock;
use Illuminate\Support\Collection;
use Modules\News\Http\Resources\NewsImage;
use Modules\News\Models\Post;

/**
 * Turns the body of a post into the typed blocks the apps render: `text` (a ProseMirror
 * document), `image`, `gallery`, `video`, `quote` and `link`.
 *
 * The body is the page linked to the post. The editor places typed nodes at the top level of
 * a text (`imageBlock`, `galleryBlock`, `videoBlock`, `quoteBlock`, `linkBlock`); each becomes a block of its
 * own and splits the text around it. Block quotes of older texts become `quote` blocks the
 * same way, so a text block never holds one. A post without a page body yields its summary.
 */
class BuildPostBlocks
{
    public const IMAGE_NODE = 'imageBlock';

    public const GALLERY_NODE = 'galleryBlock';

    public const QUOTE_NODE = 'quoteBlock';

    public const LINK_NODE = 'linkBlock';

    public const VIDEO_NODE = 'videoBlock';

    /**
     * The pictures of the post the image and gallery nodes refer to, by media id.
     *
     * @var Collection<int, Media>
     */
    private Collection $contentImages;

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
        $post->loadMissing(['page.blocks.media', 'media']);

        $this->contentImages = $post->getMedia(Post::CONTENT_IMAGES_COLLECTION)->keyBy('id');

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
     * Splits a document at its typed nodes and block quotes.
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

            $typedBlock = match ($node['type'] ?? null) {
                'blockquote' => $this->quoteBlock($node),
                self::QUOTE_NODE => $this->quoteNodeBlock($this->attributes($node)),
                self::IMAGE_NODE => $this->imageNodeBlock($this->attributes($node)),
                self::GALLERY_NODE => $this->galleryNodeBlock($this->attributes($node)),
                self::LINK_NODE => $this->linkNodeBlock($this->attributes($node)),
                self::VIDEO_NODE => $this->videoNodeBlock($this->attributes($node)),
                default => false,
            };

            if ($typedBlock === false) {
                $nodes[] = $node;

                continue;
            }

            $blocks[] = $this->textBlock($nodes);
            $blocks[] = $typedBlock;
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
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function attributes(array $node): array
    {
        return is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>|null
     */
    private function quoteNodeBlock(array $attributes): ?array
    {
        $text = $this->trimmedString($attributes['text'] ?? null);

        if ($text === null) {
            return null;
        }

        return ['type' => 'quote', 'text' => $text, 'source' => $this->trimmedString($attributes['source'] ?? null)];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>|null
     */
    private function imageNodeBlock(array $attributes): ?array
    {
        $image = $this->contentImage($attributes['mediaId'] ?? null);

        if ($image === null) {
            return null;
        }

        return ['type' => 'image', 'image' => $image, 'caption' => $this->trimmedString($attributes['caption'] ?? null)];
    }

    /**
     * A gallery with a single remaining picture is served as an image.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>|null
     */
    private function galleryNodeBlock(array $attributes): ?array
    {
        $images = collect(is_array($attributes['images'] ?? null) ? $attributes['images'] : [])
            ->map(fn (mixed $image): ?NewsImage => is_array($image) ? $this->contentImage($image['mediaId'] ?? null) : null)
            ->filter()
            ->values();

        if ($images->count() > 1) {
            return ['type' => 'gallery', 'images' => $images->all()];
        }

        if ($images->count() === 1) {
            return ['type' => 'image', 'image' => $images->first(), 'caption' => null];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>|null
     */
    private function linkNodeBlock(array $attributes): ?array
    {
        $url = $this->trimmedString($attributes['url'] ?? null);

        if ($url === null || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return null;
        }

        $title = $this->trimmedString($attributes['title'] ?? null)
            ?? preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST));

        return ['type' => 'link', 'title' => $title, 'url' => $url];
    }

    /**
     * A video hosted elsewhere: a file or an HLS playlist the player of the app can open.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>|null
     */
    private function videoNodeBlock(array $attributes): ?array
    {
        $url = $this->trimmedString($attributes['url'] ?? null);

        if ($url === null || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return null;
        }

        return [
            'type' => 'video',
            'video' => [
                'url' => $url,
                'poster_url' => null,
                'width' => is_numeric($attributes['width'] ?? null) ? (int) $attributes['width'] : null,
                'height' => is_numeric($attributes['height'] ?? null) ? (int) $attributes['height'] : null,
                'duration' => is_numeric($attributes['duration'] ?? null) ? (float) $attributes['duration'] : null,
            ],
            'caption' => $this->trimmedString($attributes['caption'] ?? null),
        ];
    }

    private function contentImage(mixed $mediaId): ?NewsImage
    {
        if (! is_numeric($mediaId)) {
            return null;
        }

        return NewsImage::fromMedia($this->contentImages->get((int) $mediaId));
    }

    private function trimmedString(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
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
