<?php

use App\Api\ApiVersion;
use Clickbar\Magellan\Data\Geometries\Point;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Parking\Models\ParkingArea;
use Modules\Parking\Models\ParkingAreaOccupancy;

test('api show parking area', function () {

    $parkingArea = ParkingArea::factory()->create();

    $this->get('/api/v1/parking-areas/'.$parkingArea->id)
        ->assertOk();

});

test('the parking page leaves out the map picture when it cannot be signed', function () {
    config(['services.apple.maps_key' => null]);
    $parkingArea = ParkingArea::factory()->create(['location' => Point::makeGeodetic(51.4516, 6.6246)]);

    $this->get(route('parking-areas.show', $parkingArea->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('parking/show')
            ->where('imageUrl', null)
            ->where('lat', 51.4516));
});

test('the parking page marks the data as outdated when the city has not reported for six hours', function () {
    $parkingArea = ParkingArea::factory()->create(['updated_at' => now()->subDays(40)]);

    $this->get(route('parking-areas.show', $parkingArea->slug))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('parking/show')
            ->where('source.status', 'outdated'));
});

it('keeps the web and API history shapes when the other endpoint warms the cache', function (bool $webFirst, bool $hasHistory): void {
    $this->freezeTime();
    $area = ParkingArea::factory()->create(['slug' => 'market']);
    $hour = now()->subHours(2)->startOfHour();

    if ($hasHistory) {
        foreach ([
            [$hour->copy()->addHour(), 0.8],
            [$hour->copy()->addMinutes(10), 0.2],
            [$hour->copy()->addMinutes(30), 0.6],
            [now()->subDay(), 0.9],
        ] as [$time, $rate]) {
            ParkingAreaOccupancy::factory()->create([
                'parking_area_id' => $area->id,
                'created_at' => $time,
                'occupancy_rate' => $rate,
            ]);
        }

        ParkingAreaOccupancy::factory()->create([
            'parking_area_id' => ParkingArea::factory()->create(['slug' => 'station'])->id,
            'created_at' => $hour,
            'occupancy_rate' => 0.9,
        ]);
    }

    $web = fn () => $this->get(route('parking-areas.show', $area->slug))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->where('parkingArea.id', $area->id)->has('source'))
        ->inertiaProps('pastOccupancy');

    $api = fn () => $this->getJson("/api/v1/parking-areas/{$area->id}", ['Moers-Version' => ApiVersion::latest()->value])
        ->assertSuccessful()
        ->assertHeader('Moers-Version', ApiVersion::latest()->value)
        ->assertJsonPath('data.parking_area.id', $area->id)
        ->assertJsonPath('data.past_occupancy.max_capacity', 10)
        ->assertJsonPath('source.id', 'moers-parkleitsystem')
        ->json('data.past_occupancy.data.data');

    [$first, $second] = $webFirst ? [$web(), $api()] : [$api(), $web()];
    expect($first)->toBe($second);

    if (! $hasHistory) {
        expect($first)->toBe([]);

        return;
    }

    expect(array_column($first, 'hour_timestamp'))->toBe([
        $hour->toDateTimeString(),
        $hour->copy()->addHour()->toDateTimeString(),
    ])->and(array_column($first, 'occupancy_rate'))->toBe([0.4, 0.8]);
})->with(['web first' => true, 'API first' => false])
    ->with(['populated' => true, 'empty' => false]);

it('refreshes parking history after one second', function (): void {
    $this->freezeTime();
    $area = ParkingArea::factory()->create();
    $url = "/api/v1/parking-areas/{$area->id}";

    $this->getJson($url)->assertJsonPath('data.past_occupancy.data.data', []);
    ParkingAreaOccupancy::factory()->create([
        'parking_area_id' => $area->id,
        'created_at' => now()->subHour(),
    ]);

    $this->getJson($url)->assertJsonPath('data.past_occupancy.data.data', []);
    $this->travel(1)->seconds();
    $this->getJson($url)->assertJsonCount(1, 'data.past_occupancy.data.data');
});
