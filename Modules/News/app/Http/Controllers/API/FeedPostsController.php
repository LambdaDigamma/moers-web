<?php

namespace Modules\News\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Modules\News\Models\Feed;
use OpenApi\Attributes as OA;

class FeedPostsController extends Controller
{
    #[OA\Get(
        path: '/v1/feeds/{id}/posts',
        operationId: 'api.v1.feeds.posts.index',
        summary: 'The posts of a news feed, newest first.',
        tags: ['News'],
        parameters: [
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\QueryParameter(name: 'page[number]', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)), new OA\QueryParameter(name: 'page[size]', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data', 'links', 'meta'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Post')), new OA\Property(property: 'links', ref: '#/components/schemas/PaginationLinks'), new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta')])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function index($id): ResourceCollection
    {
        return new ResourceCollection(
            Feed::findOrFail($id)
                ->posts()
                ->with(['media'])
                ->chronological()
                ->jsonPaginate(10)
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): void
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     */
    public function show($id): void
    {
        // return new EventResource(Event::with('page', 'place')->findOrFail($id));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     */
    public function update(Request $request, $id): void
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     */
    public function destroy($id): void
    {
        //
    }
}
