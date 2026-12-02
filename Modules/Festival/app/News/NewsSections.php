<?php

namespace Modules\Festival\News;

use App\Festival\FestivalFeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

/**
 * The sections of the news tab, from `festival.news.sections`: one per festival feed, in
 * order, each without the posts an earlier section shows and left out when empty.
 */
final class NewsSections
{
    /**
     * @return Collection<int, NewsSection>
     */
    public function all(): Collection
    {
        /** @var list<array<string, mixed>> $configured */
        $configured = config('festival.news.sections', []);

        $feeds = Feed::query()
            ->whereIn('identifier', array_map(fn (array $section): string => $section['feed']->value, $configured))
            ->get()
            ->keyBy('identifier');

        $shownPostIds = [];
        $sections = collect();

        foreach ($configured as $section) {
            /** @var FestivalFeed $festivalFeed */
            $festivalFeed = $section['feed'];
            $feed = $feeds->get($festivalFeed->value);

            if (! $feed instanceof Feed) {
                continue;
            }

            $posts = $this->posts($feed, $section, $shownPostIds);

            if ($posts->isEmpty()) {
                continue;
            }

            $shownPostIds = [...$shownPostIds, ...$posts->pluck('id')->all()];
            $sections->push(new NewsSection(
                id: $section['id'],
                layout: $section['layout'],
                title: array_key_exists('title', $section) ? $this->localized($section['title']) : $feed->name,
                link: isset($section['link']) ? ['title' => (string) $section['link']['title'], 'url' => (string) $section['link']['url']] : null,
                posts: $posts,
            ));
        }

        return $sections;
    }

    /**
     * Up to `limit` posts of the feed that the layout can show, newest first (or in the manual
     * order first). Posts are read in chunks of `limit` until enough pass the layout, so a
     * section is only short when its feed has no more posts it can show.
     *
     * @param  array<string, mixed>  $section
     * @param  list<int>  $shownPostIds
     * @return Collection<int, Post>
     */
    private function posts(Feed $feed, array $section, array $shownPostIds): Collection
    {
        /** @var NewsSectionLayout $layout */
        $layout = $section['layout'];
        $limit = (int) $section['limit'];
        $relation = $feed->posts();
        $post = $relation->getRelated();
        $manualOrder = $relation->qualifyPivotColumn('order');

        return $relation->getQuery()
            ->select($post->qualifyColumn('*'))
            ->reorder()
            ->when(
                $section['manual_order'] ?? false,
                fn (Builder $query) => $query
                    ->orderByRaw($query->getQuery()->getGrammar()->wrap($manualOrder).' is null')
                    ->orderBy($manualOrder)
            )
            ->whereNotIn($post->qualifyColumn('id'), $shownPostIds)
            ->newestFirst()
            ->orderByDesc($post->qualifyColumn('id'))
            ->with(['media'])
            ->lazy($limit)
            ->filter(fn (Post $post): bool => $layout->shows($post))
            ->take($limit)
            ->values()
            ->collect();
    }

    /**
     * A title as a string or one per locale, the first being the fallback.
     *
     * @param  string|array<string, string>|null  $title
     */
    private function localized(string|array|null $title): ?string
    {
        if (is_array($title)) {
            $title = $title[app()->getLocale()] ?? reset($title);
        }

        return is_string($title) && $title !== '' ? $title : null;
    }
}
