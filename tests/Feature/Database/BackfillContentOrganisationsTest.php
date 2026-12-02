<?php

use App\Festival\FestivalFeed;
use App\Models\Page;
use App\Models\Tracker;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

function contentOwnershipMigration(string $name): Migration
{
    return require database_path("migrations/{$name}.php");
}

/**
 * Turns the schema back to before the backfill, runs the given setup, takes the owner of every
 * row in `$unowned` away, and runs the backfill and the migration that requires owners again.
 *
 * @param  Closure(): array<int, Model>  $setup
 */
function backfillOwners(Closure $setup): void
{
    contentOwnershipMigration('2026_12_02_122757_require_content_organisations')->down();

    foreach ($setup() as $model) {
        DB::table($model->getTable())->where('id', $model->getKey())->update(['organisation_id' => null]);
    }

    contentOwnershipMigration('2026_12_02_122755_backfill_content_organisations')->up();
    contentOwnershipMigration('2026_12_02_122757_require_content_organisations')->up();
}

function ownerSlug(Model $model): string
{
    $organisationId = DB::table($model->getTable())->where('id', $model->getKey())->value('organisation_id');

    return Organisation::query()->withTrashed()->findOrFail($organisationId)->slug;
}

function feedFor(string $identifier): Feed
{
    return Feed::query()->withTrashed()->byIdentifier($identifier)->first() ?? Feed::factory()->create(['identifier' => $identifier]);
}

function pageWithSlug(array|string $slug): Page
{
    $page = Page::factory()->create();
    DB::table('mm_pages')->where('id', $page->id)->update(['slug' => json_encode($slug)]);

    return $page;
}

it('gives festival feeds to the festival and all other feeds to the city', function () {
    $festival = feedFor(FestivalFeed::Recaps->value);
    $trashedFestival = Feed::factory()->create(['identifier' => FestivalFeed::News->value]);
    $trashedFestival->delete();
    $press = Feed::factory()->create(['identifier' => 'rheinische-post']);
    $unnamed = Feed::factory()->create(['identifier' => null]);

    backfillOwners(fn () => [$festival, $trashedFestival, $press, $unnamed]);

    expect(ownerSlug($festival))->toBe('moers-festival')
        ->and(ownerSlug($trashedFestival))->toBe('moers-festival')
        ->and(ownerSlug($press))->toBe('mein-moers')
        ->and(ownerSlug($unnamed))->toBe('mein-moers');
});

it('gives posts to the festival by their feeds or their page slug section', function () {
    $festivalFeed = feedFor(FestivalFeed::Instagram->value);
    $pressFeed = Feed::factory()->create(['identifier' => 'lokalkompass']);

    $inFestivalFeed = Post::factory()->create();
    $festivalFeed->posts()->attach($inFestivalFeed);
    $inBoth = Post::factory()->create();
    $pressFeed->posts()->attach($inBoth);
    $festivalFeed->posts()->attach($inBoth);
    $pressOnly = Post::factory()->create();
    $pressFeed->posts()->attach($pressOnly);
    $trashedInFestivalFeed = Post::factory()->create();
    $festivalFeed->posts()->attach($trashedInFestivalFeed);
    $trashedInFestivalFeed->delete();

    $festivalSlug = Post::factory()->create(['page_id' => pageWithSlug(['de' => 'festival24/neuigkeiten/rueckblick'])->id]);
    $festivalSlugInEnglish = Post::factory()->create(['page_id' => pageWithSlug(['de' => 'anderes', 'en' => '/festival26/news/recap'])->id]);
    $cityNewsSlug = Post::factory()->create(['page_id' => pageWithSlug(['de' => 'news/stadtfest'])->id]);
    $otherSection = Post::factory()->create(['page_id' => pageWithSlug(['de' => 'festival26/e/konzert'])->id]);
    $unlocalizedSlug = Post::factory()->create(['page_id' => pageWithSlug('festival26/news/recap')->id]);
    $withoutFeedOrPage = Post::factory()->create();

    backfillOwners(fn () => [$inFestivalFeed, $inBoth, $pressOnly, $trashedInFestivalFeed, $festivalSlug, $festivalSlugInEnglish, $cityNewsSlug, $otherSection, $unlocalizedSlug, $withoutFeedOrPage]);

    expect(ownerSlug($inFestivalFeed))->toBe('moers-festival')
        ->and(ownerSlug($inBoth))->toBe('moers-festival')
        ->and(ownerSlug($pressOnly))->toBe('mein-moers')
        ->and(ownerSlug($trashedInFestivalFeed))->toBe('moers-festival')
        ->and(ownerSlug($festivalSlug))->toBe('moers-festival')
        ->and(ownerSlug($festivalSlugInEnglish))->toBe('moers-festival')
        ->and(ownerSlug($cityNewsSlug))->toBe('mein-moers')
        ->and(ownerSlug($otherSection))->toBe('mein-moers')
        ->and(ownerSlug($unlocalizedSlug))->toBe('mein-moers')
        ->and(ownerSlug($withoutFeedOrPage))->toBe('mein-moers');
});

it('keeps the organiser of events and gives the others to the festival or the city by collection', function () {
    $organiser = Organisation::factory()->create();
    $organised = Event::factory()->create(['organisation_id' => $organiser->id]);
    $organisedFestivalEdition = Event::factory()->create(['organisation_id' => $organiser->id, 'extras' => ['collection' => 'moers-festival-2026']]);
    $festivalEdition = Event::factory()->create(['extras' => ['collection' => 'moers-festival-2024']]);
    $otherCollection = Event::factory()->create(['extras' => ['collection' => 'stadtfest-2026']]);
    $withoutCollection = Event::factory()->notPublished()->create();

    backfillOwners(fn () => [$festivalEdition, $otherCollection, $withoutCollection]);

    expect(ownerSlug($organised))->toBe($organiser->slug)
        ->and(ownerSlug($organisedFestivalEdition))->toBe($organiser->slug)
        ->and(ownerSlug($festivalEdition))->toBe('moers-festival')
        ->and(ownerSlug($otherCollection))->toBe('mein-moers')
        ->and(ownerSlug($withoutCollection))->toBe('mein-moers');
});

it('gives places to the festival when the festival importer made them or only festival events use them', function () {
    $festival = Organisation::festival();
    $imported = Location::factory()->create(['extras' => ['external_id' => 12]]);
    $festivalVenue = Location::factory()->create();
    Event::factory()->count(2)->create(['place_id' => $festivalVenue->id, 'organisation_id' => $festival->id]);
    $sharedVenue = Location::factory()->create();
    Event::factory()->create(['place_id' => $sharedVenue->id, 'organisation_id' => $festival->id]);
    Event::factory()->create(['place_id' => $sharedVenue->id]);
    $cityVenue = Location::factory()->create();
    Event::factory()->create(['place_id' => $cityVenue->id]);
    $unused = Location::factory()->create();

    backfillOwners(fn () => [$imported, $festivalVenue, $sharedVenue, $cityVenue, $unused]);

    expect(ownerSlug($imported))->toBe('moers-festival')
        ->and(ownerSlug($festivalVenue))->toBe('moers-festival')
        ->and(ownerSlug($sharedVenue))->toBe('mein-moers')
        ->and(ownerSlug($cityVenue))->toBe('mein-moers')
        ->and(ownerSlug($unused))->toBe('mein-moers');
});

it('gives pages to the owner of the event or post that shows them', function () {
    $organiser = Organisation::factory()->create();
    $festivalEventPage = Page::factory()->create();
    Event::factory()->create(['page_id' => $festivalEventPage->id, 'organisation_id' => Organisation::festival()->id]);
    $organisedEventPage = Page::factory()->create();
    Event::factory()->create(['page_id' => $organisedEventPage->id, 'organisation_id' => $organiser->id]);
    $mixedPage = Page::factory()->create();
    Event::factory()->create(['page_id' => $mixedPage->id]);
    Post::factory()->create(['page_id' => $mixedPage->id, 'organisation_id' => Organisation::festival()->id]);
    $cityPostPage = Page::factory()->create();
    Post::factory()->create(['page_id' => $cityPostPage->id, 'organisation_id' => Organisation::city()->id]);
    $unused = Page::factory()->create();

    backfillOwners(fn () => [$festivalEventPage, $organisedEventPage, $mixedPage, $cityPostPage, $unused]);

    expect(ownerSlug($festivalEventPage))->toBe('moers-festival')
        ->and(ownerSlug($organisedEventPage))->toBe($organiser->slug)
        ->and(ownerSlug($mixedPage))->toBe('moers-festival')
        ->and(ownerSlug($cityPostPage))->toBe('mein-moers')
        ->and(ownerSlug($unused))->toBe('mein-moers');
});

it('gives tickets and livestream schedules to the owner of their events', function () {
    $organiser = Organisation::factory()->create();
    $festivalEvent = Event::factory()->create(['organisation_id' => Organisation::festival()->id]);
    $cityEvent = Event::factory()->create();
    $organisedEvent = Event::factory()->create(['organisation_id' => $organiser->id]);

    $mixedTicket = Ticket::factory()->create();
    DB::table('ticket_assignments')->insert([['ticket_id' => $mixedTicket->id, 'event_id' => $cityEvent->id], ['ticket_id' => $mixedTicket->id, 'event_id' => $festivalEvent->id]]);
    $organisedTicket = Ticket::factory()->create();
    DB::table('ticket_assignments')->insert(['ticket_id' => $organisedTicket->id, 'event_id' => $organisedEvent->id]);
    $unlinkedTicket = Ticket::factory()->create();

    $cityStream = LivestreamSchedule::factory()->create();
    $cityStream->events()->attach($cityEvent);
    $festivalStream = LivestreamSchedule::factory()->create();
    $festivalStream->events()->attach([$cityEvent->id, $festivalEvent->id]);
    $unlinkedStream = LivestreamSchedule::factory()->create();

    backfillOwners(fn () => [$mixedTicket, $organisedTicket, $unlinkedTicket, $cityStream, $festivalStream, $unlinkedStream]);

    expect(ownerSlug($mixedTicket))->toBe('moers-festival')
        ->and(ownerSlug($organisedTicket))->toBe($organiser->slug)
        ->and(ownerSlug($unlinkedTicket))->toBe('mein-moers')
        ->and(ownerSlug($cityStream))->toBe('mein-moers')
        ->and(ownerSlug($festivalStream))->toBe('moers-festival')
        ->and(ownerSlug($unlinkedStream))->toBe('moers-festival');
});

it('gives radio, parking, waste and trackers to the city', function (string $model) {
    $content = $model::factory()->create();

    backfillOwners(fn () => [$content]);

    expect(ownerSlug($content))->toBe('mein-moers');
})->with([
    'radio broadcasts' => RadioBroadcast::class,
    'parking areas' => ParkingArea::class,
    'waste streets' => RubbishStreet::class,
    'trackers' => Tracker::class,
]);

it('leaves content that has an owner alone and can run again', function () {
    $organiser = Organisation::factory()->create();
    $owned = Feed::factory()->create(['identifier' => 'eigener-feed', 'organisation_id' => $organiser->id]);
    $unowned = Feed::factory()->create(['identifier' => 'stadt']);

    backfillOwners(fn () => [$unowned]);
    contentOwnershipMigration('2026_12_02_122755_backfill_content_organisations')->up();

    expect(ownerSlug($owned))->toBe($organiser->slug)
        ->and(ownerSlug($unowned))->toBe('mein-moers');
});

it('gives events their missing organiser back when it is rolled back', function () {
    $organiser = Organisation::factory()->create();
    $organised = Event::factory()->create(['organisation_id' => $organiser->id]);
    $cityOwned = Event::factory()->create();
    $festivalOwned = Event::factory()->create(['extras' => ['collection' => 'moers-festival-2026']]);

    contentOwnershipMigration('2026_12_02_122757_require_content_organisations')->down();
    contentOwnershipMigration('2026_12_02_122755_backfill_content_organisations')->down();

    expect(DB::table('events')->where('id', $cityOwned->id)->value('organisation_id'))->toBeNull()
        ->and(DB::table('events')->where('id', $organised->id)->value('organisation_id'))->toBe($organiser->id)
        ->and(DB::table('events')->where('id', $festivalOwned->id)->value('organisation_id'))->toBe(Organisation::festival()->id);
});

it('drops and adds the ownership columns again', function () {
    $migrations = [
        contentOwnershipMigration('2026_12_02_122752_add_organisation_ownership_to_content_tables'),
        contentOwnershipMigration('2026_12_02_122755_backfill_content_organisations'),
        contentOwnershipMigration('2026_12_02_122757_require_content_organisations'),
    ];
    Post::factory()->create();

    foreach (array_reverse($migrations) as $migration) {
        $migration->down();
    }

    expect(Schema::hasColumn('posts', 'organisation_id'))->toBeFalse()
        ->and(Schema::hasColumn('events', 'created_by'))->toBeFalse()
        ->and(Schema::hasColumn('events', 'organisation_id'))->toBeTrue();

    foreach ($migrations as $migration) {
        $migration->up();
    }

    expect(DB::table('posts')->whereNull('organisation_id')->exists())->toBeFalse()
        ->and(Schema::hasColumn('mm_pages', 'created_by'))->toBeTrue();
});

it('requires an owner', function () {
    Post::factory()->create(['organisation_id' => null]);
})->throws(QueryException::class, 'organisation_id');

it('does not delete an organisation that owns content', function (string $model) {
    $organisation = Organisation::factory()->create();
    $model::factory()->create(['organisation_id' => $organisation->id]);

    $organisation->forceDelete();
})->throws(QueryException::class, 'violates RESTRICT setting of foreign key constraint')->with([
    'posts' => Post::class,
    'events' => Event::class,
    'pages' => Page::class,
    'waste streets' => RubbishStreet::class,
]);

it('restricts deleting an organisation that owns events', function () {
    $definition = DB::selectOne("SELECT pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conname = 'events_organisation_id_foreign'");

    expect($definition->definition)->toBe('FOREIGN KEY (organisation_id) REFERENCES organisations(id) ON DELETE RESTRICT');
});
