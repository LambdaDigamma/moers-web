<?php

namespace Modules\Parking\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Parking\Models\ParkingArea;
use OpenApi\Attributes as OA;

class ParkingAreaController extends Controller
{
    #[OA\Get(
        path: '/v1/parking-areas',
        operationId: 'api.v1.parking-areas.index',
        summary: 'All parking areas, open ones first.',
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
        ], Response::HTTP_OK);
    }

    #[OA\Get(
        path: '/v1/parking-areas/{parkingArea}',
        operationId: 'api.v1.parking-areas.show',
        summary: 'A parking area with its recent occupancy.',
        tags: ['Parking'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'parkingArea', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', required: ['parking_area', 'past_occupancy'], properties: [new OA\Property(property: 'parking_area', ref: '#/components/schemas/ParkingArea'), new OA\Property(property: 'past_occupancy', description: 'The hourly occupancy of the last 23 hours.', required: ['max_capacity', 'data'], properties: [new OA\Property(property: 'max_capacity', type: 'integer'), new OA\Property(property: 'data', required: ['data'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/ParkingAreaOccupancy'))], type: 'object')], type: 'object')], type: 'object')])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show(ParkingArea $parkingArea): JsonResponse
    {

        $pastOccupancy = Cache::remember('api_past_occupancy_parking_area_'.$parkingArea->id, 1, function () use ($parkingArea) {
            $driver = config('database.default');

            if ($driver === 'pgsql') {
                $data = DB::table('parking_area_occupancies')
                    ->selectRaw('AVG(occupancy_rate) AS occupancy_rate, EXTRACT(HOUR FROM DATE_TRUNC(\'hour\', created_at)) AS hour, DATE_TRUNC(\'hour\', created_at) as hour_timestamp')
                    ->where('parking_area_id', $parkingArea->id)
                    ->whereRaw('created_at >= NOW() - INTERVAL \'23 hours\'')
                    ->groupBy('hour_timestamp')
                    ->orderBy('hour_timestamp')
                    ->get();
            } else {
                $data = DB::table('parking_area_occupancies')
                    ->selectRaw('avg(occupancy_rate) as occupancy_rate, HOUR(created_at) as hour, DATE_FORMAT(created_at, "%Y-%m-%d %H:00:00") as hour_timestamp')
                    ->where('parking_area_id', $parkingArea->id)
                    ->whereRaw('created_at >= NOW() - INTERVAL 23 HOUR')
                    ->groupBy('hour_timestamp')
                    ->orderBy('hour_timestamp')
                    ->get();
            }

            return [
                // 'max_capacity' => 10,
                'data' => $data,
            ];
        });

        return new JsonResponse([
            'data' => [
                'parking_area' => $parkingArea,
                'past_occupancy' => [
                    'max_capacity' => 10,
                    'data' => $pastOccupancy,
                ],
            ],
        ], Response::HTTP_OK);
    }
}
