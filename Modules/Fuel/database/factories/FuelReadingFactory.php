<?php

namespace Modules\Fuel\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Fuel\Models\FuelReading;
use Modules\Fuel\Models\FuelStation;

/** @extends Factory<FuelReading> */
class FuelReadingFactory extends Factory
{
    protected $model = FuelReading::class;

    public function definition(): array
    {
        return [
            'station_id' => FuelStation::factory(),
            'observed_at' => now(),
            'valid_until' => now()->addMinutes(5),
            'source' => 'live',
            'is_open' => true,
            'e5' => 1759,
            'e10' => 1699,
            'diesel' => 1649,
        ];
    }
}
