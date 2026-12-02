<?php

use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Events\Models\Event;
use Modules\Locations\Models\Location;
use Modules\Multimedia\Models\RadioBroadcast;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;
use PHPUnit\Framework\AssertionFailedError;

use function Pest\Laravel\getJson;

/**
 * Every response of a documented route is checked against openapi.yml by Tests\TestCase. These
 * tests reach the operations that no other test covers, so each one is checked at least once.
 */
beforeEach(function () {
    Storage::fake('media');

    config([
        'app.url' => 'https://moers.app',
        'festival.current_collection' => 'moers-festival-2026',
    ]);
});

test('festival content matches the spec', function () {
    $page = Page::factory()->published()->create(['title' => ['en' => 'Opening'], 'slug' => ['en' => 'opening']]);
    PageBlock::factory()->published()->create([
        'page_id' => $page->id,
        'type' => 'tip-tap-text',
        'order' => 1,
        'data' => ['en' => ['text' => ['type' => 'doc', 'content' => []]]],
    ]);
    $location = Location::factory()->create(['name' => ['en' => 'Festivalhalle'], 'lat' => 51.451, 'lng' => 6.624]);

    $event = Event::factory()->published()->create([
        'name' => ['en' => 'Opening Night'],
        'start_date' => now()->addDay(),
        'end_date' => now()->addDay()->addHour(),
        'page_id' => $page->id,
        'place_id' => $location->id,
        'extras' => ['external_id' => 42, 'collection' => 'moers-festival-2026'],
    ]);
    $event->addMedia(UploadedFile::fake()->image('header.jpg'))->toMediaCollection('header');

    getJson('/api/v1/festival/content')
        ->assertOk()
        ->assertJsonPath('data.0.id', $event->id)
        ->assertJsonPath('data.0.page.id', $page->id);
});

test('festival posts match the spec', function () {
    $post = Post::factory()->published()->create(['title' => ['en' => 'Festival Update']]);
    $post->addMedia(UploadedFile::fake()->image('header.jpg'))->toMediaCollection('header');

    getJson("/api/v1/festival/posts/{$post->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $post->id);

    getJson('/api/v1/festival/posts/'.($post->id + 1))->assertNotFound();
});

test('feed posts match the spec', function () {
    $feed = Feed::factory()->create();
    $post = Post::factory()->published()->create();
    $feed->posts()->attach($post->id, ['order' => 1]);

    getJson("/api/v1/feeds/{$feed->id}/posts")
        ->assertOk()
        ->assertJsonPath('data.0.id', $post->id);
});

test('radio broadcasts match the spec', function () {
    $broadcast = RadioBroadcast::factory()->create();

    getJson("/api/v1/radio-broadcasts/{$broadcast->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $broadcast->id);
});

test('responses that do not match the spec fail the test', function () {
    $this->withoutOpenApiValidation();

    app('router')->getRoutes()->getByName('festival.v1.update.app.ios')->uses(
        fn () => response()->json(['data' => ['force_update' => 'yes']])
    );

    $response = getJson('/api/v1/festival/update/app/ios')->assertOk();

    expect(fn () => $this->assertResponseMatchesOpenApiSpec($response))
        ->toThrow(AssertionFailedError::class, 'does not match openapi.yml');
});
