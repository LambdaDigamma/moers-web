<?php

use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;
use Modules\Parking\Models\ParkingArea;
use Modules\Parking\Models\ParkingAreaOccupancy;

test('api show parking area', function () {

    $parkingArea = ParkingArea::factory()->create();

    $this->get('/api/v1/parking-areas/'.$parkingArea->id)
        ->assertOk();

});

it('keeps hourly parking history contracts independent of request order', function (array $order) {
    $this->freezeTime();

    $parkingArea = ParkingArea::factory()->open()->create();
    $otherParkingArea = ParkingArea::factory()->open()->create();
    $firstHour = now()->subHours(2)->startOfHour();
    $oldestIncludedHour = now()->subHours(22)->startOfHour();

    foreach ([
        [$firstHour->copy()->addHour()->addMinutes(15), 0.8],
        [$firstHour->copy()->addMinutes(5), 0.2],
        [$firstHour->copy()->addMinutes(35), 0.6],
        [$oldestIncludedHour, 0.5],
        [now()->subHours(24), 0.9],
    ] as [$createdAt, $rate]) {
        ParkingAreaOccupancy::factory()->create([
            'parking_area_id' => $parkingArea->id,
            'occupancy_rate' => $rate,
            'created_at' => $createdAt,
        ]);
    }

    ParkingAreaOccupancy::factory()->create([
        'parking_area_id' => $otherParkingArea->id,
        'occupancy_rate' => 0.9,
        'created_at' => $firstHour,
    ]);

    $requests = [
        'web' => fn () => $this->get('/parking-areas/'.$parkingArea->slug)
            ->assertSuccessful()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('parking/show')
                ->where('parkingArea.id', $parkingArea->id)
                ->has('pastOccupancy', 3)
                ->where('pastOccupancy.0.hour_timestamp', $oldestIncludedHour->format('Y-m-d H:i:s'))
                ->where('pastOccupancy.0.occupancy_rate', fn ($rate) => (float) $rate === 0.5)
                ->where('pastOccupancy.1.hour_timestamp', $firstHour->format('Y-m-d H:i:s'))
                ->where('pastOccupancy.1.occupancy_rate', fn ($rate) => (float) $rate === 0.4)
                ->where('pastOccupancy.2.hour_timestamp', $firstHour->copy()->addHour()->format('Y-m-d H:i:s'))
                ->where('pastOccupancy.2.occupancy_rate', fn ($rate) => (float) $rate === 0.8)
            ),
        'api' => fn () => $this->getJson('/api/v1/parking-areas/'.$parkingArea->id)
            ->assertSuccessful()
            ->assertJsonPath('data.parking_area.id', $parkingArea->id)
            ->assertJsonPath('data.past_occupancy.max_capacity', 10)
            ->assertJsonCount(3, 'data.past_occupancy.data.data')
            ->assertJsonPath('data.past_occupancy.data.data.0.hour_timestamp', $oldestIncludedHour->format('Y-m-d H:i:s'))
            ->assertJsonPath('data.past_occupancy.data.data.0.occupancy_rate', fn ($rate) => (float) $rate === 0.5)
            ->assertJsonPath('data.past_occupancy.data.data.1.hour_timestamp', $firstHour->format('Y-m-d H:i:s'))
            ->assertJsonPath('data.past_occupancy.data.data.1.occupancy_rate', fn ($rate) => (float) $rate === 0.4)
            ->assertJsonPath('data.past_occupancy.data.data.2.hour_timestamp', $firstHour->copy()->addHour()->format('Y-m-d H:i:s'))
            ->assertJsonPath('data.past_occupancy.data.data.2.occupancy_rate', fn ($rate) => (float) $rate === 0.8),
    ];

    foreach ($order as $endpoint) {
        $requests[$endpoint]();
    }
})->with([
    'web then api' => [['web', 'api']],
    'api then web' => [['api', 'web']],
]);

it('keeps empty parking history contracts independent of request order', function (array $order) {
    $this->freezeTime();

    $parkingArea = ParkingArea::factory()->create();
    $requests = [
        'web' => fn () => $this->get('/parking-areas/'.$parkingArea->slug)
            ->assertSuccessful()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('parking/show')
                ->where('pastOccupancy', [])
            ),
        'api' => fn () => $this->getJson('/api/v1/parking-areas/'.$parkingArea->id)
            ->assertSuccessful()
            ->assertJsonPath('data.past_occupancy', [
                'max_capacity' => 10,
                'data' => ['data' => []],
            ]),
    ];

    foreach ($order as $endpoint) {
        $requests[$endpoint]();
    }
})->with([
    'web then api' => [['web', 'api']],
    'api then web' => [['api', 'web']],
]);

it('does not read a legacy endpoint envelope from the parking history cache', function () {
    $parkingArea = ParkingArea::factory()->create();

    Cache::put('api_past_occupancy_parking_area_'.$parkingArea->id, ['data' => [['occupancy_rate' => 0.9]]], 60);

    $this->get('/parking-areas/'.$parkingArea->slug)
        ->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('parking/show')
            ->where('pastOccupancy', [])
        );

    $this->getJson('/api/v1/parking-areas/'.$parkingArea->id)
        ->assertSuccessful()
        ->assertJsonPath('data.past_occupancy.data.data', []);
});

it('refreshes cached parking history after one second', function () {
    $this->freezeTime();

    $parkingArea = ParkingArea::factory()->create();
    $url = '/api/v1/parking-areas/'.$parkingArea->id;

    $this->getJson($url)
        ->assertSuccessful()
        ->assertJsonPath('data.past_occupancy.data.data', []);

    ParkingAreaOccupancy::factory()->create([
        'parking_area_id' => $parkingArea->id,
        'created_at' => now()->subHour(),
    ]);

    $this->getJson($url)
        ->assertSuccessful()
        ->assertJsonPath('data.past_occupancy.data.data', []);

    $this->travel(1)->seconds();

    $this->getJson($url)
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.past_occupancy.data.data');
});
