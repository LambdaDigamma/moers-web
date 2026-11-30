<?php

namespace Modules\Locations\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Locations\Models\Location;
use OpenApi\Attributes as OA;

class LocationsController extends Controller
{
    #[OA\Get(
        path: '/v1/locations',
        operationId: 'api.locations.index',
        summary: 'All locations with their media.',
        tags: ['Locations'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: '#/components/schemas/Location'))),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ],
    )]
    public function index(): JsonResponse
    {
        return response()->json(
            Location::query()
                ->with('media')
                ->orderBy('id')
                ->get()
        );
    }

    #[OA\Get(
        path: '/v1/locations/{location}',
        operationId: 'api.locations.show',
        summary: 'A location with its media.',
        tags: ['Locations'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'location', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(ref: '#/components/schemas/Location')),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show(Location $location): JsonResponse
    {
        $location->load('media');

        return response()->json($location);
    }
}
