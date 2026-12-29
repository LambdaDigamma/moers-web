<?php

namespace Modules\Parking\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\AppleMapSnapshot;
use Inertia\Response;
use Modules\Parking\Models\ParkingArea;
use Modules\Parking\Services\ParkingOccupancyHistory;

class ParkingController extends Controller
{
    public function index(): Response
    {
        $parkingAreas = ParkingArea::query()
            ->orderByOpeningState()
            ->get()
            ->map(fn (ParkingArea $area) => [
                'id' => $area->id,
                'name' => $area->name,
                'slug' => $area->slug,
                'capacity' => $area->capacity,
                'occupied' => $area->occupied_sites,
                'state' => $area->current_opening_state,
            ]);

        return inertia('parking/index', [
            'parkingAreas' => $parkingAreas,
            'source' => ParkingArea::dataSource(),
        ]);
    }

    public function show(ParkingArea $parkingArea, ParkingOccupancyHistory $history): Response
    {
        $lat = $parkingArea->location?->getLatitude();
        $lng = $parkingArea->location?->getLongitude();

        $imageUrl = null;
        if ($lat && $lng) {
            $imageUrl = AppleMapSnapshot::signedURL('auto', [
                'z' => '13',
                'lang' => 'de-DE',
                'scale' => 2,
                'poi' => 0,
                'annotations' => [
                    [
                        'point' => "$lat,$lng",
                        'color' => '2563EB',
                        'markerStyle' => 'large',
                        'glyphText' => 'P',
                    ],
                ],
            ]);
        }

        return inertia('parking/show', [
            'parkingArea' => [
                'id' => $parkingArea->id,
                'name' => $parkingArea->name,
                'slug' => $parkingArea->slug,
                'capacity' => $parkingArea->capacity,
                'occupied' => $parkingArea->occupied_sites,
                'state' => $parkingArea->current_opening_state,
                'updated_at' => $parkingArea->updated_at?->toIso8601String(),
            ],
            'pastOccupancy' => $history->forArea($parkingArea),
            'imageUrl' => $imageUrl ?: null,
            'lat' => $lat,
            'lng' => $lng,
            'googleMapsUrl' => $lat && $lng ? "https://www.google.com/maps/dir/?api=1&destination=$lat,$lng" : null,
            'source' => ParkingArea::dataSource(),
        ]);
    }
}
