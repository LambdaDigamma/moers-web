<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Fuel\Models\FuelReading;
use Modules\Fuel\Models\FuelStation;
use Modules\Fuel\Services\FuelHistory;

beforeEach(function (): void {
    $this->base = sys_get_temp_dir().'/moers-fuel-'.Str::uuid();
    $this->id = 'a1000000-0000-4000-8000-000000000001';
    $this->outside = 'a1000000-0000-4000-8000-000000000002';
    $this->unknown = 'a1000000-0000-4000-8000-000000000003';
    $this->header = "date,station_uuid,diesel,e5,e10,dieselchange,e5change,e10change\n";
    $this->travelTo(CarbonImmutable::parse('2027-01-21 13:15:00Z'));
    foreach (['stations', 'prices'] as $directory) {
        File::ensureDirectoryExists("{$this->base}/{$directory}/2026/12");
    }
    foreach (['2026-12-29', '2026-12-30', '2026-12-31'] as $day) {
        File::put("{$this->base}/stations/2026/12/{$day}-stations.csv",
            "uuid,name,brand,street,house_number,post_code,city,latitude,longitude\n".
            "{$this->id},Alte Station,Beispiel,Klever Straße,1,47441,Moers,51.4516,6.6261\n".
            "{$this->outside},Andere Station,Test,Straße,5,47119,Duisburg,51.445,6.713\n");
    }
    $this->first = "{$this->base}/prices/2026/12/2026-12-29-prices.csv";
    $this->second = "{$this->base}/prices/2026/12/2026-12-30-prices.csv";
    $this->third = "{$this->base}/prices/2026/12/2026-12-31-prices.csv";
    File::put($this->first, $this->header.
        "2026-12-29 12:45:00+01,{$this->id},1.569,1.779,1.719,2,1,1\n".
        "2026-12-29 12:00:00+01,{$this->id},1.569,1.759,1.699,1,1,1\n".
        "2026-12-29 12:00:00+01,{$this->outside},1.569,1.759,1.699,1,1,1\n".
        "2026-12-29 13:00:00+01,{$this->unknown},1.569,1.759,1.699,1,1,1\n");
});

afterEach(function (): void {
    File::deleteDirectory($this->base);
});

it('imports only Moers in time order, reports unassigned IDs and keeps the latest live name and price', function (): void {
    $station = FuelStation::factory()->create(['id' => $this->id, 'name' => 'Neue Station']);
    FuelReading::factory()->for($station, 'station')->create(['e10' => 1809]);
    config(['services.tankerkoenig.scheduled' => true, 'services.tankerkoenig.mobile_api' => true]);
    $this->artisan('fuel:import', ['directory' => $this->base])
        ->expectsOutputToContain('1 unbekannte Stations-IDs')
        ->expectsOutputToContain('Archivstand 2026-12-29 bis 2026-12-29')->assertSuccessful();
    expect(FuelStation::query()->count())->toBe(1)
        ->and($station->refresh()->name)->toBe('Neue Station');
    $archive = FuelReading::query()->where('source', 'archive')->orderBy('observed_at')->get();
    expect($archive)->toHaveCount(2)
        ->and($archive[0]->observed_at->utc()->toDateTimeString())->toBe('2026-12-29 11:00:00')
        ->and($archive[0]->valid_until->equalTo($archive[1]->observed_at))->toBeTrue()
        ->and($archive[1]->diesel)->toBeNull()
        ->and($archive[1]->e10)->toBe(1719);
    $this->getJson('/api/v1/fuel')->assertJsonPath('data.stations.0.e10', 1809);
    $this->artisan('fuel:import', ['directory' => $this->base])->expectsOutputToContain('1 bereits vorhanden')->assertSuccessful();
    $this->artisan('fuel:import', ['directory' => $this->base, '--rebuild' => true])->assertSuccessful();
    expect(FuelReading::query()->count())->toBe(3)
        ->and(DB::table('fuel_import_days')->count())->toBe(1);
});

it('resumes after a missing day and carries forward prices only across contiguous days', function (): void {
    File::put($this->third, $this->header."2026-12-31 16:00:00+01,{$this->id},1.69,1.77,1.71,1,1,1\n");
    $this->artisan('fuel:import', ['directory' => $this->base])
        ->expectsOutputToContain('2026-12-30 fehlt')->assertFailed();
    expect(FuelReading::query()->count())->toBe(3);
    File::put($this->second, $this->header."2026-12-30 12:00:00+01,{$this->id},1.65,1.79,1.73,3,1,1\n");
    $this->artisan('fuel:import', ['directory' => $this->base])
        ->expectsOutputToContain('2 bereits vorhanden')->assertSuccessful();
    expect(FuelReading::query()->orderBy('observed_at')->pluck('e10')->all())->toBe([1699, 1719, 1719, 1730, 1710]);
    $this->artisan('fuel:import', ['directory' => $this->base, '--from' => '2026-12-31', '--rebuild' => true])->assertSuccessful();
    expect(FuelReading::query()->orderBy('observed_at')->pluck('e10')->all())->toBe([1699, 1719, 1719, 1730, 1730, 1710]);
    $series = app(FuelHistory::class)->series($this->id, 'e10', 'all');
    expect($series['points'])->toHaveCount(1)
        ->and($series['archived'])->toBeTrue();
});

it('does not replace a completed day with an invalid file', function (string $input): void {
    $this->artisan('fuel:import', ['directory' => $this->base])->assertSuccessful();
    File::put($this->first, $this->header.str_replace('STATION', $this->id, $input));
    $this->artisan('fuel:import', ['directory' => $this->base, '--rebuild' => true])->assertFailed();
    expect(FuelReading::query()->count())->toBe(2)
        ->and(DB::table('fuel_import_days')->count())->toBe(1);
})->with([
    '',
    '2026-12-30 12:15:00+01,STATION,1.56,1.75,1.69,1,1,1',
    '2026-12-29 12:15:00+01,STATION,1.56,1.75,unknown,1,1,1',
]);

it('rejects invalid date ranges and unknown archive formats', function (): void {
    $this->artisan('fuel:import', ['directory' => $this->base, '--from' => '2026-12-30', '--to' => '2026-12-29'])->assertExitCode(2);
    File::put($this->first, "timestamp,station,price\n");
    $this->artisan('fuel:import', ['directory' => $this->base])->expectsOutputToContain('CSV-Spalten')->assertFailed();
    expect(DB::table('fuel_import_days')->count())->toBe(0);
});
