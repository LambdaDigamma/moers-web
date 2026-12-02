<?php

use Illuminate\Support\Facades\Http;
use Modules\Events\Jobs\LoadMoersEvent;
use Modules\Events\Models\Event;

it('loads a moers event into a published event', function () {
    $eventHref = 'https://www.moers.de/jsonapi/node/event/6ef4c329-5062-4d2e-a569-59fe5e952cd6?resourceVersion=id%3A33747';

    Http::preventStrayRequests();
    Http::fake([
        $eventHref => Http::response([
            'jsonapi' => ['version' => '1.0'],
            'data' => [
                'type' => 'node--event',
                'id' => '6ef4c329-5062-4d2e-a569-59fe5e952cd6',
                'attributes' => [
                    'title' => 'Feierabendmarkt',
                    'created' => '2026-04-01T08:00:00+00:00',
                    'changed' => '2026-04-02T08:00:00+00:00',
                    'path' => ['alias' => '/veranstaltungen/feierabendmarkt'],
                    'field_evt_date' => [
                        'value' => '2026-05-07T16:00:00+02:00',
                        'end_value' => '2026-05-07T21:00:00+02:00',
                    ],
                    'field_nsf_teaser_text' => 'Regionale Spezialitäten auf dem Altmarkt.',
                ],
            ],
        ], 200, ['Content-Type' => 'application/vnd.api+json']),
        'https://moers.de/veranstaltungen/feierabendmarkt' => Http::response(
            '<html><body><main><h1>Feierabendmarkt</h1><p>Event details</p></main></body></html>',
        ),
    ]);

    LoadMoersEvent::dispatch($eventHref);

    $event = Event::query()->sole();

    expect($event->name)->toBe('Feierabendmarkt')
        ->and($event->extras->get('unid'))->toBe('6ef4c329-5062-4d2e-a569-59fe5e952cd6')
        ->and($event->url)->toBe('https://moers.de/veranstaltungen/feierabendmarkt')
        ->and($event->start_date)->not->toBeNull()
        ->and($event->published_at)->not->toBeNull();
});
