<?php

use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Waste\Imports\WasteDatesImport;
use Modules\Waste\Imports\WasteStreetsImport;
use Modules\Waste\Models\RubbishScheduleItem;
use Modules\Waste\Models\RubbishStreet;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-01-05 12:00:00'));
});

it('returns all matching pickup types in date order with the existing response format', function (string $interface): void {
    $street = RubbishStreet::factory()->create([
        'residual_tour' => 1,
        'organic_tour' => 2,
        'paper_tour' => 3,
        'plastic_tour' => 4,
        'cuttings_tour' => 5,
    ]);
    $allTours = [
        'residual_tours' => '1',
        'organic_tours' => '2',
        'paper_tours' => '3',
        'plastic_tours' => '4',
        'cuttings_tours' => '5',
    ];
    $emptyTours = array_fill_keys(array_keys($allTours), '');

    foreach ([
        '2026-01-09' => $allTours,
        '2026-01-05' => array_replace($emptyTours, ['organic_tours' => '2', 'cuttings_tours' => '5,6']),
        '2026-01-07' => array_replace($emptyTours, ['plastic_tours' => '4,6']),
        '2026-01-04' => $allTours,
        '2026-01-06' => [
            'residual_tours' => '11',
            'organic_tours' => '12',
            'paper_tours' => '13',
            'plastic_tours' => '14',
            'cuttings_tours' => '15',
        ],
        '2026-01-08' => $emptyTours,
    ] as $date => $tours) {
        RubbishScheduleItem::factory()->create(['date' => $date, ...$tours]);
    }

    $expectedPickups = [
        ['date' => '2026-01-05', 'type' => 'organic'],
        ['date' => '2026-01-05', 'type' => 'cuttings'],
        ['date' => '2026-01-07', 'type' => 'plastic'],
        ['date' => '2026-01-09', 'type' => 'residual'],
        ['date' => '2026-01-09', 'type' => 'organic'],
        ['date' => '2026-01-09', 'type' => 'paper'],
        ['date' => '2026-01-09', 'type' => 'plastic'],
        ['date' => '2026-01-09', 'type' => 'cuttings'],
    ];

    if ($interface === 'web') {
        $this->get("/abfallkalender/{$street->id}")
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('rubbish/show')
                ->where('street.id', $street->id)
                ->where('pickupGroups', [
                    ['date' => '2026-01-05', 'items' => array_slice($expectedPickups, 0, 2)],
                    ['date' => '2026-01-07', 'items' => array_slice($expectedPickups, 2, 1)],
                    ['date' => '2026-01-09', 'items' => array_slice($expectedPickups, 3, 5)],
                ]));

        return;
    }

    $this->getJson("/api/{$interface}/rubbish/streets/{$street->id}/pickups")
        ->assertSuccessful()
        ->assertExactJson($interface === 'v1' ? ['data' => $expectedPickups] : $expectedPickups);
})->with(['v1', 'v2', 'web']);

it('projects cuttings pickups from the stored fields used by both CSV imports', function (): void {
    $street = (new WasteStreetsImport)->model([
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
    $schedule = (new WasteDatesImport)->model([
        'datum' => '2026-01-05',
        'restabfall' => '',
        'biotonne' => '',
        'papiertonne' => '',
        'gelber_sack' => '',
        'gruenschnitt' => '4,5',
    ]);
    $schedule->save();

    expect($street->fresh()->getRawOriginal('cuttings_tour'))->toBe(5)
        ->and($schedule->fresh()->getRawOriginal('cuttings_tours'))->toBe('4,5')
        ->and($street->fresh()->pickupItems()->toArray())->toBe([
            ['date' => '2026-01-05', 'type' => 'cuttings'],
        ]);
});
