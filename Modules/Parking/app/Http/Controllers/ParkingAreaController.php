<?php

namespace Modules\Parking\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Modules\Parking\Models\ParkingArea;
use Modules\Parking\Services\ParkingOccupancyHistory;
use OpenApi\Attributes as OA;

class ParkingAreaController extends Controller
{
    #[OA\Get(
        path: '/v1/parking-areas',
        operationId: 'api.v1.parking-areas.index',
        summary: 'All parking areas, open ones first.',
        tags: ['Parking'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data', 'source'], properties: [new OA\Property(property: 'data', required: ['parking_areas'], properties: [new OA\Property(property: 'parking_areas', type: 'array', items: new OA\Items(ref: '#/components/schemas/ParkingArea'))], type: 'object'), new OA\Property(property: 'source', ref: '#/components/schemas/DataSource')])),
        ],
    )]
    public function index(): JsonResponse
    {
        $parkingAreas = Cache::remember('api_parking_areas_index', 30, function () {
            return ParkingArea::query()
                ->orderByOpeningState()
                ->get();
        });

        return new JsonResponse([
            'data' => [
                'parking_areas' => $parkingAreas,
            ],
            'source' => ParkingArea::dataSource(),
        ], Response::HTTP_OK);
    }

    #[OA\Get(
        path: '/v1/parking-areas/{parkingArea}',
        operationId: 'api.v1.parking-areas.show',
        summary: 'A parking area with its recent occupancy.',
        tags: ['Parking'],
        parameters: [
            new OA\PathParameter(name: 'parkingArea', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data', 'source'], properties: [new OA\Property(property: 'data', required: ['parking_area', 'past_occupancy'], properties: [new OA\Property(property: 'parking_area', ref: '#/components/schemas/ParkingArea'), new OA\Property(property: 'past_occupancy', description: 'The hourly occupancy of the last 23 hours.', required: ['max_capacity', 'data'], properties: [new OA\Property(property: 'max_capacity', type: 'integer'), new OA\Property(property: 'data', required: ['data'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/ParkingAreaOccupancy'))], type: 'object')], type: 'object')], type: 'object'), new OA\Property(property: 'source', ref: '#/components/schemas/DataSource')])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show(ParkingArea $parkingArea, ParkingOccupancyHistory $history): JsonResponse
    {
        return new JsonResponse([
            'data' => [
                'parking_area' => $parkingArea,
                'past_occupancy' => [
                    'max_capacity' => 10,
                    'data' => ['data' => $history->forArea($parkingArea)],
                ],
            ],
            'source' => ParkingArea::dataSource(),
        ], Response::HTTP_OK);
    }
}
