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
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', required: ['parking_areas'], properties: [new OA\Property(property: 'parking_areas', type: 'array', items: new OA\Items(ref: '#/components/schemas/ParkingArea'))], type: 'object')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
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
        ]);
    }
}
