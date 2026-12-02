<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Events\Models\Event;
use Modules\Locations\Models\Location;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Storage::fake('media');
    config(['festival.current_collection' => 'moers-festival-2026']);
});

function festivalVenue(array $attributes = [], string $collection = 'moers-festival-2026', bool $scheduled = true): Location
{
    $venue = Location::factory()->create([...['lat' => 51.45, 'lng' => 6.62], ...$attributes]);
    Event::factory()->published()->create([
        'place_id' => $venue->id,
        'start_date' => $scheduled ? now()->addMonth() : null,
        'extras' => ['collection' => $collection, 'external_id' => random_int(1, 1_000_000)],
    ]);

    return $venue;
}

test('the venues of the current festival are listed with address and position', function () {
    $hall = festivalVenue([
        'name' => ['en' => 'Festivalhalle'],
        'street_name' => 'Filder Str.',
        'street_number' => '142',
        'address_addition' => '  ',
        'postalcode' => '47447',
        'postal_town' => 'Moers',
        'lat' => 51.451,
        'lng' => 6.624,
    ]);
    $hall->addMedia(UploadedFile::fake()->image('hall.jpg', 800, 600))->toMediaCollection(Location::HEADER_MEDIA_COLLECTION);
    $park = festivalVenue(['name' => ['en' => 'Park']]);
    festivalVenue(['name' => ['en' => 'Last year']], 'moers-festival-2025');
    Location::factory()->create(['name' => ['en' => 'No events'], 'lat' => 51.4, 'lng' => 6.6]);

    $response = getJson('/api/v2/festival/venues')->assertSuccessful();

    expect($response->json('data.*.id'))->toBe([$hall->id, $park->id])
        ->and($response->json('data.0'))->toMatchArray([
            'name' => 'Festivalhalle',
            'street_name' => 'Filder Str.',
            'street_number' => '142',
            'address_addition' => null,
            'postal_code' => '47447',
            'postal_town' => 'Moers',
            'coordinate' => ['latitude' => 51.451, 'longitude' => 6.624],
        ])
        ->and($response->json('data.0.image.width'))->toBe(800)
        ->and($response->json('data.1'))->toMatchArray(['coordinate' => ['latitude' => 51.45, 'longitude' => 6.62], 'street_name' => null])
        ->and($response->json('data.1'))->not->toHaveKey('image');
});

test('a venue of the current festival can be loaded on its own', function () {
    $hall = festivalVenue(['name' => ['en' => 'Festivalhalle']]);
    $old = festivalVenue(['name' => ['en' => 'Last year']], 'moers-festival-2025');

    getJson("/api/v2/festival/venues/{$hall->id}")->assertSuccessful()->assertJsonPath('data.name', 'Festivalhalle');
    getJson("/api/v2/festival/venues/{$old->id}")->assertNotFound();
});

test('a venue is left out until one of its events is scheduled, as events hide it until then', function () {
    $scheduled = festivalVenue(['name' => ['en' => 'Festivalhalle']]);
    $secret = festivalVenue(['name' => ['en' => 'Secret'], 'lat' => 51.46, 'lng' => 6.63], scheduled: false);

    expect(getJson('/api/v2/festival/venues')->assertSuccessful()->json('data.*.id'))->toBe([$scheduled->id])
        ->and(getJson('/api/v2/festival/events')->assertSuccessful()->json('data.*.venue_id'))->toContain($scheduled->id)->not->toContain($secret->id);

    getJson("/api/v2/festival/venues/{$secret->id}")->assertNotFound();
    expect(getJson('/api/v1/festival/locations')->assertSuccessful()->json('data.*.id'))->toBe([$scheduled->id, $secret->id]);
});
