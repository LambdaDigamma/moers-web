<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Parking\Models\ParkingArea;

use function Pest\Laravel\getJson;

it('gets parking lots', function () {

    getJson('/api/v1/parking-areas')
        ->assertOk();

});

it('marks the parking data as outdated once no area has reported for six hours', function () {
    $this->freezeSecond();
    ParkingArea::factory()->create(['updated_at' => now()->subHours(7)]);
    ParkingArea::factory()->create(['updated_at' => now()->subDays(40)]);

    $this->get(route('parking-areas.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('parking/index')
            ->where('feed.isOutdated', true)
            ->where('feed.updatedAt', now()->subHours(7)->toIso8601String()));
});

it('keeps the parking data current while any area reported recently', function () {
    ParkingArea::factory()->create(['updated_at' => now()->subDays(40)]);
    ParkingArea::factory()->create(['updated_at' => now()->subHours(5)]);

    $this->get(route('parking-areas.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->where('feed.isOutdated', false));
});
