<?php

namespace Modules\Events\Database\Factories;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Events\Models\LivestreamSchedule;
use Modules\Management\Models\Organisation;

class LivestreamScheduleFactory extends Factory
{
    protected $model = LivestreamSchedule::class;

    public function definition(): array
    {
        return [
            'organisation_id' => Organisation::factory(),
            'title' => $this->faker->sentence,
            'start_date' => Carbon::now()->addHour(),
            'end_date' => Carbon::now()->addHours(5),
        ];
    }
}
