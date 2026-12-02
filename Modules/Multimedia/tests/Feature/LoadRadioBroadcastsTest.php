<?php

use Illuminate\Support\Facades\Http;
use Modules\Management\Models\Organisation;
use Modules\Multimedia\Models\RadioBroadcast;

test('load radio entries', function () {
    Http::preventStrayRequests();
    Http::fake(['www.buergerfunk-moers.de/*' => Http::response(<<<'ICS'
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
        ICS)]);

    $this->artisan('radio-broadcasts:load')
        ->expectsOutput('Loading radio broadcasts...')
        ->expectsOutput('Created or updated broadcasts.')
        ->assertExitCode(0);

    $broadcast = RadioBroadcast::query()->sole();
    expect($broadcast->uid)->toBe('broadcast-1@buergerfunk-moers.de')
        ->and($broadcast->title)->toBe('Moerser Stadtgespräch')
        ->and($broadcast->starts_at->toIso8601String())->toBe('2026-12-05T17:00:00+00:00')
        ->and($broadcast->organisation_id)->toBe(Organisation::city()->id);
});
