<?php

namespace Modules\News\Pages;

use Illuminate\Support\Collection;
use Modules\Content\Collections\Collections;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Models\Entry;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;
use Modules\News\NewsTab\FeedSelection;
use Modules\News\NewsTab\NewsSectionLayout;
use Modules\News\NewsTab\NewsTab;
use Modules\News\Pages\Blocks\BannerBlock;
use Modules\News\Pages\Blocks\PageBlock;
use Modules\News\Pages\Blocks\SectionBlock;
use Modules\News\Pages\Blocks\TextBlock;

/**
 * Turns the rows of a delivered page into the blocks the apps draw, in one pass:
 *
 * - picked posts (`posts` rows, banner links to posts) show where they are placed, if they are
 *   published, in a feed of the page's organisation and drawable in the row's layout;
 * - a feed section is filled like a news tab section, leaving out every picked post the page
 *   shows and every post an earlier section shows; a picked post its row cannot draw may still
 *   appear in a feed section;
 * - disabled rows, rows that end up empty and rows of unknown sets are left out.
 *
 * Titles in the page's own words come from the page's site; a feed section without a title
 * shows the name of its first feed in the app's language, as the news tab did.
 */
final readonly class PageResolver
{
    private const string POST_LINK = '/^post::([1-9][0-9]{0,17})$/D';

    private const string ENTRY_LINK = '/^entry::([A-Za-z0-9_-]{1,100})$/D';

    public function __construct(
        private EntryRepository $entries,
        private FieldPipeline $pipeline,
        private NewsTab $newsTab,
    ) {}

    /**
     * @return list<PageBlock>
     */
    public function blocks(Entry $page): array
    {
        $organisation = $page->organisation;
        $rows = $this->rows($page);
        $picked = $this->posts($organisation, array_values(array_unique(array_merge([], ...array_map($this->pickedIds(...), $rows)))));
        $linkedPages = $this->linkedPages($page, $rows);
        $blocks = [];

        foreach ($rows as $index => $row) {
            $blocks[$index] = match ($row['type']) {
                'posts' => $this->pickedPosts($row, $picked),
                'text' => $this->text($row),
                'banner' => $this->banner($row, $picked, $linkedPages),
                default => null,
            };
        }

        $shownPostIds = $this->shownPostIds($blocks);
        $feeds = $this->feeds($organisation, $rows);

        foreach ($rows as $index => $row) {
            if ($row['type'] !== 'feed_section') {
                continue;
            }

            $section = $this->feedSection($row, $feeds, $shownPostIds);
            $blocks[$index] = $section;
            $shownPostIds = [...$shownPostIds, ...$this->shownPostIds([$section])];
        }

        return array_values(array_filter($blocks));
    }

    /**
     * The page's blocks of posts, for screens that only draw sections such as the old news feed.
     *
     * @return Collection<int, SectionBlock>
     */
    public function sections(Entry $page): Collection
    {
        return collect($this->blocks($page))->filter(fn (PageBlock $block): bool => $block instanceof SectionBlock)->values();
    }

    /**
     * The enabled rows of the page's `blocks`, as delivered.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(Entry $page): array
    {
        $blueprint = $this->entries->blueprint($page);

        if (! $blueprint->has('blocks')) {
            return [];
        }

        $context = $this->entries->context($page->organisation, $page->site);
        $delivered = $this->pipeline->deliver($this->entries->values($page), $blueprint->fields, $context);

        return array_values(array_filter($delivered['blocks'] ?? [], 'is_array'));
    }

    /**
     * The posts a row picks: the posts of a `posts` row, or the post a banner links to.
     *
     * @param  array<string, mixed>  $row
     * @return list<int>
     */
    private function pickedIds(array $row): array
    {
        return match ($row['type']) {
            'posts' => PostCatalog::numericIds(array_values(array_filter((array) ($row['posts'] ?? []), 'is_string'))),
            'banner' => is_string($row['link'] ?? null) && preg_match(self::POST_LINK, $row['link'], $matches) === 1 ? [(int) $matches[1]] : [],
            default => [],
        };
    }

    /**
     * The posts the blocks show, in a list or as a banner's target.
     *
     * @param  array<int, PageBlock|null>  $blocks
     * @return list<int>
     */
    private function shownPostIds(array $blocks): array
    {
        $ids = [];

        foreach ($blocks as $block) {
            if ($block instanceof SectionBlock) {
                $ids = [...$ids, ...$block->items->pluck('id')->all()];
            }

            if ($block instanceof BannerBlock && $block->post !== null) {
                $ids[] = $block->post->id;
            }
        }

        return $ids;
    }

    /**
     * The picked posts that may be shown: published and in a feed of the organisation.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Post>
     */
    private function posts(Organisation $organisation, array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return Post::query()->inFeedsOf($organisation)->whereKey($ids)->with('media')->get()->keyBy('id');
    }

    /**
     * The organisation's feeds that the page's feed sections name.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return Collection<int, Feed>
     */
    private function feeds(Organisation $organisation, array $rows): Collection
    {
        $ids = [];

        foreach ($rows as $row) {
            if ($row['type'] === 'feed_section') {
                $ids = [...$ids, ...$this->feedIds($row)];
            }
        }

        if ($ids === []) {
            return collect();
        }

        return Feed::query()->ownedBy($organisation)->whereKey(array_values(array_unique($ids)))->get()->keyBy('id');
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<int>
     */
    private function feedIds(array $row): array
    {
        return PostCatalog::numericIds(array_values(array_filter((array) ($row['feeds'] ?? []), 'is_string')));
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int, Feed>  $feeds
     * @param  list<int>  $excludedPostIds
     */
    private function feedSection(array $row, Collection $feeds, array $excludedPostIds): ?SectionBlock
    {
        $sectionFeeds = collect($this->feedIds($row))->map(fn (int $id): ?Feed => $feeds->get($id))->filter()->values();
        $layout = NewsSectionLayout::tryFrom((string) ($row['layout'] ?? ''));

        if ($sectionFeeds->isEmpty() || $layout === null) {
            return null;
        }

        $posts = $this->newsTab->posts(new FeedSelection(
            feedIds: $sectionFeeds->map(fn (Feed $feed): int => $feed->id)->all(),
            layout: $layout,
            limit: (int) ($row['limit'] ?? 0),
            manualOrder: ($row['manual_order'] ?? false) === true,
        ), $excludedPostIds);

        if ($posts->isEmpty()) {
            return null;
        }

        $link = isset($row['link_title'], $row['link_url']) ? ['title' => (string) $row['link_title'], 'url' => (string) $row['link_url']] : null;

        return new SectionBlock(
            id: $row['id'],
            layout: $layout,
            title: $this->title($row, $sectionFeeds->first()),
            items: $posts,
            link: $link,
        );
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int, Post>  $picked
     */
    private function pickedPosts(array $row, Collection $picked): ?SectionBlock
    {
        $layout = NewsSectionLayout::tryFrom((string) ($row['layout'] ?? ''));

        if ($layout === null) {
            return null;
        }

        $items = collect($this->pickedIds($row))
            ->map(fn (int $id): ?Post => $picked->get($id))
            ->filter(fn (?Post $post): bool => $post !== null && $layout->shows($post))
            ->values();

        if ($items->isEmpty()) {
            return null;
        }

        return new SectionBlock(id: $row['id'], layout: $layout, title: $this->title($row), items: $items);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function text(array $row): ?TextBlock
    {
        $text = $row['body'] ?? null;

        if (! is_array($text) || $text === []) {
            return null;
        }

        return new TextBlock(id: $row['id'], heading: $this->string($row['heading'] ?? null), text: $text);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int, Post>  $picked
     * @param  array<string, array{id: string, title: string}>  $linkedPages
     */
    private function banner(array $row, Collection $picked, array $linkedPages): ?BannerBlock
    {
        $image = $row['image'] ?? null;
        $title = $this->string($row['title'] ?? null);

        if (! is_array($image) || $title === null) {
            return null;
        }

        $link = is_string($row['link'] ?? null) ? $row['link'] : null;
        $postId = $this->pickedIds($row)[0] ?? null;
        $post = null;
        $linkedPage = null;
        $url = null;

        if ($postId !== null) {
            $post = $picked->get($postId);
        } elseif ($link !== null && preg_match(self::ENTRY_LINK, $link, $matches) === 1) {
            $linkedPage = $linkedPages[$matches[1]] ?? null;
        } elseif ($link !== null) {
            $url = $link;
        }

        return new BannerBlock(
            id: $row['id'],
            image: $image,
            title: $title,
            subtitle: $this->string($row['subtitle'] ?? null),
            url: $url,
            post: $post,
            page: $linkedPage,
        );
    }

    /**
     * The pages that banners link to, in the site of the page that links to them, if they are
     * published there.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array{id: string, title: string}> by page id
     */
    private function linkedPages(Entry $page, array $rows): array
    {
        $ids = [];

        foreach ($rows as $row) {
            if ($row['type'] === 'banner' && is_string($row['link'] ?? null) && preg_match(self::ENTRY_LINK, $row['link'], $matches) === 1) {
                $ids[] = $matches[1];
            }
        }

        return array_map(
            fn (array $found): array => [
                'id' => $found['origin']->getKey(),
                'title' => (string) ($found['entry']->data['title'] ?? $found['origin']->data['title'] ?? $found['origin']->slug ?? $found['origin']->getKey()),
            ],
            $this->entries->manyForSite($page->organisation, Collections::PAGES, $ids, $page->site, publishedOnly: true),
        );
    }

    /**
     * The row's title unless it hides it; without one, the name of the first feed, if given.
     *
     * @param  array<string, mixed>  $row
     */
    private function title(array $row, ?Feed $firstFeed = null): ?string
    {
        if (($row['show_title'] ?? true) === false) {
            return null;
        }

        $title = $this->string($row['title'] ?? null);

        if ($title !== null) {
            return $title;
        }

        $name = $firstFeed?->name;

        return is_string($name) && $name !== '' ? $name : null;
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
