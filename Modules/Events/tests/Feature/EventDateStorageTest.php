<?php

use Carbon\Carbon;
use Modules\Events\Data\Event as EventData;
use Modules\Events\Models\Event;

it('stores and exposes a valid end date on the first save', function () {
    $event = Event::factory()->published()->create([
        'start_date' => '2026-06-05 18:00:00',
        'end_date' => '2026-06-05 20:00:00',
    ])->fresh();

    expect($event->getRawOriginal('end_date'))->toBe('2026-06-05 20:00:00')
        ->and($event->end_date?->toIso8601String())->toBe('2026-06-05T20:00:00+00:00')
        ->and($event->duration)->toBe(120)
        ->and(EventData::fromModel($event)->endDate?->toIso8601String())->toBe('2026-06-05T20:00:00+00:00')
        ->and($event->jsonLd()['endDate'])->toBe('2026-06-05T20:00:00+00:00');
});

it('keeps hidden stored dates on an unrelated update and reveals them at publication', function () {
    $this->travelTo(Carbon::parse('2022-05-05 09:59:00', 'UTC'));

    $event = Event::withoutEvents(fn () => Event::factory()->published()->create([
        'start_date' => '2022-06-05 18:00:00',
        'end_date' => '2022-06-05 20:00:00',
        'extras' => ['collection' => 'festival22'],
    ]));

    expect($event->start_date)->toBeNull()
        ->and($event->end_date)->toBeNull();

    $event->update(['name' => 'Updated title']);
    $event->refresh();

    expect($event->getRawOriginal('start_date'))->toBe('2022-06-05 18:00:00')
        ->and($event->getRawOriginal('end_date'))->toBe('2022-06-05 20:00:00')
        ->and($event->start_date)->toBeNull()
        ->and($event->end_date)->toBeNull()
        ->and(EventData::fromModel($event)->endDate)->toBeNull();

    $this->travelTo(Carbon::parse('2022-05-05 10:01:00', 'UTC'));

    expect($event->start_date?->toIso8601String())->toBe('2022-06-05T18:00:00+00:00')
        ->and($event->end_date?->toIso8601String())->toBe('2022-06-05T20:00:00+00:00');
});

it('normalizes pending dates instead of the previously stored dates', function () {
    $event = Event::withoutEvents(fn () => Event::factory()->published()->create([
        'start_date' => '2026-06-05 18:00:00',
        'end_date' => '2026-06-05 20:00:00',
    ]));

    $event->update([
        'start_date' => '2026-06-05 21:00:00',
        'end_date' => '2026-06-05 22:00:00',
    ]);

    expect($event->fresh()->getRawOriginal('end_date'))->toBe('2026-06-05 22:00:00');

    $event->update(['start_date' => '2026-06-05 23:00:00']);

    expect($event->fresh()->getRawOriginal('end_date'))->toBeNull();
});

it('retains the stored end date rules', function (?string $startDate, ?string $endDate, ?string $storedEndDate) {
    $event = Event::factory()->published()->create([
        'start_date' => $startDate,
        'end_date' => $endDate,
    ]);

    expect($event->fresh()->getRawOriginal('end_date'))->toBe($storedEndDate);
})->with([
    'end before start' => ['2026-06-05 18:00:00', '2026-06-05 17:59:59', null],
    'equal dates' => ['2026-06-05 18:00:00', '2026-06-05 18:00:00', '2026-06-05 18:00:00'],
    'no end' => ['2026-06-05 18:00:00', null, null],
    'no start' => [null, '2026-06-05 20:00:00', '2026-06-05 20:00:00'],
    'no dates' => [null, null, null],
]);

it('retains the Berlin next-day boundary after storing an overnight event', function (string $endDate, bool $isMultiDay) {
    $event = Event::factory()->published()->create([
        'start_date' => Carbon::parse('2026-06-05 20:00:00', 'UTC'),
        'end_date' => Carbon::parse($endDate, 'UTC'),
    ])->fresh();

    expect($event->getRawOriginal('end_date'))->toBe($endDate)
        ->and($event->is_multi_day)->toBe($isMultiDay);
})->with([
    'same local day' => ['2026-06-05 21:59:59', false],
    'local midnight' => ['2026-06-05 22:00:00', false],
    'six in the morning' => ['2026-06-06 04:00:00', false],
    'after six in the morning' => ['2026-06-06 04:00:01', true],
]);
