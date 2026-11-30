<?php

namespace Modules\News\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\News\Http\Resources\Feed as FeedResource;
use Modules\News\Models\Feed;
use OpenApi\Attributes as OA;

class FeedController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): void
    {
        // return new EventCollection(Event::paginate());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): void
    {
        //
    }

    #[OA\Get(
        path: '/v1/feeds/{id}',
        operationId: 'api.v1.feeds.show',
        summary: 'A news feed with its latest posts.',
        tags: ['News'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Feed')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show(int $id): FeedResource
    {
        $sizeParameter = config('json-api-paginate.size_parameter');
        $paginationParameter = config('json-api-paginate.pagination_parameter');

        $size = (int) request()->input($paginationParameter.'.'.$sizeParameter, 10);

        return new FeedResource(
            Feed::with([
                'posts' => function ($query) {
                    $query
                        ->with(['media'])
                        ->chronological()
                        ->jsonPaginate(10);
                },
            ])
                ->findOrFail($id)
        );
    }
}
