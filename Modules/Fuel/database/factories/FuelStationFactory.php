<?php

namespace Modules\Fuel\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Fuel\Models\FuelStation;

/** @extends Factory<FuelStation> */
class FuelStationFactory extends Factory
{
    protected $model = FuelStation::class;

    public function definition(): array
    {
        return [
            'id' => fake()->uuid(),
            'name' => fake()->company(),
            'street' => 'Klever Straße',
            'house_number' => '61',
            'city' => 'Moers',
            'post_code' => '47441',
            'latitude' => 51.459,
            'longitude' => 6.624,
            'last_seen_at' => now(),
        ];
    }
}
