<?php

namespace Modules\Festival\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\Festival\Content\ContentBlocks;
use Modules\Festival\Http\Resources\NewsArticleResource;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Post;
use OpenApi\Attributes as OA;

class NewsController extends Controller
{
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
                ->inFeedsOf(Organisation::festival())
                ->with(['media', ...ContentBlocks::PAGE_RELATIONS])
                ->findOrFail($post)
        );
    }
}
