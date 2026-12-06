<?php

namespace Modules\News\NewsTab;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\News\Models\Post;

/**
 * Fills the feed sections of the news tab's page with posts.
 */
final class NewsTab
{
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
