<?php

use App\Festival\FestivalFeed;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\post;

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

it('gives a feed created in the CMS to the organisation in the URL', function () {
    $editor = User::factory()->create();
    $organisation = Organisation::factory()->withMember($editor, OrganisationRole::Editor)->create();
    actingAs($editor);

    post(route('organisations.feeds.store', $organisation), ['name' => 'Feed', 'identifier' => 'stadtteil-news'])->assertRedirect();

    expect(Feed::query()->byIdentifier('stadtteil-news')->sole()->organisation->is($organisation))->toBeTrue();
});

it('gives a post created in the CMS to the organisation in the URL, with its page and author', function () {
    $editor = User::factory()->create();
    $festival = Organisation::festival();
    $festival->users()->attach($editor, ['role' => OrganisationRole::Editor->value]);
    actingAs($editor);

    post(route('organisations.posts.store', $festival), [
        'title' => 'Festival',
        'feed_ids' => [Feed::query()->byIdentifier(FestivalFeed::News->value)->sole()->id],
        'content' => ['type' => 'doc', 'content' => []],
    ])->assertRedirect();

    $post = Post::query()->withNotPublished()->sole();
    $page = Page::query()->withNotPublished()->findOrFail($post->page_id);

    expect($post->organisation->is($festival))->toBeTrue()
        ->and($post->created_by)->toBe($editor->id)
        ->and($page->organisation_id)->toBe($festival->id)
        ->and($page->created_by)->toBe($editor->id);
});

it('gives imported press posts and new press feeds to the city, also in a festival feed', function () {
    config()->set('news.rss_sources', [
        ['key' => 'rheinische-post', 'name' => 'Rheinische Post', 'url' => 'https://example.test/rp.rss'],
        ['key' => 'nrz', 'name' => 'NRZ', 'url' => 'https://example.test/nrz.rss'],
    ]);
    $festivalNewsFeed = Feed::query()->byIdentifier(FestivalFeed::News->value)->sole();
    $festivalNewsFeed->setTranslations('name', ['de' => 'NRZ', 'en' => 'NRZ'])->save();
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
