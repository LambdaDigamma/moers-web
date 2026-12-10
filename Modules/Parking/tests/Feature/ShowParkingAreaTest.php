<?php

use Clickbar\Magellan\Data\Geometries\Point;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Parking\Models\ParkingArea;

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
