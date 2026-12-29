<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Modules\Management\Models\Organisation;
use Modules\Multimedia\Models\RadioBroadcast;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

test('load radio entries', function (): void {
    $calendar = <<<'ICS'
        BEGIN:VCALENDAR
        VERSION:2.0
        PRODID:-//Bürgerfunk Moers//EN
        BEGIN:VEVENT
        UID:broadcast-1@buergerfunk-moers.de
        SUMMARY:Moerser Stadtgespräch
        DESCRIPTION:Neues aus der Stadt
        URL:https://www.buergerfunk-moers.de/event/stadtgespraech/
        DTSTART;TZID=Europe/Berlin:20261205T180000
        DTEND;TZID=Europe/Berlin:20261205T190000
        END:VEVENT
        END:VCALENDAR
        ICS;

    Http::fake(['www.buergerfunk-moers.de/*' => Http::sequence()
        ->push($calendar)
        ->push(str_replace('Moerser Stadtgespräch', 'Aktualisierte Sendung', $calendar)),
    ]);

    $this->artisan('radio-broadcasts:load')
        ->expectsOutput('Loading radio broadcasts...')
        ->expectsOutput('Created or updated broadcasts.')
        ->assertExitCode(0);

    $broadcast = RadioBroadcast::query()->sole();
    expect($broadcast->uid)->toBe('broadcast-1@buergerfunk-moers.de')
        ->and($broadcast->title)->toBe('Moerser Stadtgespräch')
        ->and($broadcast->starts_at->toIso8601String())->toBe('2026-12-05T17:00:00+00:00')
        ->and($broadcast->organisation_id)->toBe(Organisation::city()->id);

    $owner = Organisation::factory()->create();
    $broadcast->update(['organisation_id' => $owner->id]);

    $this->artisan('radio-broadcasts:load')->assertSuccessful();

    $updated = RadioBroadcast::query()->sole();
    expect($updated->id)->toBe($broadcast->id)
        ->and($updated->title)->toBe('Aktualisierte Sendung')
        ->and($updated->organisation_id)->toBe($owner->id);
});

it('schedules the radio import once every five minutes', function (): void {
    $imports = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event): bool => str_ends_with($event->command ?? '', ' radio-broadcasts:load'));

    expect($imports)->toHaveCount(1)
        ->and($imports->sole()->expression)->toBe('*/5 * * * *');
});

it('accepts a calendar without events and retains existing broadcasts', function (): void {
    $existing = RadioBroadcast::factory()->create();
    Http::fake(['www.buergerfunk-moers.de/*' => Http::response("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nEND:VCALENDAR\r\n")]);

    $this->artisan('radio-broadcasts:load')
        ->expectsOutput('Found 0 upcoming or previous broadcasts.')
        ->assertSuccessful();

    expect(RadioBroadcast::query()->sole()->id)->toBe($existing->id);
});

it('reports failed radio downloads and invalid calendars', function (?string $body, int $status): void {
    $existing = RadioBroadcast::factory()->create()->refresh();
    Http::fake(['www.buergerfunk-moers.de/*' => $body === null
        ? Http::failedConnection()
        : Http::response($body, $status)]);

    $this->artisan('radio-broadcasts:load')
        ->doesntExpectOutput('Created or updated broadcasts.')
        ->assertFailed();

    expect(RadioBroadcast::query()->sole()->getAttributes())->toBe($existing->getAttributes());
})->with([
    'connection failure' => [null, 0],
    'HTTP failure' => ['Unavailable', 503],
    'HTML instead of a calendar' => ['<html>Unavailable</html>', 200],
    'truncated calendar' => ["BEGIN:VCALENDAR\nVERSION:2.0\n", 200],
    'invalid start date' => [<<<'ICS'
        BEGIN:VCALENDAR
        VERSION:2.0
        BEGIN:VEVENT
        UID:invalid-date
        DTSTART:invalid-date
        DTEND:20260115T200000
        SUMMARY:Invalid broadcast
        DESCRIPTION:Invalid date
        URL:https://example.test/invalid
        END:VEVENT
        END:VCALENDAR
        ICS, 200],
]);
