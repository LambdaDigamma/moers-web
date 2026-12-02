<?php

use App\Festival\FestivalFeed;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

function rssFeedWith(string $guid, string $title): string
{
    return <<<XML
        <rss version="2.0">
            <channel>
                <item>
                    <title>{$title}</title>
                    <link>https://example.test/{$guid}</link>
                    <guid>{$guid}</guid>
                    <pubDate>Mon, 10 Mar 2025 08:00:00 +0100</pubDate>
                </item>
            </channel>
        </rss>
        XML;
}

it('gives a feed created in the admin to the festival only when it is a festival feed', function (string $identifier, string $owner) {
    actingAs(User::factory()->admin()->create());

    post(route('feeds.store'), ['name' => 'Feed', 'identifier' => $identifier])->assertRedirect();

    expect(Feed::query()->byIdentifier($identifier)->sole()->organisation->slug)->toBe($owner);
})->with([
    'festival feed' => [FestivalFeed::News->value, 'moers-festival'],
    'other feed' => ['stadtmeldungen', 'mein-moers'],
]);

it('gives a post created in the admin to the owner of its feeds, with its page and author', function () {
    $admin = User::factory()->admin()->create();
    $festivalFeed = Feed::factory()->create(['organisation_id' => Organisation::festival()->id]);
    $cityFeed = Feed::factory()->create(['organisation_id' => Organisation::city()->id]);
    actingAs($admin);

    post(route('posts.store'), [
        'title' => 'Festival und Stadt',
        'feed_ids' => [$cityFeed->id, $festivalFeed->id],
        'content' => ['type' => 'doc', 'content' => []],
    ])->assertRedirect();

    $post = Post::query()->withNotPublished()->sole();
    $page = Page::query()->withNotPublished()->findOrFail($post->page_id);

    expect($post->organisation->is(Organisation::festival()))->toBeTrue()
        ->and($post->created_by)->toBe($admin->id)
        ->and($page->organisation_id)->toBe($post->organisation_id)
        ->and($page->created_by)->toBe($admin->id);
});

it('gives a post created in the admin without festival feeds to the city', function () {
    actingAs(User::factory()->admin()->create());
    $cityFeed = Feed::factory()->create(['organisation_id' => Organisation::city()->id]);

    post(route('posts.store'), [
        'title' => 'Nur Stadt',
        'feed_ids' => [$cityFeed->id],
        'content' => ['type' => 'doc', 'content' => []],
    ])->assertRedirect();

    expect(Post::query()->withNotPublished()->sole()->organisation->is(Organisation::city()))->toBeTrue();
});

it('gives a post created through the json admin route to the city', function () {
    $admin = User::factory()->admin()->create();
    actingAs($admin);

    postJson(route('admin.posts.store'), ['title' => 'Kurzmeldung', 'summary' => 'Eine Meldung'])
        ->assertStatus(302)
        ->assertJsonMissingPath('organisation_id')
        ->assertJsonMissingPath('created_by');

    $post = Post::query()->withNotPublished()->sole();

    expect($post->organisation->is(Organisation::city()))->toBeTrue()
        ->and($post->created_by)->toBe($admin->id);
});

it('gives imported press posts and new press feeds to the city, also in a festival feed', function () {
    config()->set('news.rss_sources', [
        ['key' => 'rheinische-post', 'name' => 'Rheinische Post', 'url' => 'https://example.test/rp.rss'],
        ['key' => 'nrz', 'name' => 'NRZ', 'url' => 'https://example.test/nrz.rss'],
    ]);
    $festivalNewsFeed = Feed::factory()->create([
        'identifier' => FestivalFeed::News->value,
        'name' => ['de' => 'NRZ', 'en' => 'NRZ'],
        'organisation_id' => Organisation::festival()->id,
    ]);
    Http::fake([
        'https://example.test/rp.rss' => Http::response(rssFeedWith('rp-1', 'Neue Fahrradstation')),
        'https://example.test/nrz.rss' => Http::response(rssFeedWith('nrz-1', 'Neues aus Moers')),
    ]);

    artisan('posts:import-external')->assertSuccessful();

    $pressFeed = Feed::query()->byIdentifier('rheinische-post')->sole();
    $nrzPost = $festivalNewsFeed->posts()->withNotPublished()->sole();

    expect($pressFeed->organisation->is(Organisation::city()))->toBeTrue()
        ->and($pressFeed->posts()->withNotPublished()->sole()->organisation->is(Organisation::city()))->toBeTrue()
        ->and($nrzPost->organisation->is(Organisation::city()))->toBeTrue()
        ->and($festivalNewsFeed->fresh()->organisation->is(Organisation::festival()))->toBeTrue();
});

it('keeps the owner of a press post that is imported again', function () {
    config()->set('news.rss_sources', [
        ['key' => 'rheinische-post', 'name' => 'Rheinische Post', 'url' => 'https://example.test/rp.rss'],
    ]);
    Http::fake(['https://example.test/rp.rss' => Http::response(rssFeedWith('rp-1', 'Neue Fahrradstation'))]);
    artisan('posts:import-external')->assertSuccessful();
    $other = Organisation::factory()->create();
    Post::query()->withNotPublished()->sole()->forceFill(['organisation_id' => $other->id])->save();

    artisan('posts:import-external')->assertSuccessful();

    expect(Post::query()->withNotPublished()->sole()->organisation_id)->toBe($other->id);
});

it('gives imported instagram posts and the instagram feed to the festival', function () {
    Http::fake([
        'rss.app/*' => Http::response(<<<'XML'
            <rss version="2.0">
                <channel>
                    <item>
                        <title>Festival-Rückblick</title>
                        <link>https://www.instagram.com/p/abc/</link>
                        <guid>instagram-1</guid>
                        <description>Ein Rückblick</description>
                        <pubDate>Mon, 10 Mar 2025 08:00:00 +0100</pubDate>
                    </item>
                </channel>
            </rss>
            XML),
    ]);

    artisan('moers-festival:load-instagram-posts')->assertSuccessful();

    $feed = Feed::query()->byIdentifier(FestivalFeed::Instagram->value)->sole();

    expect($feed->organisation->is(Organisation::festival()))->toBeTrue()
        ->and($feed->posts()->withNotPublished()->sole()->organisation->is(Organisation::festival()))->toBeTrue();
});
