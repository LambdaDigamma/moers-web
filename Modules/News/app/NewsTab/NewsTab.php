<?php

namespace Modules\News\NewsTab;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Management\Models\Organisation;
use Modules\News\Models\NewsSection;
use Modules\News\Models\Post;

/**
 * An organisation's news tab: its active sections in order, each filled with the posts of its
 * feeds that no earlier section shows, and left out when empty.
 */
final class NewsTab
{
    /**
     * @return Collection<int, NewsTabSection>
     */
    public function sectionsOf(Organisation $organisation): Collection
    {
        $shownPostIds = [];
        $sections = collect();

        $configured = NewsSection::query()
            ->ownedBy($organisation)
            ->active()
            ->inTabOrder()
            ->with('feeds')
            ->get();

        foreach ($configured as $section) {
            if ($section->feeds->isEmpty()) {
                continue;
            }

            $posts = $this->posts(new FeedSelection(
                feedIds: $section->feeds->modelKeys(),
                layout: $section->layout,
                limit: $section->item_limit,
                manualOrder: $section->manual_order,
            ), $shownPostIds);

            if ($posts->isEmpty()) {
                continue;
            }

            $shownPostIds = [...$shownPostIds, ...$posts->pluck('id')->all()];
            $sections->push(new NewsTabSection(
                id: $section->key,
                layout: $section->layout,
                title: $section->displayTitle(),
                link: $section->link(),
                posts: $posts,
            ));
        }

        return $sections;
    }

    /**
     * Up to `limit` posts of the selection's feeds that its layout can show, newest first (or in
     * the feed's manual order first), leaving out the given posts. Posts are read in chunks of the
     * limit until enough pass the layout, so a section is only short when its feeds have no more
     * posts it can show.
     *
     * @param  list<int>  $excludedPostIds
     * @return Collection<int, Post>
     */
    public function posts(FeedSelection $selection, array $excludedPostIds = []): Collection
    {
        if ($selection->feedIds === []) {
            return collect();
        }

        $limit = $selection->limit;
        $post = new Post;
        $feedIds = $selection->feedIds;

        return Post::query()
            ->select($post->qualifyColumn('*'))
            ->whereHas('feeds', fn (Builder $feeds) => $feeds->whereKey($feedIds))
            ->when(
                $selection->usesManualOrder(),
                fn (Builder $query) => $query
                    ->leftJoin('publications as manual_order', fn ($join) => $join
                        ->on('manual_order.post_id', '=', $post->qualifyColumn('id'))
                        ->where('manual_order.feed_id', '=', $feedIds[0]))
                    ->orderByRaw($query->getQuery()->getGrammar()->wrap('manual_order.order').' is null')
                    ->orderBy('manual_order.order')
            )
            ->whereNotIn($post->qualifyColumn('id'), $excludedPostIds)
            ->newestFirst()
            ->orderByDesc($post->qualifyColumn('id'))
            ->with(['media'])
            ->lazy($limit)
            ->filter(fn (Post $post): bool => $selection->layout->shows($post))
            ->take($limit)
            ->values()
            ->collect();
    }
}
