<?php

namespace Modules\Festival\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Modules\Festival\Content\ContentBlocks;
use Modules\Festival\Http\Resources\NewsArticleResource;
use Modules\Festival\Http\Resources\NewsFeedResource;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Post;
use Modules\News\NewsTab\NewsTab;
use OpenApi\Attributes as OA;

class NewsController extends Controller
{
    #[OA\Get(
        path: '/v2/festival/news/feed',
        operationId: 'festival.v2.news.feed',
        summary: 'The news tab: sections of posts, in order.',
        tags: ['News'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data'], properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/NewsFeed'),
            ])),
        ],
    )]
    public function feed(NewsTab $newsTab): JsonResponse
    {
        $payload = Cache::remember(
            'festival.v2.news.feed.'.app()->getLocale(),
            (int) config('festival.news.cache_seconds'),
            fn (): array => (new NewsFeedResource($newsTab->sectionsOf(Organisation::festival())))->response()->getData(true),
        );

        return response()->json($payload);
    }

    #[OA\Get(
        path: '/v2/festival/news/{post}',
        operationId: 'festival.v2.news.show',
        summary: 'A published post of a festival feed, with its body.',
        tags: ['News'],
        parameters: [new OA\PathParameter(name: 'post', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data'], properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/NewsArticle'),
            ])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show(int $post): NewsArticleResource
    {
        return new NewsArticleResource(
            Post::query()
                ->whereHas('feeds', fn ($feeds) => $feeds->ownedBy(Organisation::festival()))
                ->with(['media', ...ContentBlocks::PAGE_RELATIONS])
                ->findOrFail($post)
        );
    }
}
