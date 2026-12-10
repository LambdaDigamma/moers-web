<?php

use App\Support\DataSource;
use Illuminate\Support\Carbon;

use function Pest\Laravel\travelTo;

function weatherStation(?Carbon $updatedAt): DataSource
{
    return new DataSource(
        id: 'weather-station',
        name: 'Wetterstation Schlosspark',
        url: null,
        updatedAt: $updatedAt,
        outdatedAfterSeconds: 900,
    );
}

it('counts a source as outdated only after it stayed silent for longer than allowed', function () {
    travelTo(Carbon::parse('2026-07-01 12:00:00'));

    expect(weatherStation(Carbon::parse('2026-07-01 11:45:00'))->jsonSerialize())
        ->toMatchArray(['status' => 'ok', 'notice' => null])
        ->and(weatherStation(Carbon::parse('2026-07-01 11:44:59'))->jsonSerialize()['status'])->toBe('outdated')
        ->and(weatherStation(null)->jsonSerialize())->toMatchArray(['status' => 'pending', 'notice' => null]);
});

it('gives a source without its own wording the default notice with its name and last delivery in local time', function () {
    travelTo(Carbon::parse('2026-07-01 12:00:00'));

    $source = weatherStation(Carbon::parse('2026-06-30 22:30:00'));

    expect(json_decode(json_encode($source), true))->toMatchArray([
        'id' => 'weather-station',
        'contact' => null,
        'notice' => [
            'severity' => 'warning',
            'title' => 'Keine aktuellen Daten',
            'message' => 'Die Quelle „Wetterstation Schlosspark“ liefert seit dem 1. Juli 2026 um 00:30 Uhr keine aktuellen Daten. Nur ihr Betreiber kann den Fehler beheben.',
        ],
    ]);
});
