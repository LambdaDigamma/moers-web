<?php

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Fuel\Models\FuelReading;
use Modules\Fuel\Models\FuelStation;
use Modules\Fuel\Services\FuelPrices;
use Modules\Fuel\Services\MapToken;

function moersFuelResponse(): array
{
    $station = [
        'name' => 'Beispiel',
        'brand' => 'Test',
        'street' => 'Klever Straße',
        'postCode' => 47441,
        'houseNumber' => '61',
        'place' => 'Moers',
        'lat' => 51.4516,
        'lng' => 6.6261,
        'isOpen' => true,
        'e5' => 1.759,
        'e10' => 1.699,
        'diesel' => 1.629,
    ];
    $entries = [
        [],
        ['place' => 'Moers-Vennikel', 'lat' => 51.4035, 'lng' => 6.6293, 'e10' => 1.719, 'diesel' => false],
        ['isOpen' => false, 'e10' => 1.059],
        ['e10' => null, 'diesel' => 0],
        ['place' => 'Duisburg', 'lat' => 51.445, 'lng' => 6.713],
        ['place' => 'Moers', 'lat' => 51.428, 'lng' => 6.538],
    ];
    $stations = [];
    foreach ($entries as $i => $overrides) {
        $stations[] = ['id' => sprintf('a1000000-0000-4000-8000-%012d', $i)] + $overrides + $station;
    }
    $stations[] = $stations[0];

    return ['ok' => true, 'stations' => $stations];
}

beforeEach(function (): void {
    config([
        'services.tankerkoenig.key' => 'example-private-value',
        'services.tankerkoenig.mobile_api' => true,
        'services.tankerkoenig.scheduled' => false,
        'services.apple.maps_key' => null,
        'inertia.ssr.enabled' => false,
    ]);
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2027-01-02T14:00:00Z'));
    Http::preventStrayRequests();
});

it('serves the web view without exposing prices or history through the disabled mobile API', function (): void {
    config(['services.tankerkoenig.mobile_api' => false]);
    Http::fake(['creativecommons.tankerkoenig.de/*' => Http::response(moersFuelResponse())]);
    $id = moersFuelResponse()['stations'][0]['id'];

    $this->getJson('/api/v1/fuel')->assertNotFound();
    Http::assertNothingSent();
    $this->get('/spritpreise')->assertOk()->assertDontSee('example-private-value')
        ->assertInertia(fn (Assert $page) => $page->has('snapshot.stations', 4));
    $this->get("/spritpreise/{$id}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('station.id', $id));
    $this->getJson('/api/v1/fuel')->assertNotFound();
    $this->getJson("/api/v1/fuel/{$id}/history")->assertNotFound();
    Http::assertSentCount(1);
    expect(FuelReading::query()->exists())->toBeFalse();
});

it('opens shared links for all three grades from the same observation', function (): void {
    Http::fake(['creativecommons.tankerkoenig.de/*' => Http::response(moersFuelResponse())]);

    foreach (['diesel', 'e5', 'e10'] as $grade) {
        $this->get("/spritpreise?grade={$grade}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('initialGrade', $grade)->has('snapshot.stations', 4));
    }

    Http::assertSentCount(1);
});

it('limits the station set to Moers, counts each valid open price once and reuses a single regional call', function (): void {
    Http::fake(['creativecommons.tankerkoenig.de/*' => Http::response(moersFuelResponse())]);
    $this->getJson('/api/v1/fuel')
        ->assertSuccessful()->assertJsonCount(4, 'data.stations')
        ->assertJsonPath('data.stations.1.city', 'Moers-Vennikel')
        ->assertJsonPath('data.stations.1.diesel', null)
        ->assertJsonPath('data.stations.3.diesel', null)
        ->assertJsonPath('data.stations.2.is_open', false)
        ->assertJsonPath('data.averages.e10', 1709)
        ->assertJsonPath('data.counts.e10', 2)
        ->assertJsonPath('data.counts.diesel', 1)
        ->assertJsonPath('data.stale', false)
        ->assertDontSee('example-private-value');
    $this->get('/spritpreise?grade=diesel')->assertSuccessful()->assertInertia(fn (Assert $page) => $page
        ->component('fuel/index', false)->where('initialGrade', 'diesel')->has('snapshot.stations', 4)
        ->where('snapshot.averages.e10', 1709));
    $id = moersFuelResponse()['stations'][0]['id'];
    $this->get("/spritpreise/{$id}?grade=e10")->assertInertia(fn (Assert $page) => $page
        ->component('fuel/show', false)->where('station.id', $id)->where('series.points', []));
    $this->getJson("/api/v1/fuel/{$id}/history?grade=unknown")->assertUnprocessable();
    $this->getJson("/api/v1/fuel/{$id}/history?period=bogus")->assertUnprocessable();
    $this->getJson("/api/v1/fuel/{$id}/history")->assertSuccessful()->assertJsonPath('data.points', []);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && str_starts_with($request->url(), 'https://creativecommons.tankerkoenig.de/json/list.php?')
        && $request['type'] === 'all' && (float) $request['rad'] === 10.0 && $request['apikey'] === 'example-private-value');
    expect(FuelReading::query()->count())->toBe(0);
});

it('keeps stations at the city boundary and ignores malformed fields without losing valid prices', function (): void {
    $station = moersFuelResponse()['stations'][0];
    Http::fake(['*' => Http::response(['ok' => true, 'stations' => [
        null,
        ['id' => 'invalid'] + $station,
        ['isOpen' => 'false'] + $station,
        [
            'lat' => 51.522973,
            'lng' => 6.601178,
            'name' => [],
            'postCode' => [],
            'street' => null,
            'e5' => ['unknown'],
        ] + $station,
    ]])]);

    $this->getJson('/api/v1/fuel')->assertOk()
        ->assertJsonCount(1, 'data.stations')
        ->assertJsonPath('data.stations.0.name', 'Test')
        ->assertJsonPath('data.stations.0.post_code', '')
        ->assertJsonPath('data.averages.e5', null)
        ->assertJsonPath('data.averages.e10', 1699);
    Http::assertSentCount(1);
});

it('never loads prices for a prefetch, missing key or disabled scheduler', function (): void {
    Http::fake();
    $this->getJson('/api/v1/fuel', ['Purpose' => 'prefetch'])->assertJsonCount(0, 'data.stations');
    $this->artisan('fuel:refresh')->assertFailed();
    config(['services.tankerkoenig.key' => '']);
    $this->getJson('/api/v1/fuel')->assertJsonPath('data.averages.e5', null)->assertJsonPath('data.stale', true);
    Http::assertNothingSent();
});

it('keeps the previous timestamp on failure, redacts the exception and enforces the request limit', function (): void {
    Http::fakeSequence()->push(moersFuelResponse())->push(['ok' => false, 'message' => 'example-private-value'])->push(moersFuelResponse());
    Log::spy();
    $prices = app(FuelPrices::class);
    $first = $prices->current();
    $this->travel(5)->minutes();
    expect($prices->current())->toMatchArray(['stale' => true, 'observed_at' => $first['observed_at']]);
    $this->travel(59)->seconds();
    expect($prices->current()['stations'])->toBe($first['stations']);
    Http::assertSentCount(2);
    $this->travel(2)->seconds();
    expect($prices->current()['stale'])->toBeFalse();
    Http::assertSentCount(3);
    Log::shouldHaveReceived('warning')->with('Spritpreise konnten nicht abgerufen werden.', ['status' => 200])->once();
});

it('does not persist any observations on a connection failure', function (): void {
    config(['services.tankerkoenig.scheduled' => true]);
    Http::fake(['*' => Http::failedConnection()]);
    $this->artisan('fuel:refresh')->expectsOutputToContain('nicht erreichbar')->assertFailed();
    expect(FuelReading::query()->count())->toBe(0);
});

it('pauses blocked keys until explicit resumption', function (): void {
    config(['services.tankerkoenig.scheduled' => true]);
    Http::fakeSequence()->push(['ok' => false, 'message' => 'Key gesperrt'])->push(moersFuelResponse());
    $this->artisan('fuel:refresh')->assertFailed();
    $this->travel(10)->minutes();
    $this->artisan('fuel:refresh')->assertFailed();
    Http::assertSentCount(1);
    $this->artisan('fuel:refresh --resume')->assertSuccessful();
    expect(FuelReading::query()->count())->toBe(4);
});

it('allows the operator to resume on-demand access without enabling storage', function (): void {
    Http::fakeSequence()->pushStatus(403)->push(moersFuelResponse());
    $this->getJson('/api/v1/fuel')->assertJsonCount(0, 'data.stations');
    $this->travel(6)->minutes();
    $this->getJson('/api/v1/fuel')->assertJsonCount(0, 'data.stations');
    $this->artisan('fuel:refresh --resume')->assertSuccessful();
    Http::assertSentCount(1);
    $this->getJson('/api/v1/fuel')->assertJsonCount(4, 'data.stations');
    expect(FuelReading::query()->count())->toBe(0);
});

it('retains the last good measurement on error and resumes with the same station after a rename', function (): void {
    config(['services.tankerkoenig.scheduled' => true]);
    $renamed = moersFuelResponse();
    $renamed['stations'][1]['name'] = 'Neuer Name';
    Http::fakeSequence()->push(moersFuelResponse())->pushStatus(429)->push($renamed);
    $this->artisan('fuel:refresh')->assertSuccessful();
    $last = app(FuelPrices::class)->current()['observed_at'];
    $this->travel(5)->minutes();
    $this->artisan('fuel:refresh')->assertFailed();
    $this->getJson('/api/v1/fuel')->assertJsonPath('data.stale', true)->assertJsonPath('data.observed_at', $last);
    $this->travel(5)->minutes();
    $this->artisan('fuel:refresh')->assertSuccessful();
    $station = FuelStation::query()->findOrFail($renamed['stations'][1]['id']);
    expect($station->name)->toBe('Neuer Name')->and($station->readings()->count())->toBe(2);
    $this->getJson("/api/v1/fuel/{$station->id}/history")->assertJsonPath('data.points.1.gap_before', true);
    Http::assertSentCount(3);
});

it('samples all stations on schedule without extra frontend calls and survives a cache flush', function (): void {
    config(['services.tankerkoenig.scheduled' => true]);
    Http::fake(['*' => Http::response(moersFuelResponse())]);
    $this->getJson('/api/v1/fuel')->assertJsonCount(0, 'data.stations');
    Http::assertNothingSent();
    for ($tick = 0; $tick < 12; $tick++) {
        $this->artisan('fuel:refresh')->assertSuccessful();
        $this->travel(5)->minutes();
    }
    expect(FuelReading::query()->count())->toBe(48)
        ->and(FuelStation::query()->count())->toBe(4);
    Cache::flush();
    $this->getJson('/api/v1/fuel')->assertJsonPath('data.averages.e10', 1709)
        ->assertJsonPath('data.stale', true)->assertJsonCount(4, 'data.stations');
    Http::assertSentCount(12);
});

it('handles missing map credentials independently from the price comparison', function (): void {
    config(['services.apple.maps_web_token' => null]);
    expect(app(MapToken::class)->forWeb())->toBeNull();
    config(['services.apple.maps_web_token' => 'restricted-example-token']);
    expect(app(MapToken::class)->forWeb())->toBe('restricted-example-token');
});
