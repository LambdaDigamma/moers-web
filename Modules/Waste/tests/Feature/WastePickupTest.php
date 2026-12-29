<?php

use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Models\Organisation;
use Modules\Waste\Imports\WasteDatesImport;
use Modules\Waste\Imports\WasteStreetsImport;

it('matches imported green waste tours alongside other upcoming pickups', function (string $surface): void {
    $this->travelTo(Carbon::parse('2026-12-31 12:00:00'));

    $street = (new WasteStreetsImport(owner: Organisation::city()))->model([
        'id' => 100,
        'name' => 'Ackerweg',
        'zusatz' => null,
        'restabfall' => 1,
        'biotonne' => 2,
        'papiertonne' => 3,
        'gelber_sack' => 4,
        'gruenschnitt' => 5,
    ]);
    $street->save();

    $dates = new WasteDatesImport;
    foreach ([
        '2027-01-03' => ['gruenschnitt' => '15'],
        '2027-01-02' => ['biotonne' => '2', 'papiertonne' => '3', 'gelber_sack' => '4', 'gruenschnitt' => '4,5'],
        '2026-12-30' => ['gruenschnitt' => '5'],
        '2026-12-31' => ['restabfall' => '1'],
    ] as $date => $tours) {
        $dates->model([
            'datum' => $date,
            'restabfall' => '',
            'biotonne' => '',
            'papiertonne' => '',
            'gelber_sack' => '',
            'gruenschnitt' => '',
            ...$tours,
        ])->save();
    }

    $pickups = [
        ['date' => '2026-12-31', 'type' => 'residual'],
        ['date' => '2027-01-02', 'type' => 'organic'],
        ['date' => '2027-01-02', 'type' => 'paper'],
        ['date' => '2027-01-02', 'type' => 'plastic'],
        ['date' => '2027-01-02', 'type' => 'cuttings'],
    ];

    if ($surface === 'web') {
        $this->get("/abfallkalender/{$street->id}")
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page->where('pickupGroups', [
                ['date' => '2026-12-31', 'items' => [$pickups[0]]],
                ['date' => '2027-01-02', 'items' => array_slice($pickups, 1)],
            ]));

        return;
    }

    $this->getJson("/api/{$surface}/rubbish/streets/{$street->id}/pickups")
        ->assertSuccessful()
        ->assertExactJson($surface === 'v1' ? ['data' => $pickups] : $pickups);
})->with(['v1', 'v2', 'web']);
