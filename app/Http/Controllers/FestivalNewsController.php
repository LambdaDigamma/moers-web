<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\News\Http\Resources\NewsArticle;
use Modules\News\Http\Resources\NewsFeed;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;
use OpenApi\Attributes as OA;

/**
 * The news tab of the moers festival apps: a feed of sections, and posts as typed blocks.
 */
class FestivalNewsController extends Controller
{
    private const LAYOUTS = ['hero', 'videos', 'list', 'grid'];

    #[OA\Get(
        path: '/v1/festival/news/feed',
        operationId: 'festival.v1.news.feed',
        summary: 'The news tab: configured sections of posts, in order.',
        tags: ['Festival'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'OK',
                content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', ref: '#/components/schemas/NewsFeed')]),
            ),
        ],
    )]
    public function feed(): JsonResponse
    {
        $payload = Cache::remember(
            'festival.news.feed.'.app()->getLocale(),
            (int) config('festival.news.cache_seconds', 60),
            fn (): array => (new NewsFeed($this->sections()))->response()->getData(true)
        );

        return response()->json($payload);
    }

    #[OA\Get(
        path: '/v1/festival/news/{post}',
        operationId: 'festival.v1.news.show',
        summary: 'A published post with its body as typed blocks.',
        tags: ['Festival'],
        parameters: [
            new OA\PathParameter(name: 'post', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'OK',
                content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', ref: '#/components/schemas/NewsArticle')]),
            ),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show(int $post): NewsArticle
    {
        $post = Post::query()
            ->with(['media', 'page.blocks.media'])
            ->findOrFail($post);

        abort_unless($post->isPublished(), 404);

        return new NewsArticle($post);
    }

    /**
     * The configured sections that have something to show, in order.
     *
     * @return Collection<int, array{id: string, layout: string, title: string|null, link: array{title: string, url: string}|null, posts: Collection<int, Post>}>
     */
    private function sections(): Collection
    {
        $sections = collect(config('festival.news.sections', []))
            ->filter(fn (mixed $section): bool => is_array($section)
                && is_string($section['id'] ?? null)
                && is_string($section['feed'] ?? null)
                && in_array($section['layout'] ?? null, self::LAYOUTS, true));

        $feeds = Feed::query()
            ->whereIn('identifier', $sections->pluck('feed')->unique()->all())
            ->get()
            ->keyBy('identifier');

        $shownPostIds = [];

        return $sections
            ->map(function (array $section) use ($feeds, &$shownPostIds): ?array {
                $feed = $feeds->get($section['feed']);

                if (! $feed instanceof Feed) {
                    return null;
                }

                $link = $section['link'] ?? null;
                $posts = $this->posts($feed, $section, $shownPostIds);
                $shownPostIds = [...$shownPostIds, ...$posts->pluck('id')->all()];

                return [
                    'id' => $section['id'],
                    'layout' => $section['layout'],
                    'title' => array_key_exists('title', $section) ? $this->localizedTitle($section['title']) : $feed->name,
                    'link' => is_array($link) && isset($link['title'], $link['url'])
                        ? ['title' => (string) $link['title'], 'url' => (string) $link['url']]
                        : null,
                    'posts' => $posts,
                ];
            })
            ->filter(fn (?array $section): bool => $section !== null && $section['posts']->isNotEmpty())
            ->values();
    }

    /**
     * A configured title: a string, or one per locale with the first as the fallback.
     */
    private function localizedTitle(mixed $title): ?string
    {
        if (is_array($title)) {
            $title = $title[app()->getLocale()] ?? reset($title);
        }

        return is_string($title) && $title !== '' ? $title : null;
    }

    /**
     * The posts of a section: newest first, or in the manual order of the feed when the
     * section asks for it. Posts the layout cannot show (a clip without a video, a card
     * or tile without a picture) are left out, and so are posts an earlier section shows.
     *
     * @param  array<string, mixed>  $section
     * @param  array<int, int>  $shownPostIds
     * @return Collection<int, Post>
     */
    private function posts(Feed $feed, array $section, array $shownPostIds): Collection
    {
        $limit = max(1, (int) ($section['limit'] ?? 10));

        return $feed->posts()
            ->reorder()
            ->when(
                ($section['order'] ?? 'newest') === 'manual',
                fn ($query) => $query->orderByRaw('publications.'.$query->getGrammar()->wrap('order').' asc nulls last')
            )
            ->whereNotIn('posts.id', $shownPostIds)
            ->newestFirst()
            ->orderByDesc('posts.id')
            ->with(['media'])
            ->limit($limit * 3)
            ->get()
            ->filter(fn (Post $post): bool => match ($section['layout']) {
                'videos' => $post->getFirstMedia('video') !== null || is_array($post->extras?->get('video')),
                'hero', 'grid' => $post->getFirstMedia('header') !== null,
                default => true,
            })
            ->take($limit)
            ->values();
    }
}
