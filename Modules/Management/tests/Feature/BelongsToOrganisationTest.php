<?php

use App\Models\Page;
use App\Models\Tracker;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\Events\Models\Event;
use Modules\Events\Models\LivestreamSchedule;
use Modules\Events\Models\Ticket;
use Modules\Locations\Models\Location;
use Modules\Management\Models\Organisation;
use Modules\Multimedia\Models\RadioBroadcast;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;
use Modules\Parking\Models\ParkingArea;
use Modules\Waste\Models\RubbishStreet;

use function Pest\Laravel\getJson;

dataset('owned content', [
    'posts' => Post::class,
    'feeds' => Feed::class,
    'locations' => Location::class,
    'pages' => Page::class,
    'events' => Event::class,
    'tickets' => Ticket::class,
    'livestream schedules' => LivestreamSchedule::class,
    'radio broadcasts' => RadioBroadcast::class,
    'parking areas' => ParkingArea::class,
    'waste streets' => RubbishStreet::class,
    'trackers' => Tracker::class,
]);

dataset('authored content', [
    'posts' => Post::class,
    'events' => Event::class,
    'pages' => Page::class,
]);

it('gives content made by its factory an owner', function (string $model) {
    $content = $model::factory()->create();

    expect($content->organisation)->toBeInstanceOf(Organisation::class);
})->with('owned content');

it('limits a query to the content of an organisation', function (string $model) {
    $organisation = Organisation::factory()->create();
    $owned = $model::factory()->count(2)->create(['organisation_id' => $organisation->id]);
    $model::factory()->create(['organisation_id' => Organisation::factory()->create()->id]);

    $ids = $model::query()->withoutGlobalScopes()->ownedBy($organisation)->pluck('id');

    expect($ids->sort()->values()->all())->toBe($owned->pluck('id')->sort()->values()->all());
})->with('owned content');

it('keeps the owner out of the JSON of content that never had it', function (string $model) {
    $content = $model::factory()->create();

    expect(array_key_exists('organisation_id', $content->toArray()))->toBe($model === Event::class)
        ->and($content->getAttribute('organisation_id'))->not->toBeNull();
})->with('owned content');

it('remembers and hides the author', function (string $model) {
    $user = User::factory()->create();
    /** @var Model $content */
    $content = $model::factory()->create();
    $content->forceFill(['created_by' => $user->id])->save();

    expect($content->fresh()->author->is($user))->toBeTrue()
        ->and($content->toArray())->not->toHaveKey('created_by');
})->with('authored content');

it('forgets the author when the user is deleted', function (string $model) {
    $user = User::factory()->create();
    $content = $model::factory()->create();
    $content->forceFill(['created_by' => $user->id])->save();

    $user->delete();

    expect($model::query()->withoutGlobalScopes()->find($content->id)->created_by)->toBeNull();
})->with('authored content');

it('gives festival edition events to the festival and other events to the city', function () {
    $festivalEvent = Event::factory()->create(['extras' => ['collection' => 'moers-festival-2026']]);
    $cityEvent = Event::factory()->create();

    expect($festivalEvent->organisation->is(Organisation::festival()))->toBeTrue()
        ->and($cityEvent->organisation->is(Organisation::city()))->toBeTrue();
});

it('never presents the city organisation as the organiser of an event', function () {
    $organiser = Organisation::factory()->create(['name' => 'Bollwerk 107']);

    expect(Event::factory()->create(['organisation_id' => $organiser->id])->organiser()->is($organiser))->toBeTrue()
        ->and(Event::factory()->create(['organisation_id' => Organisation::city()->id])->organiser())->toBeNull();
});

it('shows the imported organiser name of a city owned event, as before it had an owner', function () {
    $event = Event::factory()->published()->upcomingStart()->create([
        'organisation_id' => Organisation::city()->id,
        'extras' => ['organizer' => 'Eissporthalle Moers'],
    ]);

    getJson("/api/v1/events/{$event->id}")
        ->assertSuccessful()
        ->assertJsonPath('organisationName', 'Eissporthalle Moers')
        ->assertJsonPath('organisationSlug', null);
});

it('keeps owner and author out of the page the pages package serves', function () {
    $page = Page::factory()->published()->create(['created_by' => User::factory()->create()->id]);

    getJson("/api/v1/pages/{$page->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.id', $page->id)
        ->assertJsonMissingPath('data.organisation_id')
        ->assertJsonMissingPath('data.created_by');
});
