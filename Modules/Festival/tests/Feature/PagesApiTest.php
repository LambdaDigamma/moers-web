<?php

use App\Festival\FestivalFeed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Content\Assets\AssetRepository;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Models\Asset;
use Modules\Content\Models\Entry;
use Modules\Content\Revisions\EntryRevisions;
use Modules\Festival\Http\Resources\NewsItemResource;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Post;

use function Pest\Laravel\getJson;

beforeEach(function () {
    config(['media-library.disk_name' => 'media', 'app.url' => 'https://moers.app']);
    Storage::fake('media');
});

/**
 * @param  list<array<string, mixed>>  $blocks
 */
function pagesApiPage(array $blocks, string $title = 'Programm', bool $published = true, ?Organisation $organisation = null): Entry
{
    return app(EntryRepository::class)->create($organisation ?? Organisation::festival(), 'pages', ['title' => $title, 'blocks' => $blocks], published: $published);
}

function pagesApiUrl(Entry $page): string
{
    return "https://moers.app/api/v2/festival/pages/{$page->id}";
}

function pagesApiImage(string $name = 'banner.jpg'): Asset
{
    return app(AssetRepository::class)->upload(Organisation::festival(), 'pages', UploadedFile::fake()->image($name, 1600, 900), ['alt' => 'Bühne', 'credits' => 'Foto: Festival']);
}

/**
 * @return array<string, mixed>
 */
function pagesApiBanner(string $id, Asset $image, ?string $link = null, array $values = []): array
{
    return array_filter(['id' => $id, 'type' => 'banner', 'enabled' => true, 'image' => $image->path, 'title' => 'Festival', 'link' => $link, ...$values]);
}

/**
 * @return array<string, mixed>
 */
function pagesApiText(string $id, string $text = 'Hallo', ?string $heading = null): array
{
    return array_filter(['id' => $id, 'type' => 'text', 'enabled' => true, 'heading' => $heading, 'body' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]]);
}

/**
 * @param  list<Post>  $posts
 * @return array<string, mixed>
 */
function pagesApiPosts(string $id, array $posts, array $values = []): array
{
    return ['id' => $id, 'type' => 'posts', 'enabled' => true, 'layout' => 'list', 'posts' => array_map(fn (Post $post): string => (string) $post->id, $posts), ...$values];
}

/**
 * The post as a NewsItem, the way the apps receive it.
 *
 * @return array<string, mixed>
 */
function pagesApiItem(Post $post): array
{
    return json_decode(json_encode((new NewsItemResource($post->fresh()))->resolve()), true);
}

/**
 * Publishes an English localization of the page that overrides the values.
 *
 * @param  array<string, mixed>  $values
 */
function pagesApiPublishInEnglish(Entry $page, array $values): Entry
{
    $english = app(EntryRepository::class)->localization($page, 'en');
    $english = app(EntryRevisions::class)->save($english, $values, $english->version);

    return app(EntryRevisions::class)->publish($english, $english->version);
}

/**
 * Takes the page offline in the sites.
 */
function pagesApiUnpublish(Entry $page, string ...$sites): Entry
{
    foreach ($sites as $site) {
        $entry = app(EntryRepository::class)->forSite($page, $site);
        app(EntryRevisions::class)->unpublish($entry, $entry->version);
    }

    return $page->fresh();
}

test('a page serves its feed sections, picked posts, text and banners', function () {
    $feed = festivalFeed(FestivalFeed::News->value);
    $latest = festivalPost($feed, ['title' => ['de' => 'Neu', 'en' => 'New'], 'published_at' => now()]);
    $picked = festivalPost($feed, ['title' => ['de' => 'Ausgewählt', 'en' => 'Picked'], 'published_at' => now()->subWeek()]);
    $linked = festivalPost($feed, ['title' => ['de' => 'Verlinkt', 'en' => 'Linked'], 'published_at' => now()->subMonth()]);
    $image = pagesApiImage();
    $programme = pagesApiPage([], 'Programm');

    $page = pagesApiPage([
        pagesApiText('intro', 'Willkommen beim Festival', 'Hallo'),
        ['id' => 'latest', 'type' => 'feed_section', 'enabled' => true, 'layout' => 'list', 'limit' => 1, 'feeds' => [(string) $feed->id], 'link_title' => 'Alle', 'link_url' => 'https://moers-festival.de/news'],
        pagesApiPosts('picked', [$picked], ['title' => 'Tipps', 'layout' => 'list']),
        pagesApiBanner('to-post', $image, "post::{$linked->id}", ['subtitle' => 'Jetzt lesen']),
        pagesApiBanner('to-page', $image, "entry::{$programme->id}"),
        pagesApiBanner('to-url', $image, 'https://moers-festival.de'),
    ], 'Start');

    $picture = app(AssetRepository::class)->delivery($image->fresh());

    getJson(pagesApiUrl($page), ['Accept-Language' => 'de'])
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $page->id,
            'title' => 'Start',
            'blocks' => [
                ['type' => 'text', 'id' => 'intro', 'heading' => 'Hallo', 'text' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Willkommen beim Festival']]]]]],
                ['type' => 'section', 'id' => 'latest', 'layout' => 'list', 'title' => $feed->getTranslation('name', 'de'), 'items' => [pagesApiItem($latest)], 'link' => ['title' => 'Alle', 'url' => 'https://moers-festival.de/news']],
                ['type' => 'section', 'id' => 'picked', 'layout' => 'list', 'title' => 'Tipps', 'items' => [pagesApiItem($picked)]],
                ['type' => 'banner', 'id' => 'to-post', 'image' => $picture, 'title' => 'Festival', 'subtitle' => 'Jetzt lesen', 'post' => pagesApiItem($linked)],
                ['type' => 'banner', 'id' => 'to-page', 'image' => $picture, 'title' => 'Festival', 'page' => ['id' => $programme->id, 'title' => 'Programm']],
                ['type' => 'banner', 'id' => 'to-url', 'image' => $picture, 'title' => 'Festival', 'url' => 'https://moers-festival.de'],
            ],
        ]]);

    expect($picture)->toMatchArray(['alt' => 'Bühne', 'credits' => 'Foto: Festival']);
});

test('a page leaves out the title of a section that hides it and the link of a banner to a page that is not published', function () {
    $feed = festivalFeed(FestivalFeed::News->value);
    festivalPost($feed);
    $draft = pagesApiPage([], 'Entwurf', published: false);

    $page = pagesApiPage([
        ['id' => 'latest', 'type' => 'feed_section', 'enabled' => true, 'layout' => 'list', 'limit' => 3, 'show_title' => false, 'feeds' => [(string) $feed->id]],
        pagesApiBanner('to-draft', pagesApiImage(), "entry::{$draft->id}"),
    ]);

    $blocks = getJson(pagesApiUrl($page))->assertOk()->json('data.blocks');

    expect($blocks[0])->not->toHaveKey('title')
        ->and(array_keys($blocks[1]))->toBe(['type', 'id', 'image', 'title']);
});

test('a page is served in English and falls back to German while its English version is missing or not published', function () {
    $programme = pagesApiPage([], 'Programm');
    $page = pagesApiPage([pagesApiText('intro', 'Hallo'), pagesApiBanner('to-page', pagesApiImage(), "entry::{$programme->id}")], 'Start');
    $entries = app(EntryRepository::class);
    pagesApiUnpublish($page, 'en');
    pagesApiUnpublish($programme, 'en');
    $english = $entries->localization($page, 'en');
    $entries->save($english, ['title' => 'Home', 'blocks' => [pagesApiText('intro', 'Hello'), pagesApiBanner('to-page', Asset::query()->sole(), "entry::{$programme->id}")]], $english->version);

    getJson(pagesApiUrl($page), ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertHeader('Content-Language', 'en')
        ->assertJsonPath('data.title', 'Start')
        ->assertJsonPath('data.blocks.0.text.content.0.content.0.text', 'Hallo')
        ->assertJsonPath('data.blocks.1.page', ['id' => $programme->id, 'title' => 'Programm']);

    $english = $entries->localization($page, 'en');
    app(EntryRevisions::class)->publish($english, $english->version);
    pagesApiPublishInEnglish($programme, ['title' => 'Programme']);

    getJson(pagesApiUrl($page), ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonPath('data.id', $page->id)
        ->assertJsonPath('data.title', 'Home')
        ->assertJsonPath('data.blocks.0.text.content.0.content.0.text', 'Hello')
        ->assertJsonPath('data.blocks.1.page', ['id' => $programme->id, 'title' => 'Programme']);

    getJson(pagesApiUrl($page), ['Accept-Language' => 'de'])->assertJsonPath('data.title', 'Start');

    $entries->localization($page, 'en')->forceDelete();

    getJson(pagesApiUrl($page), ['Accept-Language' => 'en'])->assertOk()->assertJsonPath('data.title', 'Start');
});

test('an English page shows a change to the German fields it inherits at once', function () {
    $page = pagesApiPage([pagesApiText('intro', 'Hallo')], 'Start');
    pagesApiPublishInEnglish($page, ['title' => 'Home']);

    getJson(pagesApiUrl($page), ['Accept-Language' => 'en'])->assertJsonPath('data.blocks.0.text.content.0.content.0.text', 'Hallo');

    $revisions = app(EntryRevisions::class);
    $saved = $revisions->save($page, ['title' => 'Start', 'blocks' => [pagesApiText('intro', 'Servus')]], $page->version);
    $revisions->publish($saved, $saved->version);

    getJson(pagesApiUrl($page), ['Accept-Language' => 'en'])
        ->assertJsonPath('data.title', 'Home')
        ->assertJsonPath('data.blocks.0.text.content.0.content.0.text', 'Servus');
});

test('a page serves what is published, never its working copy, and a publish shows at once', function () {
    $page = pagesApiPage([pagesApiText('intro', 'Live')], 'Start');
    $revisions = app(EntryRevisions::class);

    getJson(pagesApiUrl($page))->assertJsonPath('data.title', 'Start');

    $saved = $revisions->save($page, ['title' => 'Entwurf', 'blocks' => [pagesApiText('intro', 'Noch nicht')]], $page->version);

    getJson(pagesApiUrl($page))
        ->assertJsonPath('data.title', 'Start')
        ->assertJsonPath('data.blocks.0.text.content.0.content.0.text', 'Live');

    $revisions->publish($saved, $saved->version);

    getJson(pagesApiUrl($page))
        ->assertJsonPath('data.title', 'Entwurf')
        ->assertJsonPath('data.blocks.0.text.content.0.content.0.text', 'Noch nicht');
});

test('pages that are not published, deleted, unknown or of another organisation are not found', function () {
    $draft = pagesApiPage([], 'Entwurf', published: false);
    $unpublished = pagesApiUnpublish(pagesApiPage([], 'Zurückgezogen'), 'de', 'en');
    $deleted = pagesApiPage([], 'Gelöscht');
    app(EntryRepository::class)->delete($deleted, $deleted->version);
    $foreign = pagesApiPage([], 'Fremd', organisation: Organisation::factory()->create());
    $english = app(EntryRepository::class)->localization(pagesApiPage([], 'Start'), 'en');

    foreach ([$draft, $unpublished, $deleted, $foreign, $english] as $page) {
        getJson(pagesApiUrl($page))->assertNotFound()->assertExactJson(['message' => 'Not Found']);
    }

    getJson('https://moers.app/api/v2/festival/pages/'.Str::uuid())->assertNotFound();
    getJson('https://moers.app/api/v2/festival/pages/news')->assertNotFound();
});

test('a page is cached by HTTP with an ETag per language and version', function () {
    $page = pagesApiPage([pagesApiText('intro')]);

    $response = getJson(pagesApiUrl($page), ['Accept-Language' => 'de'])
        ->assertOk()
        ->assertHeader('ETag')
        ->assertHeader('ETag');

    expect($response->baseResponse->getVary())->toContain('Moers-Version', 'Accept-Language');

    getJson(pagesApiUrl($page), ['Accept-Language' => 'de', 'If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
});

/**
 * Feed sections are left out: each takes its posts with a query of its own, as on the news feed,
 * because a section leaves out the posts the sections above it show.
 */
test('a page costs the same number of queries with 3 or 10 text, banner and picked post blocks', function () {
    $feed = festivalFeed(FestivalFeed::News->value);
    $posts = collect(range(1, 10))->map(fn (int $hours): Post => festivalPost($feed, ['published_at' => now()->subHours($hours)]))->all();
    $programme = pagesApiPage([], 'Programm');
    $images = collect(range(1, 4))->map(fn (int $number): Asset => pagesApiImage("banner-{$number}.jpg"))->all();
    $blocks = fn (int $count): array => array_slice([
        pagesApiText('text-1'),
        pagesApiBanner('banner-1', $images[0], "entry::{$programme->id}"),
        pagesApiPosts('picked-1', [$posts[1], $posts[2]]),
        pagesApiBanner('banner-2', $images[1], "post::{$posts[0]->id}"),
        pagesApiText('text-2'),
        pagesApiPosts('picked-2', [$posts[3]]),
        pagesApiBanner('banner-3', $images[2], 'https://moers-festival.de'),
        pagesApiBanner('banner-4', $images[3], "post::{$posts[4]->id}"),
        pagesApiText('text-3'),
        pagesApiPosts('picked-3', [$posts[5], $posts[6]]),
    ], 0, $count);
    $small = pagesApiPage($blocks(3), 'Klein');
    $large = pagesApiPage($blocks(10), 'Groß');

    $queries = function (Entry $page): int {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        getJson(pagesApiUrl($page))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect(count(getJson(pagesApiUrl($large))->json('data.blocks')))->toBe(10)
        ->and($queries($large))->toBe($queries($small));
});
