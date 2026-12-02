<?php

use App\Models\Page;
use App\Models\User;
use Modules\Events\Integrations\MoersFestival\Requests\GetEventsRequest;
use Modules\Events\Models\Event;
use Modules\Locations\Models\Location;
use Modules\Management\Models\Organisation;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Facades\Saloon;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\post;

/**
 * @return array<string, mixed>
 */
function festivalApiEvent(int $id, int $placeId): array
{
    return [
        'id' => $id,
        'event' => 4,
        'title' => "Konzert {$id}",
        'subline' => 'Subline',
        'subline_en' => '',
        'standort' => $placeId,
        'time_start' => '2026-05-21 18:30:00',
        'time_end' => '2026-05-21 19:35:00',
        'open_end' => 0,
        'sametime' => '',
        'media' => '',
        'besetzung' => 'Band',
        'text' => '<p>Ein Konzert.</p>',
        'text_en' => '',
        'lastchanged' => '2026-04-23 13:09:08',
        'url_de' => '',
        'url_en' => '',
        'standort_name' => "Bühne {$placeId}",
        'standort_adresse' => 'Kastellplatz',
        'standort_city' => 'Moers',
        'standort_plz' => '47441',
        'standort_lng' => '6.625807',
        'standort_lat' => '51.450477',
        'preview' => 0,
    ];
}

it('gives events, places and pages from the festival importer to the festival', function () {
    config(['festival.current_collection' => 'moers-festival-2026']);
    $sharedPlace = Location::factory()->create([
        'organisation_id' => Organisation::city()->id,
        'extras' => ['external_id' => 8],
    ]);
    Saloon::fake([GetEventsRequest::class => MockResponse::make([festivalApiEvent(402, 5), festivalApiEvent(403, 8)])]);

    artisan('events:load-moers-festival-events', ['--skip-previous-years' => true])->assertSuccessful();

    $festival = Organisation::festival();
    $event = Event::query()->where('extras->external_id', 402)->sole();
    $page = Page::query()->findOrFail($event->page_id);

    expect($event->organisation->is($festival))->toBeTrue()
        ->and($event->place->organisation->is($festival))->toBeTrue()
        ->and($page->organisation->is($festival))->toBeTrue()
        ->and(Event::query()->where('slug', 'moers-festival-2026')->sole()->organisation->is($festival))->toBeTrue()
        ->and($sharedPlace->fresh()->organisation->is(Organisation::city()))->toBeTrue();
});

it('gives an event created in the admin to the city, with its author', function () {
    $admin = User::factory()->admin()->create();
    actingAs($admin);

    post(route('events.store'), ['name' => 'Stadtfest', 'description' => 'Ein Fest'])->assertRedirect();

    $event = Event::query()->withNotPublished()->sole();

    expect($event->organisation->is(Organisation::city()))->toBeTrue()
        ->and($event->created_by)->toBe($admin->id);
});

it('gives a place created in the admin to the festival only when it is created for a festival event', function (bool $forFestivalEvent, string $owner) {
    actingAs(User::factory()->admin()->create());
    $event = Event::factory()->create($forFestivalEvent ? ['extras' => ['collection' => 'moers-festival-2026']] : []);

    post(route('locations.store'), [
        'name' => 'Neuer Ort',
        'lat' => '51.451',
        'lng' => '6.624',
        'return_to_event' => $event->id,
    ])->assertRedirect();

    expect(Location::query()->where('name->de', 'Neuer Ort')->orWhere('name->en', 'Neuer Ort')->sole()->organisation->slug)->toBe($owner);
})->with([
    'for a festival event' => [true, 'moers-festival'],
    'for a city event' => [false, 'mein-moers'],
]);

it('gives a place created in the admin without an event to the city', function () {
    actingAs(User::factory()->admin()->create());

    post(route('locations.store'), ['name' => 'Rathaus', 'lat' => '51.451', 'lng' => '6.624'])->assertRedirect();

    expect(Location::query()->sole()->organisation->is(Organisation::city()))->toBeTrue();
});
