<?php

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Tracker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Events\Models\Event;
use Modules\Events\Models\LivestreamSchedule;
use Modules\Locations\Models\Location;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

use function Pest\Laravel\getJson;

beforeEach(function () {
    config([
        'app.url' => 'https://moers.app',
        'media-library.disk_name' => 'media',
        'festival.current_collection' => 'moers-festival-2026',
        'festival.stream.url' => 'https://moers.app/live/stream.m3u8',
        'festival.news.page_slug_sections' => ['n', 'news', 'neuigkeiten'],
    ]);

    Storage::fake(disk: 'media', config: ['url' => 'https://moers.app/media']);
});

test('festival ios app update endpoint returns disabled defaults', function () {
    config([
        'festival.ios_app_update.force_update' => false,
        'festival.ios_app_update.enable_closing' => false,
    ]);

    getJson('/api/v1/festival/update/app/ios')
        ->assertOk()
        ->assertJson([
            'data' => [
                'force_update' => false,
                'enable_closing' => false,
            ],
        ]);
});

test('festival ios app update endpoint returns configured force update values', function () {
    config([
        'festival.ios_app_update.force_update' => true,
        'festival.ios_app_update.enable_closing' => true,
    ]);

    getJson('/api/v1/festival/update/app/ios')
        ->assertOk()
        ->assertJson([
            'data' => [
                'force_update' => true,
                'enable_closing' => true,
            ],
        ]);
});

function createFestivalEvent(array $overrides = []): Event
{
    $page = Page::factory()->published()->create([
        'title' => ['en' => 'Festival Event'],
        'slug' => ['en' => 'festival-event'],
        'summary' => ['en' => 'A festival page'],
    ]);

    PageBlock::factory()->published()->create([
        'page_id' => $page->id,
        'type' => 'tip-tap-text',
        'order' => 1,
        'data' => [
            'en' => [
                'text' => [
                    'type' => 'doc',
                    'content' => [
                        [
                            'type' => 'paragraph',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => 'Festival body copy.',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $location = Location::factory()->create([
        'name' => ['en' => 'Festivalhalle'],
        'street_name' => 'Filder Str.',
        'street_number' => '142',
        'postalcode' => '47447',
        'postal_town' => 'Moers',
        'country_code' => 'DE',
        'lat' => 51.451,
        'lng' => 6.624,
        'tags' => ['en' => 'Hall'],
        'extras' => ['external_id' => 15],
    ]);

    $location
        ->addMedia(UploadedFile::fake()->image('location-header.jpg'))
        ->toMediaCollection('header');

    $event = Event::factory()->published()->create(array_replace_recursive([
        'name' => ['en' => 'Opening Night'],
        'description' => ['en' => 'Kickoff concert'],
        'category' => ['en' => 'Concert'],
        'start_date' => now()->addDay()->setTime(18, 0),
        'end_date' => now()->addDay()->setTime(19, 30),
        'page_id' => $page->id,
        'place_id' => $location->id,
        'extras' => [
            'external_id' => 42,
            'lineup' => ['Artist One', 'Artist Two'],
            'collection' => 'moers-festival-2026',
            'open_end' => false,
        ],
    ], $overrides));

    $event
        ->addMedia(UploadedFile::fake()->image('event-header.jpg'))
        ->toMediaCollection('header');

    return $event;
}

function createFestivalNewsPost(array $postOverrides = [], array $pageOverrides = []): Post
{
    $page = Page::factory()->published()->create(array_replace_recursive([
        'title' => ['en' => 'Festival News Page'],
        'slug' => ['en' => '/festival26/news/festival-update'],
        'summary' => ['en' => 'A festival news page'],
    ], $pageOverrides));

    PageBlock::factory()->published()->create([
        'page_id' => $page->id,
        'type' => 'tip-tap-text',
        'order' => 1,
        'data' => [
            'en' => [
                'text' => [
                    'type' => 'doc',
                    'content' => [
                        [
                            'type' => 'paragraph',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => 'Festival news body copy.',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $post = Post::factory()->published()->create(array_replace_recursive([
        'title' => ['en' => 'Festival Update'],
        'summary' => ['en' => 'Important update'],
        'page_id' => $page->id,
    ], $postOverrides));

    $post
        ->addMedia(UploadedFile::fake()->image('post-header.jpg'))
        ->toMediaCollection('header');

    return $post;
}

test('festival events endpoints keep the legacy payload shape', function () {
    $event = createFestivalEvent();

    Event::factory()->published()->create([
        'name' => ['en' => 'Legacy Event'],
        'extras' => [
            'external_id' => 99,
            'collection' => 'moers-festival-2025',
        ],
    ]);

    $index = getJson('https://moers.app/api/v1/festival/events');

    $index->assertOk()
        ->assertJsonPath('data.0.id', $event->id)
        ->assertJsonPath('data.0.collection', 'festival26')
        ->assertJsonPath('data.0.extras.collection', 'festival26')
        ->assertJsonPath('data.0.place.id', $event->place_id)
        ->assertJsonPath('data.0.place.media_collections.header.0.collection_name', 'header')
        ->assertJsonPath('meta.path', 'https://moers.app/api/v1/festival/events');

    expect($index->json('data.0.media_collections.header.0.full_url'))
        ->toStartWith('https://moers.app/media/');

    getJson("https://moers.app/api/v1/festival/events/{$event->id}")
        ->assertOk()
        ->assertJsonPath('data.page.id', $event->page_id)
        ->assertJsonPath('data.place.id', $event->place_id)
        ->assertJsonPath('data.collection', 'festival26');

    getJson('https://moers.app/api/v1/festival/content')
        ->assertOk()
        ->assertJsonPath('data.0.page.id', $event->page_id)
        ->assertJsonPath('data.0.page.blocks.0.type', 'tip-tap-text');

    $festivalEvent = getJson("https://moers.app/api/v1/festival/events/{$event->id}/page");

    $festivalEvent->assertOk()
        ->assertJsonPath('data.event.id', $event->id)
        ->assertJsonPath('data.place.id', $event->place_id)
        ->assertJsonPath('data.page.id', $event->page_id);

    expect($festivalEvent->json('data.header.full_url'))
        ->toStartWith('https://moers.app/media/');
});

test('festival event endpoints preserve preview flags', function () {
    $event = createFestivalEvent([
        'extras' => [
            'external_id' => 77,
            'lineup' => ['Preview Artist'],
            'collection' => 'moers-festival-2026',
            'open_end' => false,
            'schedule_display' => 'date',
            'is_preview' => true,
        ],
    ]);

    getJson('https://moers.app/api/v1/festival/events')
        ->assertOk()
        ->assertJsonPath('data.0.extras.is_preview', true)
        ->assertJsonPath('data.0.extras.schedule_display', 'date');

    getJson("https://moers.app/api/v1/festival/events/{$event->id}")
        ->assertOk()
        ->assertJsonPath('data.extras.is_preview', true)
        ->assertJsonPath('data.extras.schedule_display', 'date');

    getJson("https://moers.app/api/v1/festival/events/{$event->id}/page")
        ->assertOk()
        ->assertJsonPath('data.event.extras.is_preview', true)
        ->assertJsonPath('data.event.extras.schedule_display', 'date');
});

test('festival venues endpoints filter by the current collection', function () {
    $event = createFestivalEvent();

    $venueList = getJson('https://moers.app/api/v1/festival/locations');

    $venueList->assertOk()
        ->assertJsonPath('data.0.id', $event->place_id)
        ->assertJsonPath('data.0.events.0.id', $event->id)
        ->assertJsonPath('data.0.events.0.collection', 'festival26')
        ->assertJsonPath('data.0.media_collections.header.0.collection_name', 'header');

    getJson("https://moers.app/api/v1/festival/locations/{$event->place_id}")
        ->assertOk()
        ->assertJsonPath('data.id', $event->place_id)
        ->assertJsonPath('data.media_collections.header.0.collection_name', 'header')
        ->assertJsonPath('data.events.0.id', $event->id);

    getJson('https://moers.app/api/v1/festival/map/venues')
        ->assertOk()
        ->assertJsonPath('data.0.id', $event->place_id)
        ->assertJsonPath('data.0.media_collections.header.0.collection_name', 'header');

    getJson("https://moers.app/api/v1/festival/map/venues/{$event->place_id}")
        ->assertOk()
        ->assertJsonPath('data.media_collections.header.0.collection_name', 'header')
        ->assertJsonPath('data.events.0.id', $event->id);
});

test('festival feed endpoints resolve numeric IDs and identifiers under the compat prefix', function (string $keyType): void {
    $event = createFestivalEvent();

    $feed = Feed::factory()->create([
        'id' => 7,
        'identifier' => 'moers-festival-news',
        'name' => ['en' => 'Festival News'],
    ]);

    $post = Post::factory()->published()->create([
        'title' => ['en' => 'Festival Update'],
        'summary' => ['en' => 'Important update'],
    ]);

    $post
        ->addMedia(UploadedFile::fake()->image('post-header.jpg'))
        ->toMediaCollection('header');

    $feed->posts()->attach($post->id, ['order' => 1]);

    $feedKey = $keyType === 'id' ? $feed->id : $feed->identifier;

    getJson("https://moers.app/api/v1/festival/pages/{$event->page_id}")
        ->assertOk()
        ->assertJsonPath('data.id', $event->page_id)
        ->assertJsonPath('data.blocks.0.type', 'tip-tap-text');

    getJson("https://moers.app/api/v1/festival/feeds/{$feedKey}")
        ->assertOk()
        ->assertJsonPath('data.id', $feed->id)
        ->assertJsonPath('data.posts.0.id', $post->id);

    $feedPosts = getJson("https://moers.app/api/v1/festival/feeds/{$feedKey}/posts?page[size]=1&page[number]=1");

    $feedPosts->assertOk()
        ->assertJsonPath('data.0.id', $post->id)
        ->assertJsonPath('meta.path', "https://moers.app/api/v1/festival/feeds/{$feedKey}/posts");

    expect($feedPosts->json('data.0.media_collections.header.0.full_url'))
        ->toStartWith('https://moers.app/media/');

    getJson("https://moers.app/api/v1/festival/posts/{$post->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $post->id);
})->with(['id', 'identifier']);

test('festival news selects both authoritative feed identifiers and page-backed posts', function (string $identifier): void {
    $feed = Feed::query()->byIdentifier($identifier)->first()
        ?? Feed::factory()->create([
            'identifier' => $identifier,
            'name' => ['en' => 'Festival News'],
        ]);

    $post = Post::factory()->published()->create([
        'title' => ['en' => 'Festival Feed Update'],
        'summary' => ['en' => 'Update from the festival feed'],
        'published_at' => now()->subDay(),
    ]);

    $post
        ->addMedia(UploadedFile::fake()->image('festival-feed-header.jpg'))
        ->toMediaCollection('header');

    $feed->posts()->attach($post->id, ['order' => 1]);

    $pageBackedPost = createFestivalNewsPost(['published_at' => now()->subHour()]);
    $unrelatedFeed = Feed::factory()->create(['identifier' => 'city-news']);
    $unrelatedPost = Post::factory()->published()->create();
    $unrelatedFeed->posts()->attach($unrelatedPost->id);

    foreach ([
        ['published_at' => null],
        ['published_at' => now()->addDay()],
        ['archived_at' => now()],
        ['deleted_at' => now()],
    ] as $hiddenAttributes) {
        $hiddenPost = Post::factory()->published()->create([
            'page_id' => $pageBackedPost->page_id,
            ...$hiddenAttributes,
        ]);
        $feed->posts()->attach($hiddenPost->id);
    }

    $firstPage = getJson('https://moers.app/api/v1/festival/news?page[size]=1&page[number]=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $post->id)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.path', 'https://moers.app/api/v1/festival/news');

    expect($firstPage->json('data.0.media_collections.header.0.full_url'))
        ->toStartWith('https://moers.app/media/');

    getJson('https://moers.app/api/v1/festival/news?page[size]=1&page[number]=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $pageBackedPost->id)
        ->assertJsonPath('meta.total', 2);

    config(['festival.news.page_slug_sections' => []]);

    getJson('https://moers.app/api/v1/festival/news?page[size]=10&page[number]=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $post->id)
        ->assertJsonPath('meta.total', 1);
})->with(['moers-festival-news', 'moers-festival-instagram']);

test('festival news endpoint returns page-backed festival posts without touching old feeds', function () {
    Feed::factory()->create([
        'id' => 3,
        'name' => ['en' => 'NRZ'],
    ]);

    $genericPost = Post::factory()->published()->create([
        'title' => ['en' => 'Generic City News'],
        'summary' => ['en' => 'Should stay out of the festival endpoint'],
    ]);

    Feed::findOrFail(3)->posts()->attach($genericPost->id, ['order' => 1]);

    $festivalPost = createFestivalNewsPost();

    getJson('https://moers.app/api/v1/festival/news?page[size]=10&page[number]=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $festivalPost->id);
});

test('festival stream and tracker endpoints resolve from the new backend', function () {
    $event = createFestivalEvent();

    $schedule = LivestreamSchedule::factory()->create([
        'title' => 'Main Stream',
        'start_date' => now()->addHour(),
        'end_date' => now()->addHours(2),
    ]);

    $schedule->events()->attach($event->id);

    Tracker::query()->create([
        'device_id' => 'moers_festival_pax_counter_1',
        'name' => 'Tracker 1',
        'description' => 'Main gate',
        'is_enabled' => true,
        'type' => 'pax',
    ]);

    getJson('https://moers.app/api/v1/festival/stream')
        ->assertOk()
        ->assertJsonPath('url', 'https://moers.app/live/stream.m3u8')
        ->assertJsonPath('events.0.id', $event->id)
        ->assertJsonPath('events.0.collection', 'festival26');

    getJson('https://moers.app/api/v2/tracker')
        ->assertOk()
        ->assertJsonPath('0.device_id', 'moers_festival_pax_counter_1')
        ->assertJsonPath('0.is_enabled', true);
});
