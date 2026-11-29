<?php

use Database\Factories\UserFactory;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Events\Models\Event;
use Modules\Locations\Models\Location;

it('keeps the same address in venue choices, the selected venue and location editing', function (array $address, string $expected): void {
    $this->actingAs(UserFactory::new()->admin()->create());

    $location = Location::factory()->create([
        'lat' => 51.451,
        'lng' => 6.624,
        ...$address,
    ]);
    $event = Event::factory()->create(['place_id' => $location->id]);

    $this->get(route('events.venue.edit', $event))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('events/venue/edit')
            ->where('availableLocations.0.id', $location->id)
            ->where('availableLocations.0.address', $expected)
            ->where('selectedLocation.id', $location->id)
            ->where('selectedLocation.address', $expected));

    $this->get(route('locations.edit', $location))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('locations/edit-location')
            ->where('location.address', $expected));

    expect($location->toArray())->not->toHaveKey('address');
})->with([
    'complete address' => [[
        'street_name' => 'Musterstraße',
        'street_number' => '12',
        'postalcode' => '47441',
        'postal_town' => 'Moers',
    ], 'Musterstraße 12, 47441 Moers'],
    'street without city' => [[
        'street_name' => 'Musterstraße',
        'street_number' => null,
        'postalcode' => null,
        'postal_town' => null,
    ], 'Musterstraße'],
    'city without street' => [[
        'street_name' => null,
        'street_number' => null,
        'postalcode' => '47441',
        'postal_town' => 'Moers',
    ], '47441 Moers'],
    'empty address' => [[
        'street_name' => null,
        'street_number' => null,
        'postalcode' => null,
        'postal_town' => null,
    ], ''],
]);
