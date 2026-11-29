<?php

use App\Http\Integrations\Moers\Requests\GetParkingLotsJsonApiRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Modules\Parking\Jobs\GenerateParkingAreaSnapshot;
use Modules\Parking\Models\ParkingArea;
use Modules\Parking\Models\ParkingAreaOccupancy;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Facades\Saloon;

use function Pest\Laravel\artisan;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-29 12:00:00', 'UTC'));
    Http::preventStrayRequests();
    Bus::fake();
});

it('updates parking areas by name from JSON API and stores mapped occupancy history', function () {
    $existingArea = ParkingArea::factory()->create([
        'name' => 'Neumarkt',
        'slug' => 'old-slug',
        'capacity' => 200,
        'occupied_sites' => 100,
    ]);

    Saloon::fake([
        GetParkingLotsJsonApiRequest::class => MockResponse::make([
            'data' => [
                [
                    'id' => 'remote-neumarkt',
                    'type' => 'media--remote_parking_lot',
                    'attributes' => [
                        'name' => 'Neumarkt',
                        'field_opening_state' => 'Geöffnet',
                        'field_capacity' => 3,
                        'field_occupied_sites' => 1,
                        'field_timestamp' => '2026-11-29T11:59:00+00:00',
                        'field_geo_point' => ['lat' => 51.451, 'lon' => 6.627],
                    ],
                ],
                [
                    'id' => 'remote-kastell',
                    'type' => 'media--remote_parking_lot',
                    'attributes' => [
                        'name' => 'Kastell',
                        'field_opening_state' => 'Geschlossen',
                        'field_capacity' => 0,
                        'field_occupied_sites' => 0,
                        'field_timestamp' => '2026-11-29T11:58:00+00:00',
                    ],
                ],
                [
                    'id' => 'remote-bahnhof',
                    'type' => 'media--remote_parking_lot',
                    'attributes' => [
                        'name' => 'Bahnhof',
                        'field_capacity' => 100,
                        'field_occupied_sites' => 0,
                        'field_timestamp' => '2026-11-29T11:57:00+00:00',
                    ],
                ],
            ],
        ]),
    ]);

    artisan('parking-area:update')
        ->expectsOutput('Updating parking areas from API endpoint...')
        ->assertSuccessful();

    Saloon::assertSent(GetParkingLotsJsonApiRequest::class);
    Saloon::assertSentCount(1);
    Bus::assertNotDispatched(GenerateParkingAreaSnapshot::class);

    $area = ParkingArea::query()->where('name', 'Neumarkt')->sole();
    $history = ParkingAreaOccupancy::query()->where('parking_area_id', $area->id)->sole();

    expect(ParkingArea::query()->count())->toBe(3)
        ->and(ParkingAreaOccupancy::query()->count())->toBe(3)
        ->and($area->id)->toBe($existingArea->id)
        ->and($area->slug)->toBe('neumarkt')
        ->and($area->capacity)->toBe(3)
        ->and($area->occupied_sites)->toBe(1)
        ->and($area->current_opening_state)->toBe('open')
        ->and($area->location->getLatitude())->toBe(51.451)
        ->and($area->location->getLongitude())->toBe(6.627)
        ->and($area->updated_at->format('Y-m-d H:i:s'))->toBe('2026-11-29 11:59:00')
        ->and($history->occupancy_rate)->toBe('0.3333')
        ->and($history->capacity)->toBe(3)
        ->and($history->occupied_sites)->toBe(1)
        ->and($history->opening_state)->toBe('open')
        ->and($history->created_at->format('Y-m-d H:i:s'))->toBe('2026-11-29 12:00:00')
        ->and($history->updated_at->format('Y-m-d H:i:s'))->toBe('2026-11-29 11:59:00');

    $closedArea = ParkingArea::query()->where('name', 'Kastell')->sole();
    $closedHistory = ParkingAreaOccupancy::query()->where('parking_area_id', $closedArea->id)->sole();

    expect($closedArea->current_opening_state)->toBe('closed')
        ->and($closedArea->location)->toBeNull()
        ->and($closedHistory->occupancy_rate)->toBe('0.0000')
        ->and($closedHistory->opening_state)->toBe('closed')
        ->and(ParkingArea::query()->where('name', 'Bahnhof')->sole()->current_opening_state)->toBe('unknown');
});

it('updates current parking values but waits five minutes between history batches', function (int $secondsSinceLastBatch, int $expectedHistoryCount) {
    $area = ParkingArea::factory()->create(['name' => 'Neumarkt', 'capacity' => 100, 'occupied_sites' => 20]);
    $otherArea = ParkingArea::factory()->create();
    ParkingAreaOccupancy::factory()->create([
        'parking_area_id' => $otherArea->id,
        'created_at' => now()->subSeconds($secondsSinceLastBatch),
    ]);

    Saloon::fake([
        GetParkingLotsJsonApiRequest::class => MockResponse::make([
            'data' => [[
                'id' => 'remote-neumarkt',
                'attributes' => [
                    'name' => 'Neumarkt',
                    'field_opening_state' => 'open',
                    'field_capacity' => 100,
                    'field_occupied_sites' => 35,
                    'field_timestamp' => '2026-11-29T11:59:00+00:00',
                ],
            ]],
        ]),
    ]);

    artisan('parking-area:update')->assertSuccessful();

    expect($area->refresh()->occupied_sites)->toBe(35)
        ->and(ParkingAreaOccupancy::query()->count())->toBe($expectedHistoryCount)
        ->and(ParkingAreaOccupancy::query()->where('parking_area_id', $area->id)->count())->toBe($expectedHistoryCount - 1);

    Saloon::assertSentCount(1);
})->with([
    'before five minutes' => [299, 1],
    'exactly five minutes' => [300, 2],
]);

it('leaves stored parking data unchanged when the API request fails', function () {
    $area = ParkingArea::factory()->create(['name' => 'Neumarkt', 'capacity' => 100, 'occupied_sites' => 20]);

    Saloon::fake([
        GetParkingLotsJsonApiRequest::class => MockResponse::make(['errors' => [['title' => 'Unavailable']]], 503),
    ]);

    artisan('parking-area:update')
        ->expectsOutput('Failed to fetch parking lots from the API.')
        ->assertSuccessful();

    expect(ParkingArea::query()->count())->toBe(1)
        ->and($area->refresh()->occupied_sites)->toBe(20)
        ->and(ParkingAreaOccupancy::query()->count())->toBe(0);

    Saloon::assertSentCount(1);
});
