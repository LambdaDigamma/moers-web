<?php

namespace Modules\Parking\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Parking\Models\ParkingArea;
use OpenApi\Attributes as OA;

class ParkingAreaDashboardController extends Controller
{
    #[OA\Get(
        path: '/v1/parking/dashboard',
        operationId: 'api.v1.parking-areas.dashboard',
        summary: 'The open parking areas.',
        tags: ['Parking'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data', 'source'], properties: [new OA\Property(property: 'data', required: ['parking_areas'], properties: [new OA\Property(property: 'parking_areas', type: 'array', items: new OA\Items(ref: '#/components/schemas/ParkingArea'))], type: 'object'), new OA\Property(property: 'source', ref: '#/components/schemas/DataSource')])),
        ],
    )]
    public function __invoke(): JsonResponse
    {
        $parkingAreas = ParkingArea::query()
            ->open()
            ->get();

        return new JsonResponse([
            'data' => [
                'parking_areas' => $parkingAreas,
            ],
            'source' => ParkingArea::dataSource(),
        ]);
    }
}
