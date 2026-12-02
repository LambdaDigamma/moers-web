<?php

use App\Http\Integrations\Moers\Requests\GetParkingLotsJsonApiRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Modules\Management\Exceptions\MissingContentOwner;
use Modules\Management\Models\Organisation;
use Modules\Parking\Models\ParkingArea;
use Modules\Waste\Imports\WasteStreetsImport;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Facades\Saloon;

use function Pest\Laravel\artisan;

function parkingLotsResponse(): MockResponse
{
    $parkingLot = fn (string $name): array => [
        'attributes' => [
            'name' => $name,
            'field_opening_state' => 'open',
            'field_capacity' => 100,
            'field_occupied_sites' => 40,
            'field_timestamp' => '2026-12-02T10:00:00+01:00',
            'field_geo_point' => ['lat' => 51.45, 'lon' => 6.62],
        ],
    ];

    return MockResponse::make(['data' => [$parkingLot('Kastell'), $parkingLot('Bankstraße')]]);
}

it('gives new parking areas to the city and keeps the owner of existing ones', function () {
    $other = Organisation::factory()->create();
    ParkingArea::factory()->create(['name' => 'Bankstraße', 'organisation_id' => $other->id]);
    Saloon::fake([GetParkingLotsJsonApiRequest::class => parkingLotsResponse()]);

    artisan('parking-area:update')->assertSuccessful();

    expect(ParkingArea::query()->where('name', 'Kastell')->sole()->organisation->is(Organisation::city()))->toBeTrue()
        ->and(ParkingArea::query()->where('name', 'Bankstraße')->sole()->organisation_id)->toBe($other->id);
});

it('gives imported waste streets to the city', function () {
    $street = (new WasteStreetsImport(Organisation::city()))->model([
        'id' => 1,
        'name' => 'Abelstraße',
        'zusatz' => null,
        'restabfall' => '1',
        'biotonne' => '2',
        'papiertonne' => '3',
        'gelber_sack' => '4',
        'gruenschnitt' => '5',
    ]);

    expect($street->organisation_id)->toBe(Organisation::city()->id);
});

it('stops an importer before it writes anything when its owner is missing', function (string $command, string $configKey) {
    config([$configKey => 'missing-organisation']);
    Http::preventStrayRequests();

    Artisan::call($command);
})->throws(MissingContentOwner::class)->with([
    'radio' => ['radio-broadcasts:load', 'cms.city_organisation'],
    'press' => ['posts:import-external', 'cms.city_organisation'],
    'instagram' => ['moers-festival:load-instagram-posts', 'cms.festival_organisation'],
]);
