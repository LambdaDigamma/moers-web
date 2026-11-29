<?php

namespace Modules\Parking\Console\Commands;

use App\Http\Integrations\Moers\MoersConnector;
use App\Http\Integrations\Moers\Requests\GetParkingLotsJsonApiRequest;
use Clickbar\Magellan\Data\Geometries\Point;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Modules\Parking\Models\ParkingArea;
use Modules\Parking\Models\ParkingAreaOccupancy;

class UpdateParkingAreas extends Command
{
    protected $signature = 'parking-area:update';

    protected $description = 'Updates all parking areas from the official Parkleitsystem.';

    public function handle(): int
    {
        $this->info('Updating parking areas from API endpoint...');
        $this->handleApi();

        return 0;
    }

    private function handleApi(): void
    {
        $api = new MoersConnector;
        $request = new GetParkingLotsJsonApiRequest;
        $response = $api->send($request);

        if ($response->failed()) {
            $this->error('Failed to fetch parking lots from the API.');

            return;
        }

        $records = $response->collect()->get('data');
        $shouldStoreCurrentOccupancy = $this->shouldStoreCurrentOccupancy();

        foreach ($records as $record) {
            $attributes = $record['attributes'];
            $name = $attributes['name'] ?? null;
            $openingState = $attributes['field_opening_state'] ?? ParkingArea::UNKNOWN;
            $capacity = $attributes['field_capacity'] ?? null;
            $occupied = $attributes['field_occupied_sites'] ?? null;
            $timestamp = $attributes['field_timestamp'] ?? null;
            $lat = $attributes['field_geo_point']['lat'] ?? null;
            $lon = $attributes['field_geo_point']['lon'] ?? null;
            $openingState = ParkingArea::openingStateFromString($openingState);

            $parkingArea = ParkingArea::updateOrCreate(
                ['name' => $name],
                [
                    'name' => $name,
                    'slug' => ParkingArea::createSlug($name),
                    'capacity' => $capacity,
                    'occupied_sites' => $occupied,
                    'current_opening_state' => $openingState,
                    'location' => $lat && $lon ? Point::makeGeodetic($lat, $lon) : null,
                    'updated_at' => Carbon::parse($timestamp),
                ]
            );

            if ($shouldStoreCurrentOccupancy) {
                $occupancy_rate = 0;
                if ($capacity > 0) {
                    $occupancy_rate = $occupied / $capacity;
                }
                $occupancy_rate = number_format((float) $occupancy_rate, 4, '.', '');

                ParkingAreaOccupancy::create([
                    'occupancy_rate' => $occupancy_rate,
                    'occupied_sites' => $occupied,
                    'capacity' => $capacity,
                    'opening_state' => $openingState,
                    'parking_area_id' => $parkingArea->id,
                    'created_at' => now(),
                    'updated_at' => Carbon::parse($timestamp),
                ]);
            }
        }
    }

    public function shouldStoreCurrentOccupancy(): bool
    {
        $shouldStoreCurrentOccupancy = true;
        $lastOccupancy = ParkingAreaOccupancy::query()->latest()->first();

        if (! $lastOccupancy) {
            return true;
        }

        $lastUpdated = $lastOccupancy->created_at;

        if ($lastUpdated) {
            $diffInMinutes = abs(now()->diffInMinutes($lastUpdated));
            $shouldStoreCurrentOccupancy = $diffInMinutes >= 5;
            $this->info("Last persisting of occupancy was {$diffInMinutes} minutes ago.");

            if ($shouldStoreCurrentOccupancy) {
                $this->info('Operation will persist current occupancy.');
            } else {
                $this->warn('Operation will not persist current occupancy.');
            }
        }

        return $shouldStoreCurrentOccupancy;
    }
}
