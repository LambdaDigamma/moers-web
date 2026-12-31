<?php

namespace Modules\Fuel\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Fuel\Models\FuelReading;
use Modules\Fuel\Models\FuelStation;

class FuelDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $end = now()->startOfMinute();
        foreach ([
            ['Klever Straße', '61', 51.459, 6.624, 1699],
            ['Krefelder Straße', '10', 51.449, 6.619, 1719],
            ['Römerstraße', '545', 51.453, 6.648, 1709],
            ['Römerstraße', '454', 51.444, 6.652, 1729],
        ] as $index => [$street, $number, $latitude, $longitude, $price]) {
            $station = FuelStation::factory()->create([
                'name' => 'Beispielstation '.($index + 1),
                'street' => $street,
                'house_number' => $number,
                'latitude' => $latitude,
                'longitude' => $longitude,
            ]);
            $readings = [];
            for ($step = 288; $step >= 0; $step--) {
                $time = $end->copy()->subMinutes($step * 5);
                $e10 = $price + 10 * (int) round(3 * sin($step / 26));
                $readings[] = [
                    'station_id' => $station->id,
                    'observed_at' => $time,
                    'valid_until' => $time->copy()->addMinutes(5),
                    'source' => 'live',
                    'is_open' => true,
                    'e5' => $e10 + 60,
                    'e10' => $e10,
                    'diesel' => $e10 - 40 - 10 * $index,
                ];
            }
            FuelReading::query()->insert($readings);
        }
    }
}
