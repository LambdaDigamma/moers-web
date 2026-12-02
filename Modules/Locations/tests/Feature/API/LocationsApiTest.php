<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Locations\Models\Location;

use function Pest\Laravel\getJson;
use function Pest\Laravel\json;

beforeEach(function () {
    Storage::fake('media');
});

test('public locations api responses include header media collections', function () {
    $location = Location::factory()->create([
        'name' => ['en' => 'Festivalhalle'],
        'lat' => 51.451,
        'lng' => 6.624,
        'country_code' => 'DE',
    ]);

    $location
        ->addMedia(UploadedFile::fake()->image('location-header.jpg'))
        ->toMediaCollection('header');

    getJson(route('api.locations.index'))
        ->assertOk()
        ->assertJsonPath('0.id', $location->id)
        ->assertJsonPath('0.media_collections.header.0.collection_name', 'header');

    getJson(route('api.locations.show', $location))
        ->assertOk()
        ->assertJsonPath('id', $location->id)
        ->assertJsonPath('media_collections.header.0.collection_name', 'header');
});

test('public locations api is read only', function (string $method, string $uri) {
    $location = Location::factory()->create(['name' => ['en' => 'Festivalhalle']]);

    json($method, str_replace('{location}', (string) $location->id, $uri), [
        'name' => 'Umbenannt',
    ])->assertStatus(405);

    expect($location->fresh()->name)->toBe('Festivalhalle');
})->with([
    'create' => ['POST', '/api/v1/locations'],
    'replace' => ['PUT', '/api/v1/locations/{location}'],
    'update' => ['PATCH', '/api/v1/locations/{location}'],
    'delete' => ['DELETE', '/api/v1/locations/{location}'],
]);
