<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Parking\Models\ParkingArea;

use function Pest\Laravel\getJson;
use function Pest\Laravel\travelTo;

it('gets parking lots', function () {

    getJson('/api/v1/parking-areas')
        ->assertOk();

});

it('describes the city parking system as the source of every parking endpoint', function (string $uri) {
    travelTo(Carbon::parse('2026-12-09 14:00:00'));
    $openArea = ParkingArea::factory()->open()->create(['updated_at' => Carbon::parse('2026-09-30 10:59:43')]);
    ParkingArea::factory()->closed()->create(['updated_at' => Carbon::parse('2026-10-23 05:10:26')]);

    getJson(str_replace('{parkingArea}', (string) $openArea->id, $uri), ['Accept-Language' => 'de'])
        ->assertOk()
        ->assertJsonPath('source', [
            'id' => 'moers-parkleitsystem',
            'name' => 'Parkleitsystem der Stadt Moers',
            'url' => 'https://www.moers.de/rathaus-politik/rathaus/dienstleistungen/parkleitsystem',
            'contact' => [
                'name' => 'Fachdienst Straßen- und Verkehrsplanung der Stadt Moers',
                'email' => 'Verkehrsplanung@Moers.de',
                'phone' => '+49 2841 201-942',
            ],
            'updated_at' => '2026-10-23T05:10:26+00:00',
            'outdated_after_seconds' => 6 * 60 * 60,
            'status' => 'outdated',
            'notice' => [
                'severity' => 'warning',
                'title' => 'Keine aktuellen Parkdaten',
                'message' => 'Das Parkleitsystem der Stadt Moers liefert seit dem 23. Oktober 2026 um 07:10 Uhr keine aktuellen Belegungsdaten. Die Daten kommen direkt von der Stadt, deshalb kann nur sie den Fehler beheben.',
            ],
        ]);
})->with([
    'index' => '/api/v1/parking-areas',
    'show' => '/api/v1/parking-areas/{parkingArea}',
    'dashboard' => '/api/v1/parking/dashboard',
]);

it('writes the parking notice in the requested language', function () {
    travelTo(Carbon::parse('2026-12-09 14:00:00'));
    ParkingArea::factory()->create(['updated_at' => Carbon::parse('2026-10-23 05:10:26')]);

    getJson('/api/v1/parking-areas', ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertHeader('Content-Language', 'en')
        ->assertJsonPath('source.notice.title', 'No current parking data')
        ->assertJsonPath('source.notice.message', 'The parking guidance system of the city of Moers has not delivered current occupancy since October 23, 2026 at 7:10 AM. The data comes straight from the city, so only the city can fix this.');
});

it('has no parking notice while the city reports or before its first report', function () {
    getJson('/api/v1/parking-areas')
        ->assertOk()
        ->assertJsonPath('source.status', 'pending')
        ->assertJsonPath('source.updated_at', null)
        ->assertJsonPath('source.notice', null);

    ParkingArea::factory()->create(['updated_at' => now()->subHours(5)]);
    Cache::flush();

    getJson('/api/v1/parking-areas')
        ->assertOk()
        ->assertJsonPath('source.status', 'ok')
        ->assertJsonPath('source.notice', null);
});

it('marks the parking data as outdated once no area has reported for six hours', function () {
    $this->freezeSecond();
    ParkingArea::factory()->create(['updated_at' => now()->subHours(7)]);
    ParkingArea::factory()->create(['updated_at' => now()->subDays(40)]);

    $this->get(route('parking-areas.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('parking/index')
            ->where('source.status', 'outdated')
            ->where('source.updated_at', now()->subHours(7)->toIso8601String()));
});

it('keeps the parking data current while any area reported recently', function () {
    ParkingArea::factory()->create(['updated_at' => now()->subDays(40)]);
    ParkingArea::factory()->create(['updated_at' => now()->subHours(5)]);

    $this->get(route('parking-areas.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->where('source.status', 'ok')->where('source.notice', null));
});
