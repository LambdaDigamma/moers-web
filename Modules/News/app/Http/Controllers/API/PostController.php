<?php

namespace Modules\News\Http\Controllers\API;

use Illuminate\Http\JsonResponse;
use Modules\News\Models\Post;
use OpenApi\Attributes as OA;

class PostController
{
    #[OA\Get(
        path: '/v1/posts/{id}',
        operationId: 'api.v1.posts.show',
        summary: 'A published post.',
        description: 'Unpublished posts respond with `404` and `{"data": null}`.',
        tags: ['News'],
        parameters: [
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Post')])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show($id): JsonResponse
    {
        $post = Post::query()
            ->where('id', $id)
            ->with(['media'])
            ->firstOrFail();

        if ($post->isPublished()) {
            return response()->json([
                'data' => $post,
            ]);
        } else {
            return response()->json([
                'data' => null,
            ], 404);
        }
    }
}
