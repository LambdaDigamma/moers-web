<?php

namespace Modules\Parking\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Modules\Parking\Models\ParkingArea;
use Modules\Parking\Services\ParkingOccupancyHistory;

class ParkingAreaController extends Controller
{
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

    public function show(ParkingArea $parkingArea, ParkingOccupancyHistory $occupancyHistory): JsonResponse
    {
        $pastOccupancy = $occupancyHistory->forArea(parkingArea: $parkingArea);

        return new JsonResponse([
            'data' => [
                'parking_area' => $parkingArea,
                'past_occupancy' => [
                    'max_capacity' => 10,
                    'data' => [
                        'data' => $pastOccupancy,
                    ],
                ],
            ],
        ], Response::HTTP_OK);
    }
}
