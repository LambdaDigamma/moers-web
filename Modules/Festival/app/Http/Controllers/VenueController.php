<?php

namespace Modules\Festival\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Festival\FestivalEdition;
use Modules\Festival\Http\Resources\VenueResource;
use OpenApi\Attributes as OA;

class VenueController extends Controller
{
    #[OA\Get(
        path: '/v2/festival/venues',
        operationId: 'festival.v2.venues.index',
        summary: 'The venues of the current festival: the places of its scheduled events.',
        tags: ['Venues'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data'], properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Venue')),
            ])),
        ],
    )]
    public function index(): AnonymousResourceCollection
    {
        return VenueResource::collection(FestivalEdition::current()->venues()->with('media')->orderBy('id')->get());
    }

    #[OA\Get(
        path: '/v2/festival/venues/{venue}',
        operationId: 'festival.v2.venues.show',
        summary: 'A venue of the current festival.',
        tags: ['Venues'],
        parameters: [new OA\PathParameter(name: 'venue', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data'], properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Venue'),
            ])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show(int $venue): VenueResource
    {
        return new VenueResource(FestivalEdition::current()->venues()->with('media')->findOrFail($venue));
    }
}
