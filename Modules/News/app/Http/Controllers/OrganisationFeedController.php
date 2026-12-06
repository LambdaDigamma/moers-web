<?php

namespace Modules\News\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Management\Models\Organisation;
use Modules\News\Http\Requests\SaveFeedRequest;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

/**
 * The organisation's feeds tab, for members: lists of posts in an order, which the news tab and the
 * public APIs show. Only the organisation's own feeds are found.
 */
class OrganisationFeedController extends Controller
{
    public function index(Organisation $organisation): Response
    {
        $feeds = Feed::query()
            ->ownedBy($organisation)
            ->withCount([
                'posts' => fn ($query) => $query
                    ->withNotPublished()
                    ->withArchived(),
            ])
            ->withTrashed()
            ->orderBy('id')
            ->paginate(15)
            ->through(fn (Feed $feed) => $this->feedListItem($feed))
            ->withQueryString();

        return inertia('organisations/feeds/index', [
            'feeds' => $feeds,
            'canArrange' => request()->user()->can('arrangeNews', $organisation),
        ]);
    }

    public function create(Organisation $organisation): Response
    {
        return inertia('organisations/feeds/edit', [
            'feed' => null,
            'availablePosts' => $this->availablePosts($organisation, null),
        ]);
    }

    public function store(SaveFeedRequest $request, Organisation $organisation): RedirectResponse
    {
        $feed = DB::transaction(function () use ($request, $organisation): Feed {
            $feed = new Feed;
            $feed->setTranslation('name', app()->getLocale(), (string) $request->validated('name'));
            $feed->identifier = $request->validated('identifier');
            $feed->organisation()->associate($organisation);
            $feed->save();

            $this->syncPosts($feed, $request->validated('posts', []));

            return $feed;
        });

        Inertia::flash('success', 'Der Feed wurde erstellt.');

        return redirect()->route('organisations.feeds.edit', [$organisation, $feed->id]);
    }

    public function edit(Organisation $organisation, int $feed): Response
    {
        $ownFeed = $this->feedOf($organisation, $feed);
        $ownFeed->load([
            'posts' => fn ($query) => $query
                ->withNotPublished()
                ->withArchived(),
        ]);

        return inertia('organisations/feeds/edit', [
            'feed' => $this->editableFeed($ownFeed),
            'availablePosts' => $this->availablePosts($organisation, $ownFeed),
        ]);
    }

    public function update(SaveFeedRequest $request, Organisation $organisation, int $feed): RedirectResponse
    {
        $ownFeed = $request->feed();

        DB::transaction(function () use ($request, $ownFeed): void {
            $ownFeed->setTranslation('name', app()->getLocale(), (string) $request->validated('name'));
            $ownFeed->save();

            $this->syncPosts($ownFeed, $request->validated('posts', []));
        });

        Inertia::flash('success', 'Der Feed wurde gespeichert.');

        return back();
    }

    public function destroy(Organisation $organisation, int $feed): RedirectResponse
    {
        $this->feedOf($organisation, $feed)->delete();

        Inertia::flash('success', 'Der Feed wurde gelöscht.');

        return redirect()->route('organisations.feeds.index', $organisation);
    }

    public function restore(Organisation $organisation, int $feed): RedirectResponse
    {
        $this->feedOf($organisation, $feed)->restore();

        Inertia::flash('success', 'Der Feed wurde wiederhergestellt.');

        return back();
    }

    /**
     * A feed of the organisation in the URL, also when deleted; another organisation's feed is
     * not found.
     */
    private function feedOf(Organisation $organisation, int $id): Feed
    {
        return Feed::query()->withTrashed()->ownedBy($organisation)->findOrFail($id);
    }

    /**
     * @param  array<int, array{id: int|string, order: int|string}>  $posts
     */
    private function syncPosts(Feed $feed, array $posts): void
    {
        $feed->posts()->sync(
            collect($posts)
                ->map(fn (array $post) => [
                    'id' => (int) $post['id'],
                    'order' => (int) $post['order'],
                ])
                ->unique('id')
                ->mapWithKeys(fn (array $post) => [$post['id'] => ['order' => $post['order']]])
                ->all()
        );
    }

    /**
     * The posts the feed can take: the organisation's own and those it already has.
     *
     * @return array<int, array{id: int, title: string, published_at: string|null, archived_at: string|null}>
     */
    private function availablePosts(Organisation $organisation, ?Feed $feed): array
    {
        return Post::query()
            ->withNotPublished()
            ->withArchived()
            ->where(fn ($posts) => $posts
                ->where('organisation_id', $organisation->id)
                ->when($feed, fn ($posts) => $posts->orWhereHas('feeds', fn ($feeds) => $feeds->whereKey($feed->id))))
            ->orderBy('id')
            ->get()
            ->sortBy(fn (Post $post) => mb_strtolower($post->title ?? ''))
            ->values()
            ->map(fn (Post $post) => [
                'id' => $post->id,
                'title' => $post->title ?: 'Ohne Titel',
                'published_at' => $post->published_at?->toIso8601String(),
                'archived_at' => $post->archived_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function editableFeed(Feed $feed): array
    {
        return [
            'id' => $feed->id,
            'name' => $feed->name,
            'identifier' => $feed->identifier,
            'deleted_at' => $feed->deleted_at?->toIso8601String(),
            'posts' => $feed->posts
                ->sortBy(fn (Post $post) => $post->publication?->order ?? PHP_INT_MAX)
                ->values()
                ->map(fn (Post $post, int $index) => [
                    'id' => $post->id,
                    'title' => $post->title ?: 'Ohne Titel',
                    'order' => $post->publication?->order ?? $index,
                    'published_at' => $post->published_at?->toIso8601String(),
                    'archived_at' => $post->archived_at?->toIso8601String(),
                ])
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function feedListItem(Feed $feed): array
    {
        return [
            'id' => $feed->id,
            'name' => $feed->name,
            'identifier' => $feed->identifier,
            'posts_count' => $feed->posts_count,
            'deleted_at' => $feed->deleted_at?->toIso8601String(),
        ];
    }
}
