<?php

namespace Modules\Festival\Content;

use App\Blocks\VimeoVideo;
use App\Blocks\YoutubeVideo;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Modules\Festival\Http\Resources\ImageResource;
use Modules\Festival\Http\Resources\VideoResource;
use Modules\News\Content\PostContentNode;
use Modules\News\Models\Post;
use Modules\News\PostVideo;
use OpenApi\Attributes as OA;

/**
 * Turns the body of a page into the typed blocks the apps render: `text` (a ProseMirror
 * document), `image`, `gallery`, `video`, `quote` and `link`.
 *
 * The post editor places typed nodes (PostContentNode) at the top level of a text; each
 * becomes a block of its own and splits the text around it. Block quotes of older texts become
 * `quote` blocks the same way, so a text block never holds one.
 *
 * Link and video blocks always carry http(s) URLs. A link mark in a text may also write an
 * e-mail or call a phone number (`mailto:`, `tel:`); marks with other targets are removed and
 * their text stays.
 */
#[OA\Schema(
    schema: 'ContentBlock',
    description: 'One part of a body. A new block type comes with a new API version; clients pinned to an older version never receive it.',
    oneOf: [
        new OA\Schema(ref: '#/components/schemas/TextBlock'),
        new OA\Schema(ref: '#/components/schemas/ImageBlock'),
        new OA\Schema(ref: '#/components/schemas/GalleryBlock'),
        new OA\Schema(ref: '#/components/schemas/VideoBlock'),
        new OA\Schema(ref: '#/components/schemas/QuoteBlock'),
        new OA\Schema(ref: '#/components/schemas/LinkBlock'),
    ],
    discriminator: new OA\Discriminator(
        propertyName: 'type',
        mapping: [
            'text' => '#/components/schemas/TextBlock',
            'image' => '#/components/schemas/ImageBlock',
            'gallery' => '#/components/schemas/GalleryBlock',
            'video' => '#/components/schemas/VideoBlock',
            'quote' => '#/components/schemas/QuoteBlock',
            'link' => '#/components/schemas/LinkBlock',
        ],
    ),
)]
#[OA\Schema(
    schema: 'TextBlock',
    required: ['type', 'text'],
    properties: [
        new OA\Property(property: 'type', description: 'Always `text`.', type: 'string', enum: ['text']),
        new OA\Property(property: 'text', ref: '#/components/schemas/RichTextNode', description: 'A ProseMirror document (`type: doc`).'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'RichTextNode',
    description: 'A ProseMirror node. Known node types: doc, paragraph, heading, text, hardBreak, horizontalRule, bulletList, orderedList, listItem. Known marks: bold, italic, link. Render the text of unknown nodes and ignore unknown marks.',
    required: ['type'],
    properties: [
        new OA\Property(property: 'type', type: 'string'),
        new OA\Property(property: 'text', type: 'string'),
        new OA\Property(
            property: 'attrs',
            properties: [
                new OA\Property(property: 'level', type: 'integer', description: 'Heading level, 1 to 6.'),
                new OA\Property(property: 'start', type: 'integer', description: 'First number of an ordered list.'),
                new OA\Property(property: 'href', type: 'string', description: 'Target of a link mark.'),
            ],
            type: 'object',
            additionalProperties: true,
        ),
        new OA\Property(property: 'content', type: 'array', items: new OA\Items(ref: '#/components/schemas/RichTextNode')),
        new OA\Property(property: 'marks', type: 'array', items: new OA\Items(ref: '#/components/schemas/RichTextMark')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'RichTextMark',
    required: ['type'],
    properties: [
        new OA\Property(property: 'type', type: 'string'),
        new OA\Property(
            property: 'attrs',
            properties: [new OA\Property(property: 'href', description: 'The target of a link mark: an http(s), `mailto:` or `tel:` URL; links to other targets are removed and their text kept.', type: 'string')],
            type: 'object',
            additionalProperties: true,
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ImageBlock',
    required: ['type', 'image', 'caption'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['image']),
        new OA\Property(property: 'image', ref: '#/components/schemas/Image'),
        new OA\Property(property: 'caption', type: 'string', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'GalleryBlock',
    required: ['type', 'images'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['gallery']),
        new OA\Property(property: 'images', type: 'array', items: new OA\Items(ref: '#/components/schemas/Image')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'VideoBlock',
    required: ['type', 'video', 'caption'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['video']),
        new OA\Property(property: 'video', ref: '#/components/schemas/Video'),
        new OA\Property(property: 'caption', type: 'string', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'QuoteBlock',
    required: ['type', 'text', 'source'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['quote']),
        new OA\Property(property: 'text', type: 'string'),
        new OA\Property(property: 'source', type: 'string', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'LinkBlock',
    required: ['type', 'title', 'url'],
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['link']),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'url', type: 'string', format: 'uri'),
    ],
    type: 'object',
)]
final class ContentBlocks
{
    /**
     * @param  Collection<int, Media>  $contentImages  The pictures the image and gallery nodes may refer to, by media id.
     */
    private function __construct(private readonly Collection $contentImages) {}

    /**
     * The relations of a model with a page (events, posts) that building its blocks reads, to
     * eager-load with it. Child blocks load with their parents (PageBlock::$with); their media
     * is listed here for the one level the page editor nests, deeper levels load in build().
     */
    public const PAGE_RELATIONS = ['page.blocks.media', 'page.blocks.children.media'];

    private const WEB_URL_SCHEMES = ['http', 'https'];

    private const LINK_MARK_SCHEMES = [...self::WEB_URL_SCHEMES, 'mailto', 'tel'];

    /**
     * The blocks of a page. Pages have no pictures of their own for image nodes.
     *
     * @return list<array<string, mixed>>
     */
    public static function forPage(?Page $page): array
    {
        return (new self(new Collection))->build($page);
    }

    /**
     * The body of a post: its page, with the post's content pictures for image nodes, or its
     * summary when the page has no content.
     *
     * @return list<array<string, mixed>>
     */
    public static function forPost(Post $post): array
    {
        $builder = new self($post->getMedia(Post::CONTENT_IMAGES_COLLECTION)->keyBy('id'));
        $blocks = $builder->build($post->page);

        if ($blocks !== []) {
            return $blocks;
        }

        $summary = trim((string) $post->summary);

        return $summary === '' ? [] : [$builder->textBlock($builder->paragraphs($summary))];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function build(?Page $page): array
    {
        $roots = collect($page?->blocks ?? [])
            ->filter(fn (PageBlock $block): bool => $block->parent_id === null)
            ->values();

        $this->loadMediaOfNestedBlocks($roots);

        return $roots
            ->flatMap(fn (PageBlock $block): array => $this->blocksForPageBlock($block))
            ->values()
            ->all();
    }

    /**
     * Page::blocks() also holds child blocks that carry the page id; they are served once, under
     * their parent. Media of blocks nested deeper than PAGE_RELATIONS reach is loaded per level.
     *
     * @param  Collection<int, PageBlock>  $blocks
     */
    private function loadMediaOfNestedBlocks(Collection $blocks): void
    {
        $level = $blocks->flatMap(fn (PageBlock $block): Collection => $block->children);

        while ($level->isNotEmpty()) {
            EloquentCollection::make($level->all())->loadMissing('media');
            $level = $level->flatMap(fn (PageBlock $block): Collection => $block->children);
        }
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

        if ($pageBlock->type === PageBlock::IMAGE_COLLECTION_TYPE) {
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
                $blocks[] = ['type' => ContentBlockType::Link->value, ...$link];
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
                PostContentNode::Quote->value => $this->quoteNodeBlock($this->attributes($node)),
                PostContentNode::Image->value => $this->imageNodeBlock($this->attributes($node)),
                PostContentNode::Gallery->value => $this->galleryNodeBlock($this->attributes($node)),
                PostContentNode::Link->value => $this->linkNodeBlock($this->attributes($node)),
                PostContentNode::Video->value => $this->videoNodeBlock($this->attributes($node)),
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

        return ['type' => ContentBlockType::Text->value, 'text' => $this->withOpenableLinksOnly($document)];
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

        return ['type' => ContentBlockType::Quote->value, 'text' => $lines->implode("\n"), 'source' => $source];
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

        return ['type' => ContentBlockType::Quote->value, 'text' => $text, 'source' => $this->trimmedString($attributes['source'] ?? null)];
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

        return ['type' => ContentBlockType::Image->value, 'image' => $image, 'caption' => $this->trimmedString($attributes['caption'] ?? null)];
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
            ->map(fn (mixed $image): ?ImageResource => is_array($image) ? $this->contentImage($image['mediaId'] ?? null) : null)
            ->filter()
            ->values();

        if ($images->count() > 1) {
            return ['type' => ContentBlockType::Gallery->value, 'images' => $images->all()];
        }

        if ($images->count() === 1) {
            return ['type' => ContentBlockType::Image->value, 'image' => $images->first(), 'caption' => null];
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

        if (! $this->isWebUrl($url)) {
            return null;
        }

        $title = $this->trimmedString($attributes['title'] ?? null)
            ?? preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST));

        return ['type' => ContentBlockType::Link->value, 'title' => $title, 'url' => $url];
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

        if (! $this->isWebUrl($url)) {
            return null;
        }

        return [
            'type' => ContentBlockType::Video->value,
            'video' => new VideoResource(PostVideo::fromValues($url, Arr::only($attributes, ['width', 'height', 'duration']))),
            'caption' => $this->trimmedString($attributes['caption'] ?? null),
        ];
    }

    /**
     * @phpstan-assert-if-true string $url
     */
    private function isWebUrl(?string $url): bool
    {
        return $this->hasScheme($url, self::WEB_URL_SCHEMES) && is_string(parse_url($url, PHP_URL_HOST));
    }

    /**
     * @param  list<string>  $schemes
     *
     * @phpstan-assert-if-true string $url
     */
    private function hasScheme(?string $url, array $schemes): bool
    {
        if ($url === null) {
            return false;
        }

        return preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $match) === 1
            && in_array(strtolower($match[1]), $schemes, true);
    }

    /**
     * The node without link marks whose target the apps should not open, such as `javascript:`.
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function withOpenableLinksOnly(array $node): array
    {
        if (is_array($node['marks'] ?? null)) {
            $marks = [];
            foreach ($node['marks'] as $mark) {
                if (is_array($mark) && ($mark['type'] ?? null) === 'link') {
                    $href = is_string($mark['attrs']['href'] ?? null) ? trim($mark['attrs']['href']) : null;
                    if (! $this->hasScheme($href, self::LINK_MARK_SCHEMES)) {
                        continue;
                    }
                    $mark['attrs']['href'] = $href;
                }
                $marks[] = $mark;
            }
            $node['marks'] = $marks;
        }

        if (is_array($node['content'] ?? null)) {
            $node['content'] = array_map(
                fn (mixed $child): mixed => is_array($child) ? $this->withOpenableLinksOnly($child) : $child,
                $node['content'],
            );
        }

        return $node;
    }

    private function contentImage(mixed $mediaId): ?ImageResource
    {
        if (! is_numeric($mediaId)) {
            return null;
        }

        return ImageResource::fromMedia($this->contentImages->get((int) $mediaId));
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
            ->where('collection_name', PageBlock::IMAGE_COLLECTION_MEDIA)
            ->sortBy('order_column')
            ->map(fn ($image): ?ImageResource => ImageResource::fromMedia($image))
            ->filter()
            ->values();

        if ($images->count() > 1) {
            return [['type' => ContentBlockType::Gallery->value, 'images' => $images->all()]];
        }

        if ($images->count() === 1) {
            return [['type' => ContentBlockType::Image->value, 'image' => $images->first(), 'caption' => $images->first()->caption ?: null]];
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
