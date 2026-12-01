<?php

use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Modules\Events\Models\Event;
use Modules\Locations\Models\Location;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Storage::fake('media');
    config(['app.url' => 'https://moers.app', 'festival.current_collection' => 'moers-festival-2026']);
});

function festivalEvent(array $attributes = [], string $collection = 'moers-festival-2026', bool $imported = true): Event
{
    return Event::factory()->published()->create(array_replace_recursive([
        'url' => null,
        'extras' => array_filter([
            'collection' => $collection,
            'external_id' => $imported ? random_int(1, 1_000_000) : null,
        ]),
    ], $attributes));
}

test('the events of the current festival are listed chronologically with their bodies', function () {
    $venue = Location::factory()->create(['name' => ['en' => 'Festivalhalle'], 'lat' => 51.451, 'lng' => 6.624]);
    $page = Page::factory()->published()->create(['slug' => ['en' => 'festival26/opening-night']]);
    PageBlock::factory()->published()->create(['page_id' => $page->id, 'type' => 'tip-tap-text-with-media', 'order' => 1, 'data' => ['en' => [
        'title' => 'About',
        'text' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Big band.', 'marks' => [['type' => 'bold']]]]]]],
    ]]]);

    $late = festivalEvent(['name' => ['en' => 'Late Set'], 'start_date' => Carbon::parse('2026-05-23 22:00:00')]);
    $opening = festivalEvent([
        'name' => ['en' => 'Opening Night'],
        'start_date' => Carbon::parse('2026-05-22 18:00:00'),
        'end_date' => Carbon::parse('2026-05-22 19:30:00'),
        'place_id' => $venue->id,
        'page_id' => $page->id,
        'extras' => ['lineup' => ['Artist One', 'Artist Two'], 'open_end' => true, 'schedule_display' => 'date'],
    ]);
    $opening->addMedia(UploadedFile::fake()->image('header.jpg', 1600, 900))->toMediaCollection(Event::HEADER_MEDIA_COLLECTION);
    festivalEvent(collection: 'moers-festival-2025');
    festivalEvent(imported: false);

    $response = getJson('https://moers.app/api/v2/festival/events')->assertSuccessful()->assertHeader('ETag');

    expect($response->json('data.*.id'))->toBe([$opening->id, $late->id])
        ->and($response->json('data.0'))->toMatchArray([
            'id' => $opening->id,
            'title' => 'Opening Night',
            'start_date' => '2026-05-22T18:00:00Z',
            'end_date' => '2026-05-22T19:30:00Z',
            'schedule_display' => 'date',
            'open_end' => true,
            'artists' => ['Artist One', 'Artist Two'],
            'venue_id' => $venue->id,
            'url' => 'https://moers.app/en/festival26/opening-night',
        ])
        ->and($response->json('data.0.image.width'))->toBe(1200)
        ->and($response->json('data.0.image.height'))->toBe(675)
        ->and($response->json('data.0.body'))->toBe([
            ['type' => 'text', 'text' => ['type' => 'doc', 'content' => [['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'About']]]]]],
            ['type' => 'text', 'text' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Big band.', 'marks' => [['type' => 'bold']]]]]]]],
        ])
        ->and($response->json('data.1'))->toMatchArray(['venue_id' => null, 'url' => null, 'body' => [], 'artists' => [], 'schedule_display' => 'date_time'])
        ->and($response->json('data.1'))->not->toHaveKey('image');
});

test('an event links to its own address before its page and not to a page without a slug', function () {
    $page = Page::factory()->published()->create(['slug' => ['en' => 'festival26/opening-night']]);
    $pageWithoutSlug = Page::factory()->published()->create(['slug' => ['en' => '']]);
    $linked = festivalEvent(['url' => 'https://tickets.example.com/opening', 'page_id' => $page->id]);
    $unlinked = festivalEvent(['page_id' => $pageWithoutSlug->id]);

    getJson("/api/v2/festival/events/{$linked->id}")->assertJsonPath('data.url', 'https://tickets.example.com/opening');
    getJson("/api/v2/festival/events/{$unlinked->id}")->assertJsonPath('data.url', null);
});

test('an event of the current festival can be loaded on its own', function () {
    $event = festivalEvent(['name' => ['en' => 'Opening Night']]);
    $other = festivalEvent(collection: 'moers-festival-2025');

    getJson("/api/v2/festival/events/{$event->id}")->assertSuccessful()->assertJsonPath('data.title', 'Opening Night');
    getJson("/api/v2/festival/events/{$other->id}")->assertNotFound()->assertExactJson(['message' => 'Not Found']);
});

test('an unscheduled event does not reveal its venue yet', function () {
    $venue = Location::factory()->create(['lat' => 51.4, 'lng' => 6.6]);
    $event = festivalEvent(['place_id' => $venue->id, 'start_date' => null]);

    getJson("/api/v2/festival/events/{$event->id}")->assertSuccessful()->assertJsonPath('data.venue_id', null);
});
