<?php

use App\Festival\FestivalFeed;
use Illuminate\Support\Facades\Storage;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Models\Entry;
use Modules\Content\Revisions\EntryRevisions;
use Modules\Content\Screens\FixedScreens;
use Modules\Management\Models\Organisation;

use function Pest\Laravel\getJson;

beforeEach(function () {
    config(['media-library.disk_name' => 'media', 'app.url' => 'https://moers.app']);
    Storage::fake('media');
});

function screensApiNewsUrl(): string
{
    return 'https://moers.app/api/v2/festival/screens/news';
}

/**
 * @param  list<array<string, mixed>>  $blocks
 */
function screensApiPage(string $title, array $blocks = [], ?Organisation $organisation = null): Entry
{
    return app(EntryRepository::class)->create($organisation ?? Organisation::festival(), 'pages', ['title' => $title, 'blocks' => $blocks], published: true);
}

test('the news screen serves the page assigned to it, with the blocks of the news tab', function () {
    $page = app(FixedScreens::class)->page(Organisation::festival(), 'news', 'de');
    $post = festivalPost(festivalFeed(FestivalFeed::News->value), ['title' => ['de' => 'Neu', 'en' => 'New']]);

    getJson(screensApiNewsUrl(), ['Accept-Language' => 'de'])
        ->assertOk()
        ->assertHeader('ETag')
        ->assertJsonPath('data.id', $page->id)
        ->assertJsonPath('data.title', 'News')
        ->assertJsonPath('data.blocks.0.type', 'section')
        ->assertJsonPath('data.blocks.0.id', 'latest')
        ->assertJsonPath('data.blocks.0.items.0.id', $post->id)
        ->assertJsonPath('data.blocks.0.items.0.title', 'Neu');
});

test('the news screen shows another page as soon as it is assigned', function () {
    $page = screensApiPage('Festivalstart', [['id' => 'intro', 'type' => 'text', 'enabled' => true, 'body' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Willkommen']]]]]]);

    getJson(screensApiNewsUrl())->assertJsonPath('data.title', 'News');

    app(FixedScreens::class)->assign(Organisation::festival(), 'news', $page->id);

    getJson(screensApiNewsUrl())
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $page->id,
            'title' => 'Festivalstart',
            'blocks' => [['type' => 'text', 'id' => 'intro', 'text' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Willkommen']]]]]]],
        ]]);
});

test('the news screen is not found while nothing published is assigned to it', function () {
    $screens = app(FixedScreens::class);
    $page = $screens->page(Organisation::festival(), 'news', 'de');

    foreach (['de', 'en'] as $site) {
        $entry = app(EntryRepository::class)->forSite($page, $site);
        app(EntryRevisions::class)->unpublish($entry, $entry->version);
    }

    getJson(screensApiNewsUrl())->assertNotFound()->assertExactJson(['message' => 'Not Found']);

    $screens->assign(Organisation::festival(), 'news', null);

    getJson(screensApiNewsUrl())->assertNotFound();
});

test('the news screen shows only the festival organisation\'s own assignment', function () {
    $city = Organisation::query()->where('slug', config('cms.city_organisation'))->sole();
    app(FixedScreens::class)->assign($city, 'news', screensApiPage('Stadt', organisation: $city)->id);
    app(FixedScreens::class)->assign(Organisation::festival(), 'news', null);

    getJson(screensApiNewsUrl())->assertNotFound();
});
