<?php

use Illuminate\Support\Carbon;
use Modules\Events\Models\Event;
use Modules\Events\Models\LivestreamSchedule;

use function Pest\Laravel\getJson;

test('the map layers are the configured layers that have a file', function () {
    config(['festival.map_layers' => ['surfaces', 'missing', 'stages']]);

    getJson('/api/v2/festival/map/layers')
        ->assertSuccessful()
        ->assertExactJson(['data' => [
            ['key' => 'surfaces', 'url' => url('fgd/surfaces.geojson')],
            ['key' => 'stages', 'url' => url('fgd/stages.geojson')],
        ]]);
});

test('the stream lists the current festival events of the next schedule', function () {
    config(['festival.current_collection' => 'moers-festival-2026', 'festival.stream.url' => 'https://moers.app/live/stream.m3u8']);
    $schedule = LivestreamSchedule::factory()->create(['start_date' => Carbon::parse('2030-05-22 18:00:00'), 'end_date' => Carbon::parse('2030-05-22 23:00:00')]);
    $second = Event::factory()->published()->create(['start_date' => Carbon::parse('2030-05-22 20:00:00'), 'extras' => ['collection' => 'moers-festival-2026', 'external_id' => 2]]);
    $first = Event::factory()->published()->create(['start_date' => Carbon::parse('2030-05-22 18:00:00'), 'extras' => ['collection' => 'moers-festival-2026', 'external_id' => 1]]);
    $old = Event::factory()->published()->create(['extras' => ['collection' => 'moers-festival-2025', 'external_id' => 3]]);
    $schedule->events()->attach([$second->id, $first->id, $old->id]);

    getJson('/api/v2/festival/stream')
        ->assertSuccessful()
        ->assertExactJson(['data' => [
            'url' => 'https://moers.app/live/stream.m3u8',
            'starts_at' => '2030-05-22T18:00:00Z',
            'event_ids' => [$first->id, $second->id],
        ]]);
});

test('without a schedule the stream starts at the configured date', function () {
    config(['festival.stream.url' => '', 'festival.stream.start_date' => '2030-05-22 18:00:00']);

    getJson('/api/v2/festival/stream')
        ->assertSuccessful()
        ->assertExactJson(['data' => ['url' => null, 'starts_at' => '2030-05-22T18:00:00Z', 'event_ids' => []]]);
});

test('both api versions stream the running schedule, not a finished or a later one', function () {
    Carbon::setTestNow('2030-05-22 20:00:00');
    config(['festival.current_collection' => 'moers-festival-2026', 'festival.stream.start_date' => '2031-01-01 00:00:00']);

    LivestreamSchedule::factory()->create(['start_date' => Carbon::parse('2030-05-21 18:00:00'), 'end_date' => Carbon::parse('2030-05-21 23:00:00')]);
    LivestreamSchedule::factory()->create(['start_date' => Carbon::parse('2030-05-23 18:00:00'), 'end_date' => Carbon::parse('2030-05-23 23:00:00')]);
    $running = LivestreamSchedule::factory()->create(['start_date' => Carbon::parse('2030-05-22 18:00:00'), 'end_date' => Carbon::parse('2030-05-22 23:00:00')]);
    $event = Event::factory()->published()->create(['start_date' => Carbon::parse('2030-05-22 19:00:00'), 'extras' => ['collection' => 'moers-festival-2026', 'external_id' => 1]]);
    $running->events()->attach($event->id);

    getJson('/api/v2/festival/stream')
        ->assertSuccessful()
        ->assertJsonPath('data.starts_at', '2030-05-22T18:00:00Z')
        ->assertJsonPath('data.event_ids', [$event->id]);

    $legacy = getJson('/api/v1/festival/stream')->assertSuccessful();

    expect(Carbon::parse($legacy->json('start_date'))->equalTo('2030-05-22 18:00:00'))->toBeTrue()
        ->and($legacy->json('events.*.id'))->toBe([$event->id]);
});

test('without a schedule both api versions announce the configured start date', function () {
    config(['festival.stream.start_date' => '2030-05-22 18:00:00']);

    getJson('/api/v2/festival/stream')->assertSuccessful()->assertJsonPath('data.starts_at', '2030-05-22T18:00:00Z');

    $legacy = getJson('/api/v1/festival/stream')->assertSuccessful()->assertJsonPath('events', []);

    expect(Carbon::parse($legacy->json('start_date'))->equalTo('2030-05-22 18:00:00'))->toBeTrue();
});

test('the app config is per platform', function () {
    config(['festival.app_update' => [
        'ios' => ['force_update' => true, 'enable_closing' => false],
        'android' => ['force_update' => false, 'enable_closing' => true],
    ]]);

    $ios = getJson('/api/v2/festival/app-config?platform=ios')->assertSuccessful()->assertExactJson(['data' => ['force_update' => true, 'enable_closing' => false]]);
    expect($ios->baseResponse->getVary())->toContain('Moers-Version', 'Accept-Language');
    getJson('/api/v2/festival/app-config?platform=android')->assertSuccessful()->assertExactJson(['data' => ['force_update' => false, 'enable_closing' => true]]);
    getJson('/api/v2/festival/app-config?platform=windows')->assertUnprocessable()->assertJsonValidationErrors(['platform' => 'The platform must be ios or android.']);
    getJson('/api/v2/festival/app-config')->assertUnprocessable()->assertJsonValidationErrors(['platform' => 'Name the platform of the app: ios or android.']);
});

test('the platforms of the app config are the configured ones', function () {
    $this->withoutOpenApiValidation();

    config(['festival.app_update' => [
        'ios' => ['force_update' => false, 'enable_closing' => false],
        'android' => ['force_update' => false, 'enable_closing' => false],
        'harmonyos' => ['force_update' => true, 'enable_closing' => false],
    ]]);

    getJson('/api/v2/festival/app-config?platform=harmonyos')->assertSuccessful()->assertJsonPath('data.force_update', true);
    getJson('/api/v2/festival/app-config?platform=windows')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['platform' => 'The platform must be ios, android or harmonyos.']);
});
