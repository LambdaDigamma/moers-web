<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Modules\Fuel\Models\FuelReading;
use Modules\Fuel\Models\FuelStation;
use Modules\Fuel\Services\FuelHistory;

beforeEach(function (): void {
    config(['services.tankerkoenig.mobile_api' => true]);
    $this->travelTo(CarbonImmutable::parse('2027-03-08 12:00', 'Europe/Berlin'));
    Http::preventStrayRequests();
    $this->station = FuelStation::factory()->create();
    $this->history = app(FuelHistory::class);
});

function fuelInterval(FuelStation $station, string $date, int $minutes, ?int $price, string $source = 'archive', bool $open = true): void
{
    $at = CarbonImmutable::parse($date, 'Europe/Berlin')->utc();
    FuelReading::factory()->for($station, 'station')->create([
        'observed_at' => $at,
        'valid_until' => $at->addMinutes($minutes),
        'source' => $source,
        'is_open' => $source === 'archive' ? null : $open,
        'e10' => $price,
    ]);
}

it('weights time, not changes, and prefers the archive only for the minutes it covers', function (): void {
    fuelInterval($this->station, '2027-03-08 09:00', 45, 1699);
    fuelInterval($this->station, '2027-03-08 09:45', 15, 1739);
    fuelInterval($this->station, '2027-03-08 09:00', 5, 2199, 'live');
    fuelInterval($this->station, '2027-03-08 10:00', 5, 1799, 'live');
    fuelInterval($this->station, '2027-03-08 10:03', 2, 1699);
    fuelInterval($this->station, '2027-03-08 11:00', 5, 1000, 'live', false);
    fuelInterval(FuelStation::factory()->create(), '2027-03-08 09:00', 60, 1999);

    $this->getJson("/api/v1/fuel/{$this->station->id}/history?grade=e10&period=7d")
        ->assertOk()->assertJsonCount(2, 'data.points')
        ->assertJsonPath('data.archived', true)
        ->assertJsonPath('data.resolution', 'hour')
        ->assertJsonPath('data.points.0.price', 1709)
        ->assertJsonPath('data.points.1.price', 1759)
        ->assertJsonPath('data.points.1.gap_before', false);
    Http::assertNothingSent();
});

it('leaves gaps for failed readings and missing prices and clips overlapping observations', function (): void {
    fuelInterval($this->station, '2027-03-08 09:00', 5, 1619, 'live');
    fuelInterval($this->station, '2027-03-08 09:04', 5, 1629, 'live');
    fuelInterval($this->station, '2027-03-08 09:09', 5, null, 'live');
    fuelInterval($this->station, '2027-03-08 09:20', 5, 1639, 'live');
    $samples = $this->history->series($this->station->id, 'e10', '24h');
    expect($samples['resolution'])->toBe('sample')
        ->and($samples['archived'])->toBeFalse()
        ->and(array_column($samples['points'], 'price'))->toBe([1619, 1629, 1639])
        ->and(array_column($samples['points'], 'gap_before'))->toBe([false, false, true]);
    $hours = $this->history->series($this->station->id, 'e10', '7d');
    expect($hours['points'][0]['price'])->toBe(1630);
});

it('uses only the most recent overlapping observation at the start of a period', function (): void {
    fuelInterval($this->station, '2027-03-07 11:56', 5, 1599, 'live');
    fuelInterval($this->station, '2027-03-07 11:59', 5, 1699, 'live');
    $series = $this->history->series($this->station->id, 'e10', '24h');

    expect($series['points'])->toBe([[
        'at' => CarbonImmutable::parse('2027-03-07 12:00', 'Europe/Berlin')->timestamp,
        'price' => 1699,
        'gap_before' => false,
    ]]);
});

it('groups on Berlin dates across daylight saving changes', function (string $start, string $now, int $hours): void {
    $this->travelTo(CarbonImmutable::parse($now, 'Europe/Berlin'));
    fuelInterval($this->station, $start, $hours * 60, 1599);
    $hourly = $this->history->series($this->station->id, 'e10', '7d');
    $daily = $this->history->series($this->station->id, 'e10', '30d');
    expect($hourly['points'])->toHaveCount($hours)
        ->and($daily['points'])->toHaveCount(1)
        ->and($daily['points'][0]['at'])->toBe(CarbonImmutable::parse($start, 'Europe/Berlin')->timestamp);
})->with([
    ['2027-03-28 00:00', '2027-03-29 12:00', 23],
    ['2027-10-31 00:00', '2027-11-01 12:00', 25],
]);

it('keeps the full historical series and excludes the old price regime from current tips', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Europe/Berlin'));
    foreach (['2014-06-08', '2026-12-07', '2026-12-14', '2026-12-21', '2026-12-28'] as $date) {
        fuelInterval($this->station, $date.' 08:00', 60, 1299);
    }
    foreach (['2027-01-04', '2027-01-11', '2027-01-18'] as $date) {
        fuelInterval($this->station, $date.' 08:00', 60, 1699);
    }
    expect($this->history->series($this->station->id, 'e10', 'all')['points'])->toHaveCount(3)
        ->and($this->history->series($this->station->id, 'e10', '1y')['points'])->toHaveCount(7)
        ->and($this->history->tips()['grades']['e10'])->toBe([]);
});

it('compares the last eight complete weeks with equal weights per station, then per week', function (): void {
    $second = FuelStation::factory()->create();
    $monday = CarbonImmutable::parse('2027-03-08', 'Europe/Berlin');
    for ($i = 1; $i <= 8; $i++) {
        $date = $monday->subWeeks($i)->toDateString();
        fuelInterval($this->station, $date.' 18:00', 45, 1699);
        fuelInterval($this->station, $date.' 18:45', 15, 1739);
        if ($i <= 4) {
            fuelInterval($second, $date.' 18:00', 45, 1749);
        }
        fuelInterval($this->station, $date.' 19:00', 60, 1739);
        fuelInterval($this->station, $date.' 20:00', 44, 1299);
    }
    fuelInterval($this->station, '2027-01-04 18:00', 60, 2500);
    fuelInterval($this->station, '2027-03-08 09:00', 60, 1100);
    $tips = $this->history->tips();
    $this->getJson('/api/v1/fuel', ['Purpose' => 'prefetch'])->assertOk()
        ->assertJsonPath('data.tips.archived', true)
        ->assertJsonPath('data.tips.grades.e10.0.price', 1719)
        ->assertJsonPath('source.license', 'CC BY 4.0 / CC BY-NC-SA 4.0');
    expect($tips['from'])->toBe('2027-01-11')
        ->and($tips['to'])->toBe('2027-03-07')
        ->and($tips['grades']['e10'])->toBe([
            ['weekday' => 1, 'hour' => 18, 'price' => 1719, 'weeks' => 8],
        ]);
});

it('does not make a station lookup at the provider for unknown history', function (): void {
    $this->getJson('/api/v1/fuel/12345678-1000-4000-8000-012345678900/history')->assertNotFound();
    Http::assertNothingSent();
});
