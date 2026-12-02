<?php

namespace Modules\Festival\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Festival\Http\Resources\MapLayerResource;
use OpenApi\Attributes as OA;

class MapLayerController extends Controller
{
    #[OA\Get(
        path: '/v2/festival/map/layers',
        operationId: 'festival.v2.map.layers.index',
        summary: 'The layers of the festival ground map, bottom to top.',
        tags: ['Map'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data'], properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/MapLayer')),
            ])),
        ],
    )]
    public function index(): AnonymousResourceCollection
    {
        return MapLayerResource::collection(
            collect(config('festival.map_layers'))
                ->filter(fn (string $key): bool => is_file(public_path("fgd/{$key}.geojson")))
                ->values()
        );
    }
}
