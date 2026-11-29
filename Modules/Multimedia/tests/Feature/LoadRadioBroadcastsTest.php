<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Modules\Multimedia\Models\RadioBroadcast;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-01-01 12:00:00', 'UTC'));
    Http::preventStrayRequests();
});

it('imports radio broadcasts by uid and converts Berlin dates to UTC', function () {
    $existing = RadioBroadcast::factory()->create(['uid' => 'winter-broadcast']);

    $calendar = <<<'ICS'
        BEGIN:VCALENDAR
        VERSION:2.0
        PRODID:-//Moers test//Radio//DE
        BEGIN:VEVENT
        UID:winter-broadcast
        DTSTART;TZID=Europe/Berlin:20260115T190000
        DTEND;TZID=Europe/Berlin:20260115T200000
        SUMMARY:Winter broadcast
        DESCRIPTION:Winter description
        URL:https://example.test/winter
        ATTACH:https://example.test/winter.mp3
        END:VEVENT
        BEGIN:VEVENT
        UID:summer-broadcast
        DTSTART;TZID=Europe/Berlin:20260715T190000
        DTEND;TZID=Europe/Berlin:20260715T200000
        SUMMARY:Summer broadcast
        DESCRIPTION:Summer description
        URL:https://example.test/summer
        END:VEVENT
        END:VCALENDAR
        ICS;

    Http::fake([
        'www.buergerfunk-moers.de/events/*' => Http::sequence()
            ->push($calendar)
            ->push(str_replace('Winter broadcast', 'Updated winter broadcast', $calendar)),
    ]);

    $this->artisan('radio-broadcasts:load')
        ->expectsOutput('Loading radio broadcasts...')
        ->expectsOutput('Found 2 upcoming or previous broadcasts.')
        ->expectsOutput('Created or updated broadcasts.')
        ->assertSuccessful();

    $winter = $existing->fresh();
    $summer = RadioBroadcast::query()->where('uid', 'summer-broadcast')->sole();

    expect(RadioBroadcast::query()->count())->toBe(2)
        ->and($winter->title)->toBe('Winter broadcast')
        ->and($winter->description)->toBe('Winter description')
        ->and($winter->url)->toBe('https://example.test/winter')
        ->and($winter->attach)->toBe('https://example.test/winter.mp3')
        ->and($winter->starts_at->toDateTimeString())->toBe('2026-01-15 18:00:00')
        ->and($winter->ends_at->toDateTimeString())->toBe('2026-01-15 19:00:00')
        ->and($summer->starts_at->toDateTimeString())->toBe('2026-07-15 17:00:00')
        ->and($summer->ends_at->toDateTimeString())->toBe('2026-07-15 18:00:00')
        ->and($summer->attach)->toBeNull();

    $this->artisan('radio-broadcasts:load')->assertSuccessful();

    expect(RadioBroadcast::query()->count())->toBe(2)
        ->and($existing->fresh()->title)->toBe('Updated winter broadcast');

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->url() === 'http://www.buergerfunk-moers.de/events/?ical=1&tribe_display=custom&end_date=2027');
});

it('accepts an empty radio calendar without removing existing broadcasts', function () {
    $existing = RadioBroadcast::factory()->create()->refresh();

    Http::fake([
        'www.buergerfunk-moers.de/events/*' => Http::response("BEGIN:VCALENDAR\nVERSION:2.0\nEND:VCALENDAR"),
    ]);

    $this->artisan('radio-broadcasts:load')
        ->expectsOutput('Found 0 upcoming or previous broadcasts.')
        ->expectsOutput('Created or updated broadcasts.')
        ->assertSuccessful();

    expect(RadioBroadcast::query()->sole()->getAttributes())->toBe($existing->getAttributes());
});

it('fails when the radio feed returns an HTTP error', function (int $status) {
    $existing = RadioBroadcast::factory()->create()->refresh();
    Http::fake(['www.buergerfunk-moers.de/events/*' => Http::response('Unavailable', $status)]);

    $this->artisan('radio-broadcasts:load')
        ->doesntExpectOutput('Created or updated broadcasts.')
        ->assertFailed();

    expect(RadioBroadcast::query()->sole()->getAttributes())->toBe($existing->getAttributes());
})->with([404, 503]);

it('fails when the radio feed connection fails', function () {
    Http::fake(['www.buergerfunk-moers.de/events/*' => Http::failedConnection()]);

    $this->artisan('radio-broadcasts:load')
        ->doesntExpectOutput('Created or updated broadcasts.')
        ->assertFailed();

    expect(RadioBroadcast::query()->count())->toBe(0);
});

it('fails when the radio response is not a calendar', function () {
    Http::fake(['www.buergerfunk-moers.de/events/*' => Http::response('<html>Temporarily unavailable</html>')]);

    $this->artisan('radio-broadcasts:load')
        ->expectsOutput('The radio feed is not a valid iCalendar document.')
        ->doesntExpectOutput('Created or updated broadcasts.')
        ->assertFailed();
});

it('fails when the radio calendar cannot be parsed', function () {
    Http::fake([
        'www.buergerfunk-moers.de/events/*' => Http::response(<<<'ICS'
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
            ICS),
    ]);

    $this->artisan('radio-broadcasts:load')
        ->expectsOutput('Invalid iCal date format.')
        ->doesntExpectOutput('Created or updated broadcasts.')
        ->assertFailed();

    expect(RadioBroadcast::query()->count())->toBe(0);
});

it('schedules one radio import every five minutes throughout the day', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event): bool => str_ends_with($event->command ?? '', ' radio-broadcasts:load'));

    expect($events)->toHaveCount(1);

    $event = $events->sole();

    expect($event->expression)->toBe('*/5 * * * *');

    foreach (['00:00', '08:05', '12:00', '23:55'] as $time) {
        $this->travelTo(Carbon::parse('2026-01-01 '.$time, 'UTC'));

        expect($event->isDue(app()))->toBeTrue()
            ->and($event->filtersPass(app()))->toBeTrue();
    }

    $this->travelTo(Carbon::parse('2026-01-01 12:01', 'UTC'));

    expect($event->isDue(app()))->toBeFalse();
});
