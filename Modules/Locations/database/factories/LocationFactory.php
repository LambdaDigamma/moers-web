<?php

namespace Modules\Locations\Database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Locations\Models\Location;
use Modules\Management\Models\Organisation;

class LocationFactory extends Factory
{
    protected $model = Location::class;

    public function definition(): array
    {
        return [
            'organisation_id' => Organisation::factory(),
            'lat' => $this->faker->latitude(51.40, 51.50),
            'lng' => $this->faker->longitude(6.55, 6.70),
            'name' => $this->faker->words(2, true),
            'country_code' => 'DE',
            'validated_at' => now(),
        ];
    }
}
