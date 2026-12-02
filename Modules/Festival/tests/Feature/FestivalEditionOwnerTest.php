<?php

use App\Festival\FestivalEdition;
use Modules\Events\Models\Event;
use Modules\Locations\Models\Location;
use Modules\Management\Models\Organisation;

use function Pest\Laravel\getJson;

beforeEach(function () {
    config(['festival.current_collection' => 'moers-festival-2026']);
});

function editionEvent(?Organisation $owner = null, ?Location $place = null): Event
{
    return Event::factory()->published()->create([
        'extras' => ['collection' => 'moers-festival-2026', 'external_id' => random_int(1, 1_000_000)],
        'start_date' => now()->addDay(),
        'place_id' => $place?->id,
        ...($owner === null ? [] : ['organisation_id' => $owner->id]),
    ]);
}

it('selects the edition events of the festival organisation only', function () {
    $festivalEvent = editionEvent();
    editionEvent(Organisation::factory()->create());

    expect(FestivalEdition::current()->events()->pluck('id')->all())->toBe([$festivalEvent->id]);

    getJson('/api/v2/festival/events')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $festivalEvent->id);
});

it('lists a venue only for events of the festival organisation', function () {
    $festivalVenue = Location::factory()->create();
    editionEvent(place: $festivalVenue);
    editionEvent(Organisation::factory()->create(), Location::factory()->create());

    expect(FestivalEdition::current()->venues()->pluck('id')->all())->toBe([$festivalVenue->id]);
});
