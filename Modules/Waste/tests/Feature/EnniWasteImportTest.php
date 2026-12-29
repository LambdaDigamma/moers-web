<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Models\Organisation;
use Modules\Waste\Models\RubbishScheduleItem;
use Modules\Waste\Models\RubbishStreet;
use Modules\Waste\Providers\WasteServiceProvider;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-29 12:00:00', 'UTC'));
    $this->source = 'https://abfallkalender.enni.de/opendata/example/';
    config(['waste.enni_url' => $this->source, 'waste.enni_url_file' => null]);
    Http::preventStrayRequests();

    $this->files = [
        'strassenverzeichnis.csv' => "\xEF\xBB\xBF".<<<'CSV'
strasse_id,strasse,zusatz,plz,jahre
225,Donaustraße,,47443,"2026,2027"
763,Rheinberger Straße,"103-367,104-310",47445,2026
1054,Rheinberger Straße,"103-367,106-310",47445,2027
CSV,
    ];

    foreach ([2026 => 763, 2027 => 1054] as $year => $other) {
        $addition = $year === 2026 ? '103-367,104-310' : '103-367,106-310';
        $paper = $year === 2026 ? 1 : 2;
        $date = $year === 2026 ? '2026-12-31' : '2027-01-07';
        $second = $year === 2026 ? '2026-12-30' : '2027-01-06';
        $this->files["strassen-{$year}.csv"] = <<<CSV
strasse_id,strasse,zusatz,plz,bezirk_restabfall,bezirk_papiertonne,bezirk_gelber_sack,bezirk_biotonne,bezirk_gruenschnitt
225,Donaustraße,,47443,10,{$paper},5,6,9
{$other},Rheinberger Straße,"{$addition}",47445,10,1,5,6,9
CSV;
        $this->files["termine-{$year}.csv"] = <<<CSV
datum,wochentag,abfallart,bezeichnung,bezirk,bemerkung
{$date},Donnerstag,biotonne,Biotonne,6,
{$date},Donnerstag,gruenschnitt,Grünschnitt,9,
{$date},Donnerstag,papiertonne,Papier,1,
{$second},Mittwoch,gelber_sack,"Gelber Sack",5,
{$second},Mittwoch,restabfall,Restabfall,10,
CSV;
        if ($year === 2027) {
            $this->files["termine-{$year}.csv"] .= "\n{$second},Mittwoch,papiertonne,Papier,2,";
        }

        $checks = ['strasse_id,strasse,zusatz,plz,datum,wochentag,abfallart,bezeichnung'];
        foreach ([225 => 'Donaustraße,', $other => 'Rheinberger Straße,"'.$addition.'"'] as $id => $label) {
            $prefix = "{$id},{$label},47445,";
            $checks[] = $prefix.$second.',Mittwoch,restabfall,Restabfall';
            $checks[] = $prefix.$second.',Mittwoch,gelber_sack,Gelber Sack';
            $checks[] = $prefix.($year === 2027 && $id === 225 ? $second.',Mittwoch' : $date.',Donnerstag').',papiertonne,Papier';
            $checks[] = $prefix.$date.',Donnerstag,biotonne,Biotonne';
            $checks[] = $prefix.$date.',Donnerstag,gruenschnitt,Grünschnitt';
        }
        $this->files["termine-nach-strasse-{$year}.csv"] = implode("\r\n", $checks)."\r\n";
    }

    Http::fake(function (Request $request) {
        $base = $this->source;
        expect($request->url())->toStartWith($base);

        $file = substr($request->url(), strlen($base));

        return isset($this->files[$file])
            ? Http::response($this->files[$file], 200, ['Content-Type' => 'text/csv'])
            : Http::response('Not found', 404);
    });
});

it('imports annual routes under stable public IDs and preserves all three pickup formats', function (): void {
    $this->artisan('waste:import-enni')->assertSuccessful();

    expect(RubbishStreet::count())->toBe(3)
        ->and(RubbishScheduleItem::count())->toBe(4)
        ->and(RubbishStreet::ownedBy(Organisation::city())->count())->toBe(3);

    $current = $this->getJson('/api/v2/rubbish/streets')->assertOk()->json();
    expect(array_column($current, 'id'))->toBe([225, 763])
        ->and($current[0]['paper_tour'])->toBe(1)
        ->and($current[0]['street_addition'])->toBeNull()
        ->and($current[1]['street_addition'])->toBe('103-367,104-310')
        ->and($current[0])->not->toHaveKeys(['annual_tours', 'organisation_id']);

    $all = $this->getJson('/api/v1/rubbish/streets?all=true')->assertOk()->json('data');
    expect(array_column($all, 'id'))->toBe([225, 763, 1054]);
    $this->getJson('/api/v2/rubbish/streets?all=true')->assertExactJson($all);

    $pickups = [
        ['date' => '2026-12-30', 'type' => 'residual'],
        ['date' => '2026-12-30', 'type' => 'plastic'],
        ['date' => '2026-12-31', 'type' => 'organic'],
        ['date' => '2026-12-31', 'type' => 'paper'],
        ['date' => '2026-12-31', 'type' => 'cuttings'],
        ['date' => '2027-01-06', 'type' => 'residual'],
        ['date' => '2027-01-06', 'type' => 'paper'],
        ['date' => '2027-01-06', 'type' => 'plastic'],
        ['date' => '2027-01-07', 'type' => 'organic'],
        ['date' => '2027-01-07', 'type' => 'cuttings'],
    ];
    $this->getJson('/api/v1/rubbish/streets/225/pickups')->assertExactJson(['data' => $pickups]);
    $this->getJson('/api/v2/rubbish/streets/225/pickups')->assertExactJson($pickups);
    $this->get('/abfallkalender/225')->assertInertia(fn (Assert $page) => $page
        ->has('pickupGroups', 4)
        ->where('pickupGroups.2.items', array_slice($pickups, 5, 3)));

    $this->travelTo(Carbon::parse('2026-12-31 22:59:59', 'UTC'));
    $this->getJson('/api/v2/rubbish/streets/763/pickups')->assertJsonCount(3);
    $this->travelTo(Carbon::parse('2026-12-31 23:00:00', 'UTC'));
    $new = $this->getJson('/api/v1/rubbish/streets')->assertOk()->json('data');
    expect(array_column($new, 'id'))->toBe([225, 1054])
        ->and($new[0]['year'])->toBe(2027)
        ->and($new[0]['paper_tour'])->toBe(2);
    $this->getJson('/api/v2/rubbish/streets?all=true')->assertJsonPath('0.year', 2027);
    $this->getJson('/api/v2/rubbish/streets/763/pickups')->assertExactJson([]);
    $this->getJson('/api/v2/rubbish/streets/1054/pickups')->assertJsonCount(5);
    $this->getJson('/api/v2/rubbish/streets/225/pickups')->assertExactJson(array_slice($pickups, 5));
});

it('previews without writes and replaces only the supplied calendar years on repeat imports', function (): void {
    $city = Organisation::city();
    $old = RubbishStreet::factory()->for($city, 'organisation')->create(['id' => 999, 'year' => 2026]);
    $past = RubbishScheduleItem::factory()->create(['date' => '2025-07-14']);
    $removed = RubbishScheduleItem::factory()->create(['date' => '2027-01-05']);
    $other = RubbishStreet::factory()->create(['id' => 1000, 'year' => 2026]);
    $this->artisan('waste:import-enni --dry-run')->assertSuccessful();
    expect(RubbishStreet::count())->toBe(2)
        ->and(RubbishScheduleItem::count())->toBe(2)
        ->and($old->fresh())->not->toBeNull();
    $this->artisan('waste:import-enni')->assertSuccessful();
    expect($old->fresh())->toBeNull()
        ->and($removed->fresh())->toBeNull()
        ->and($other->fresh())->not->toBeNull()
        ->and($past->fresh())->not->toBeNull();

    $first = $this->getJson('/api/v2/rubbish/streets?all=true')->json();
    $this->travel(2)->hours();
    $this->artisan('waste:import-enni')->assertSuccessful();
    $this->getJson('/api/v2/rubbish/streets?all=true')->assertExactJson($first);
    expect(RubbishStreet::count())->toBe(4)
        ->and(RubbishScheduleItem::count())->toBe(5);

    $this->files['termine-2027.csv'] = str_replace('2027-01-06', '2027-01-13', $this->files['termine-2027.csv']);
    $this->files['termine-nach-strasse-2027.csv'] = str_replace('2027-01-06', '2027-01-13', $this->files['termine-nach-strasse-2027.csv']);
    $this->artisan('waste:import-enni')->assertSuccessful();
    $this->getJson('/api/v2/rubbish/streets/225/pickups')
        ->assertJsonMissing(['date' => '2027-01-06'])
        ->assertJsonFragment(['date' => '2027-01-13', 'type' => 'paper']);
});

it('leaves the previous snapshot intact on incomplete or inconsistent input', function (string $file, string $bad, string $replacement): void {
    $street = RubbishStreet::factory()->for(Organisation::city(), 'organisation')->create(['id' => 225, 'name' => 'Before']);
    $date = RubbishScheduleItem::factory()->create(['date' => '2026-12-30']);
    if ($bad === 'missing') {
        unset($this->files[$file]);
    } else {
        expect($this->files[$file])->toContain($bad);
        $this->files[$file] = str_replace($bad, $replacement, $this->files[$file]);
    }
    $this->artisan('waste:import-enni')->assertFailed();
    expect($street->fresh()->name)->toBe('Before')
        ->and($date->fresh())->not->toBeNull()
        ->and(RubbishStreet::count())->toBe(1)
        ->and(RubbishScheduleItem::count())->toBe(1);
})->with([
    'missing file' => ['termine-2027.csv', 'missing', ''],
    'unrecognised column' => ['strassen-2026.csv', 'bezirk_biotonne', 'not_a_tour'],
    'duplicate ID' => ['strassenverzeichnis.csv', '763,Rheinberger', '225,Rheinberger'],
    'wrong section' => ['strassen-2027.csv', '103-367,106-310', '103-367,104-310'],
    'absent year' => ['strassenverzeichnis.csv', '2026,2027', '2026'],
    'bad tour' => ['strassen-2027.csv', ',10,2,5,6,9', ',10,2,5,6,-1'],
    'unsupported type' => ['termine-2027.csv', 'biotonne', 'special'],
    'unknown district' => ['termine-2027.csv', 'Grünschnitt,9', 'Grünschnitt,55'],
    'impossible date' => ['termine-2027.csv', '2027-01-06', '2027-02-30'],
    'wrong year' => ['termine-2027.csv', '2027-01-06', '2026-01-06'],
    'duplicate' => ['termine-2027.csv', 'biotonne,Biotonne,6,', "biotonne,Biotonne,6,\n2027-01-07,Donnerstag,biotonne,Biotonne,6,"],
    'incomplete per-street data' => ['termine-nach-strasse-2027.csv', '225,Donaustraße,,47445,2027-01-06', '1054,Donaustraße,,47445,2027-01-06'],
]);

it('refuses to take over a street owned by another organisation', function (): void {
    $other = RubbishStreet::factory()->create(['id' => 225, 'name' => 'Another town']);
    $this->artisan('waste:import-enni')->assertFailed();

    expect($other->fresh()->name)->toBe('Another town')
        ->and(RubbishScheduleItem::count())->toBe(0);
});

it('rolls back both tables when saving a collection day fails after updating streets', function (): void {
    $old = RubbishStreet::factory()->for(Organisation::city(), 'organisation')->create(['id' => 999, 'year' => 2026]);
    $date = RubbishScheduleItem::factory()->create(['date' => '2026-12-30']);
    DB::listen(function (QueryExecuted $query): void {
        if (str_starts_with($query->sql, 'insert into') && str_contains($query->sql, 'rubbish_schedule_items')) {
            throw new RuntimeException('Calendar write failed');
        }
    });

    $this->artisan('waste:import-enni')->expectsOutputToContain('Calendar write failed')->assertFailed();
    expect($old->fresh())->not->toBeNull()
        ->and($date->fresh())->not->toBeNull()
        ->and(RubbishStreet::count())->toBe(1)
        ->and(RubbishScheduleItem::count())->toBe(1);
});

it('keeps the existing empty and numeric all query parameters used by the apps', function (): void {
    $this->artisan('waste:import-enni')->assertSuccessful();
    $streets = $this->getJson('/api/v2/rubbish/streets?all=true')->assertOk()->json();
    // The test validator rejects the empty query value that Android still sends.
    $this->withoutOpenApiValidation();
    $this->getJson('/api/v1/rubbish/streets?all')->assertExactJson(['data' => $streets]);
    $this->getJson('/api/v2/rubbish/streets?all=1')->assertExactJson($streets);
});

it('credits ENNI without adding fields to the app payloads', function (string $path): void {
    $this->artisan('waste:import-enni')->assertSuccessful();
    $response = $this->getJson('/api/'.$path)->assertOk();
    $links = implode(', ', $response->headers->all('link'));
    expect($links)->toContain('ENNI, abfallkalender.enni.de', 'https://www.govdata.de/dl-de/by-2-0', 'rel="license"');
})->with([
    'v1/rubbish/streets',
    'v1/rubbish/streets/225/pickups',
    'v2/rubbish/streets',
    'v2/rubbish/streets/225/pickups',
]);

it('does not make requests until the ENNI URL is configured', function (): void {
    config(['waste.enni_url' => null]);
    $this->artisan('waste:import-enni')->expectsOutputToContain('ENNI_WASTE_URL')->assertFailed();
    Http::assertNothingSent();
});

it('schedules one weekly import in Berlin only when a source is set', function (?string $url, ?string $file): void {
    config(['waste.enni_url' => $url, 'waste.enni_url_file' => $file]);
    app()->instance(Schedule::class, new Schedule);
    (new WasteServiceProvider(app()))->boot();

    $imports = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event): bool => str_ends_with($event->command ?? '', ' waste:import-enni'));
    if ($url === null && $file === null) {
        expect($imports)->toBeEmpty();

        return;
    }

    expect($imports)->toHaveCount(1);
    $import = $imports->sole();
    expect($import->withoutOverlapping)->toBeTrue();
    foreach (['2027-01-04 02:30:00', '2027-07-05 01:30:00'] as $monday) {
        $this->travelTo(Carbon::parse($monday, 'UTC'));
        expect($import->isDue(app()))->toBeTrue();
        $this->travel(1)->day();
        expect($import->isDue(app()))->toBeFalse();
    }
})->with([
    'disabled' => [null, null],
    'direct URL' => ['https://abfallkalender.enni.de/opendata/example/', null],
    'mounted URL' => [null, '/run/secrets/enni_waste_url'],
    'both sources' => ['https://abfallkalender.enni.de/opendata/example/', '/run/secrets/enni_waste_url'],
]);

it('reads the ENNI address from a mounted file and imports the complete calendar', function (): void {
    $disk = Storage::fake('enni');
    $disk->put('source', config('waste.enni_url')."\n");
    config(['waste.enni_url' => null, 'waste.enni_url_file' => $disk->path('source')]);

    $this->artisan('waste:import-enni')->assertSuccessful();
    Http::assertSentCount(7);
    expect(RubbishStreet::count())->toBe(3)
        ->and(RubbishScheduleItem::count())->toBe(4);
});

it('fails before any download if the mounted ENNI source is unavailable or invalid', function (?string $value): void {
    $disk = Storage::fake('enni');
    if ($value !== null) {
        $disk->put('source', $value);
    }
    config(['waste.enni_url_file' => $disk->path('source')]);

    $this->artisan('waste:import-enni')->expectsOutputToContain('ENNI_WASTE_URL')->assertFailed();
    Http::assertNothingSent();
})->with([
    'absent file' => [null],
    'empty file' => ["\n"],
    'untrusted host' => ['https://example.com/opendata/example/'],
]);

it('reads an offline export without access to the configured source', function (): void {
    config(['waste.enni_url' => null, 'waste.enni_url_file' => '/missing/enni_waste_url']);
    $disk = Storage::fake('enni');
    foreach ($this->files as $file => $csv) {
        $disk->put($file, $csv);
    }

    $this->artisan('waste:import-enni', ['--directory' => $disk->path('')])->assertSuccessful();
    Http::assertNothingSent();
    expect(RubbishStreet::count())->toBe(3)
        ->and(RubbishScheduleItem::count())->toBe(4);
});

it('refuses a stale local export that would drop the already published next year', function (): void {
    $this->artisan('waste:import-enni')->assertSuccessful();
    $before = $this->getJson('/api/v2/rubbish/streets/225/pickups')->assertOk()->json();
    $this->files['strassenverzeichnis.csv'] = <<<'CSV'
strasse_id,strasse,zusatz,plz,jahre
225,Donaustraße,,47443,2026
763,Rheinberger Straße,"103-367,104-310",47445,2026
CSV;

    $this->artisan('waste:import-enni')->expectsOutputToContain('last stored calendar year')->assertFailed();
    $this->getJson('/api/v2/rubbish/streets/225/pickups')->assertExactJson($before);
});

it('does not import a register with no streets for the local calendar year', function (): void {
    $this->travelTo(Carbon::parse('2027-12-31 23:00:00', 'UTC'));
    $this->artisan('waste:import-enni')->expectsOutputToContain('current year')->assertFailed();
    expect(RubbishStreet::count())->toBe(0);
});

it('rejects a shortened street-by-street file even when all remaining lines are valid', function (): void {
    $name = 'termine-nach-strasse-2027.csv';
    $this->files[$name] = implode("\r\n", array_slice(explode("\r\n", trim($this->files[$name])), 0, -1));
    $this->artisan('waste:import-enni')->expectsOutputToContain('missing pickups from the district calendar (1)')->assertFailed();

    expect(RubbishStreet::count())->toBe(0)
        ->and(RubbishScheduleItem::count())->toBe(0);
});
