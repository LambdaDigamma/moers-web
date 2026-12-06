<?php

use App\Festival\FestivalFeed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Content\Assets\AssetRepository;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Models\Entry;
use Modules\Content\Models\Revision;
use Modules\Content\Revisions\EntryRevisions;
use Modules\Content\Screens\FixedScreens;
use Modules\Content\Sites\Sites;
use Modules\Festival\Http\Resources\NewsFeedResource;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;
use Modules\News\NewsTab\NewsTab;
use Modules\News\NewsTab\NewsTabSection;
use Modules\News\Pages\Blocks\BannerBlock;
use Modules\News\Pages\Blocks\SectionBlock;
use Modules\News\Pages\Blocks\TextBlock;
use Modules\News\Pages\PageResolver;

beforeEach(function () {
    config(['media-library.disk_name' => 'media', 'app.url' => 'https://moers.app']);
    Storage::fake('media');
});

/**
 * The page the conversion migration assigned to the festival's News screen, in the site.
 */
function newsScreenPage(string $site = 'de'): Entry
{
    return app(FixedScreens::class)->page(Organisation::festival(), 'news', $site);
}

/**
 * @param  list<array<string, mixed>>  $blocks
 */
function newsPage(Organisation $organisation, array $blocks, string $title = 'Startseite'): Entry
{
    return app(EntryRepository::class)->create($organisation, 'pages', ['title' => $title, 'blocks' => $blocks], published: true);
}

/**
 * @param  list<Feed>  $feeds
 * @return array<string, mixed>
 */
function newsFeedRow(string $id, array $feeds, array $values = []): array
{
    return ['id' => $id, 'type' => 'feed_section', 'enabled' => true, 'layout' => 'list', 'limit' => 10, 'feeds' => array_map(fn (Feed $feed): string => (string) $feed->id, $feeds), ...$values];
}

/**
 * @param  list<Post>  $posts
 * @return array<string, mixed>
 */
function newsPostsRow(string $id, array $posts, array $values = []): array
{
    return ['id' => $id, 'type' => 'posts', 'enabled' => true, 'layout' => 'list', 'posts' => array_map(fn (Post $post): string => (string) $post->id, $posts), ...$values];
}

/**
 * @return list<int>
 */
function newsItemIds(SectionBlock $block): array
{
    return $block->items->pluck('id')->all();
}

/**
 * The feed JSON for sections, as the apps receive it.
 *
 * @param  iterable<NewsTabSection|SectionBlock>  $sections
 * @return array<string, mixed>
 */
function newsFeedJson(iterable $sections): array
{
    $blocks = collect($sections)->map(fn (NewsTabSection|SectionBlock $section): SectionBlock => $section instanceof SectionBlock
        ? $section
        : new SectionBlock($section->id, $section->layout, $section->title, $section->posts, $section->link));

    return (new NewsFeedResource($blocks))->response()->getData(true);
}

/**
 * @return array<string, list<string>>
 */
function newsPageErrors(callable $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

function newsPicture(Post $post): Post
{
    $post->addMedia(UploadedFile::fake()->image('picture.jpg'))->toMediaCollection(Post::HEADER_COLLECTION);

    return $post;
}

it('delivers from the migrated page exactly what the news tab sections did', function (string $locale) {
    $featured = festivalFeed(FestivalFeed::Featured->value);
    $news = festivalFeed(FestivalFeed::News->value);

    newsPicture(festivalPost($featured, ['published_at' => now()->subHour()], 2));
    newsPicture(festivalPost($featured, ['published_at' => now()->subWeek()], 1));
    festivalPost($featured, ['published_at' => now()], 0);
    festivalPost(festivalFeed(FestivalFeed::Recaps->value), ['extras' => ['video' => ['url' => 'https://example.com/a.m3u8']]]);
    $inBoth = newsPicture(festivalPost($news, ['published_at' => now()->subMinutes(5)]));
    $featured->posts()->attach($inBoth->id, ['order' => 3]);
    collect(range(1, 22))->each(fn (int $hours): Post => festivalPost($news, ['published_at' => now()->subHours($hours)]));
    newsPicture(festivalPost(festivalFeed(FestivalFeed::Instagram->value), ['extras' => ['type' => 'instagram']]));

    app()->setLocale($locale);
    $before = newsFeedJson(app(NewsTab::class)->sectionsOf(Organisation::festival()));
    $after = newsFeedJson(app(PageResolver::class)->sections(newsScreenPage($locale)));

    expect(json_encode($after))->toBe(json_encode($before))
        ->and(array_column($after['data']['sections'], 'id'))->toBe(['featured', 'recaps', 'latest', 'instagram']);
})->with(['de', 'en']);

it('converts the sections into one published page with an English localization for differing titles', function () {
    $page = newsScreenPage();
    $english = app(EntryRepository::class)->localization($page, 'en');

    expect($page)
        ->published->toBeTrue()
        ->slug->toBe('news')
        ->isLocalization()->toBeFalse()
        ->and($page->data['title'])->toBe('News')
        ->and(array_column($page->data['blocks'], 'id'))->toBe(['featured', 'recaps', 'latest', 'instagram'])
        ->and(array_column($page->data['blocks'], 'title'))->toBe(['Neuigkeiten'])
        ->and($page->data['blocks'][0])->toEqual([
            'id' => 'featured',
            'type' => 'feed_section',
            'enabled' => true,
            'show_title' => false,
            'layout' => 'hero',
            'feeds' => [(string) festivalFeed(FestivalFeed::Featured->value)->id],
            'limit' => 6,
            'manual_order' => true,
        ])
        ->and($page->data['blocks'][3])->toMatchArray(['link_title' => '@moersfestival', 'link_url' => 'https://www.instagram.com/moersfestival/'])
        ->and($english->published)->toBeTrue()
        ->and(array_keys($english->data))->toBe(['blocks'])
        ->and(array_column($english->data['blocks'], 'title'))->toBe(['News'])
        ->and(Revision::query()->where('key', "collections/pages/de/{$page->id}")->sole()->action->value)->toBe('publish');
});

it('stores the converted page as the editor would, so it saves and publishes unchanged', function () {
    $page = newsScreenPage();
    $english = app(EntryRepository::class)->localization($page, 'en');
    $repository = app(EntryRepository::class);

    expect($repository->validated($page, $repository->values($page))['data'])->toEqual($page->data)
        ->and($repository->validated($english, ['blocks' => $english->data['blocks']])['data'])->toEqual($english->data);

    $published = app(EntryRevisions::class)->publish($page, $page->version);

    expect($published->data)->toEqual($page->data);
});

it('converts the sections only once', function () {
    $migration = require database_path('migrations/2026_12_06_140001_convert_news_sections_to_pages.php');
    $entries = Entry::query()->count();
    $revisions = Revision::query()->count();
    $assigned = newsScreenPage()->id;

    $migration->up();
    $migration->up();

    expect(Entry::query()->count())->toBe($entries)
        ->and(Revision::query()->count())->toBe($revisions)
        ->and(newsScreenPage()->id)->toBe($assigned);
});

it('falls back to the German page while the English one is unpublished', function () {
    $page = newsScreenPage();
    $english = app(EntryRepository::class)->localization($page, 'en');
    app(EntryRevisions::class)->unpublish($english, $english->version);

    expect(newsScreenPage('en')->is($page))->toBeTrue()
        ->and(newsScreenPage('de')->is($page))->toBeTrue();

    app(EntryRevisions::class)->unpublish($page, $page->version);

    expect(app(FixedScreens::class)->page(Organisation::festival(), 'news', 'en'))->toBeNull();
});

it('lets the English page inherit the German blocks until it overrides them', function () {
    $organisation = Organisation::factory()->create();
    $feed = Feed::factory()->for($organisation)->create(['name' => ['de' => 'Aktuelles', 'en' => 'Latest']]);
    $post = festivalPost($feed);
    $page = newsPage($organisation, [newsFeedRow('aktuell', [$feed], ['title' => 'Aktuelles'])]);
    $english = app(EntryRepository::class)->localization($page, 'en');

    $sections = app(PageResolver::class)->sections($english);

    expect($sections->sole()->title)->toBe('Aktuelles')
        ->and(newsItemIds($sections->sole()))->toBe([$post->id]);

    $english = app(EntryRepository::class)->save($english, ['blocks' => [newsFeedRow('aktuell', [$feed], ['title' => 'Latest'])]], $english->version);

    expect(app(PageResolver::class)->sections($english)->sole()->title)->toBe('Latest')
        ->and(app(PageResolver::class)->sections($page->refresh())->sole()->title)->toBe('Aktuelles');
});

it('shows picked posts where they are placed and leaves them out of every feed section', function () {
    $organisation = Organisation::factory()->create();
    $feed = Feed::factory()->for($organisation)->create();
    $other = Feed::factory()->for($organisation)->create();
    $newest = festivalPost($feed, ['published_at' => now()->subHour()]);
    $picked = festivalPost($feed, ['published_at' => now()->subHours(2)]);
    $older = festivalPost($feed, ['published_at' => now()->subHours(3)]);
    $oldest = festivalPost($feed, ['published_at' => now()->subHours(4)]);
    $other->posts()->attach($older->id);

    $blocks = app(PageResolver::class)->blocks(newsPage($organisation, [
        newsFeedRow('first', [$feed], ['limit' => 2]),
        newsFeedRow('second', [$other, $feed]),
        newsPostsRow('picked', [$picked]),
    ]));

    expect(array_map(fn (SectionBlock $block): string => $block->id, $blocks))->toBe(['first', 'second', 'picked'])
        ->and(newsItemIds($blocks[0]))->toBe([$newest->id, $older->id])
        ->and(newsItemIds($blocks[1]))->toBe([$oldest->id])
        ->and(newsItemIds($blocks[2]))->toBe([$picked->id]);
});

it('lets a feed section show a picked post that its own row cannot draw', function () {
    $organisation = Organisation::factory()->create();
    $feed = Feed::factory()->for($organisation)->create();
    $withoutPicture = festivalPost($feed, ['published_at' => now()->subHour()]);
    $withPicture = newsPicture(festivalPost($feed, ['published_at' => now()->subHours(2)]));

    $blocks = app(PageResolver::class)->blocks(newsPage($organisation, [
        newsPostsRow('pictures', [$withoutPicture, $withPicture], ['layout' => 'grid']),
        newsFeedRow('latest', [$feed]),
    ]));

    expect(array_map(fn (SectionBlock $block): string => $block->id, $blocks))->toBe(['pictures', 'latest'])
        ->and(newsItemIds($blocks[0]))->toBe([$withPicture->id])
        ->and(newsItemIds($blocks[1]))->toBe([$withoutPicture->id]);
});

it('leaves out picked posts that are unpublished, of another organisation or not drawable, and rows left empty', function () {
    $organisation = Organisation::factory()->create();
    $feed = Feed::factory()->for($organisation)->create();
    $withPicture = newsPicture(festivalPost($feed));
    $withoutPicture = festivalPost($feed);
    $draft = festivalPost($feed);
    $foreign = festivalPost(Feed::factory()->for(Organisation::factory())->create());
    $page = newsPage($organisation, [
        newsPostsRow('cards', [$draft, $withoutPicture, $withPicture], ['layout' => 'hero', 'title' => 'Tipps']),
        newsPostsRow('drafts', [$draft]),
        newsPostsRow('hidden', [$withPicture], ['enabled' => false]),
        ['id' => 'empty', 'type' => 'feed_section', 'enabled' => true, 'layout' => 'list', 'limit' => 5, 'feeds' => [(string) Feed::factory()->for($organisation)->create()->id]],
    ]);
    $draft->update(['published_at' => null]);
    $page->data = [...$page->data, 'blocks' => [...$page->data['blocks'], newsPostsRow('foreign', [$foreign])]];

    $blocks = app(PageResolver::class)->blocks($page);

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0]->id)->toBe('cards')
        ->and($blocks[0]->title)->toBe('Tipps')
        ->and($blocks[0]->layout->value)->toBe('hero')
        ->and(newsItemIds($blocks[0]))->toBe([$withPicture->id]);
});

it('resolves text and banner rows with their links', function () {
    $organisation = Organisation::factory()->create();
    $feed = Feed::factory()->for($organisation)->create();
    $post = festivalPost($feed, ['published_at' => now()->subDay()]);
    $newer = festivalPost($feed);
    $image = app(AssetRepository::class)->upload($organisation, 'pages', UploadedFile::fake()->image('banner.jpg', 1600, 900), ['alt' => 'Bühne']);
    $programme = newsPage($organisation, [], 'Programm');
    $draftPage = app(EntryRepository::class)->create($organisation, 'pages', ['title' => 'Entwurf']);
    $banner = fn (string $id, ?string $link): array => array_filter(['id' => $id, 'type' => 'banner', 'enabled' => true, 'image' => $image->path, 'title' => 'Festival', 'link' => $link]);

    $blocks = app(PageResolver::class)->blocks(newsPage($organisation, [
        ['id' => 'intro', 'type' => 'text', 'enabled' => true, 'heading' => 'Willkommen', 'body' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hallo']]]]],
        $banner('to-post', "post::{$post->id}"),
        $banner('to-page', "entry::{$programme->id}"),
        $banner('to-draft', "entry::{$draftPage->id}"),
        $banner('to-url', 'https://moers-festival.de'),
        newsFeedRow('latest', [$feed]),
    ]));

    expect($blocks[0])->toBeInstanceOf(TextBlock::class)
        ->and($blocks[0]->heading)->toBe('Willkommen')
        ->and($blocks[0]->text[0]['content'][0]['text'])->toBe('Hallo')
        ->and($blocks[1])->toBeInstanceOf(BannerBlock::class)
        ->and($blocks[1]->post?->id)->toBe($post->id)
        ->and($blocks[1]->image['alt'])->toBe('Bühne')
        ->and($blocks[2]->page)->toBe(['id' => $programme->id, 'title' => 'Programm'])
        ->and($blocks[3]->page)->toBeNull()
        ->and($blocks[3]->url)->toBeNull()
        ->and($blocks[4]->url)->toBe('https://moers-festival.de')
        ->and(newsItemIds($blocks[5]))->toBe([$newer->id]);
});

it('checks feed sections across their fields', function () {
    $organisation = Organisation::factory()->create();
    [$first, $second] = Feed::factory()->for($organisation)->count(2)->create()->all();

    $errors = newsPageErrors(fn () => newsPage($organisation, [
        newsFeedRow('both', [$first, $second], ['manual_order' => true]),
        newsFeedRow('link', [$first], ['link_title' => 'Instagram']),
        newsFeedRow('address', [$first], ['link_url' => 'https://instagram.com']),
        newsFeedRow('many', [$first], ['limit' => 51]),
        newsFeedRow('foreign', [Feed::factory()->create()]),
    ]));

    expect($errors)->toMatchArray([
        'blocks.0.manual_order' => ['Die eigene Reihenfolge gibt es nur für Bereiche mit einem Feed.'],
        'blocks.1.link_url' => ['Ein Link braucht eine Adresse.'],
        'blocks.2.link_title' => ['Ein Link braucht einen Text.'],
        'blocks.3.limit' => ['Gib eine Zahl von 1 bis 50 ein.'],
        'blocks.4.feeds' => ['Wähle Einträge dieser Organisation.'],
    ]);
});

it('offers exactly the posts the apps open as articles of the organisation', function () {
    $festival = Organisation::festival();
    $inFeed = festivalPost(festivalFeed(FestivalFeed::News->value), ['title' => ['de' => 'Konzertbericht']]);
    $draft = festivalPost(festivalFeed(FestivalFeed::News->value), ['title' => ['de' => 'Konzertvorschau']]);
    $draft->update(['published_at' => null]);
    $withoutFeed = Post::factory()->published()->for($festival)->create(['title' => ['de' => 'Konzertarchiv']]);
    $catalog = app(EntryRepository::class)->context($festival, 'de')->catalog('posts');
    $ids = array_map('strval', [$inFeed->id, $draft->id, $withoutFeed->id]);

    expect($catalog->owned($festival, [...$ids, 'abc', '0', '99999999999999999999']))->toBe([(string) $inFeed->id, (string) $draft->id])
        ->and(array_column($catalog->search($festival, 'konzert', app(Sites::class)->get('de')), 'published', 'title'))->toBe(['Konzertvorschau' => false, 'Konzertbericht' => true]);

    $this->getJson("/api/v2/festival/news/{$inFeed->id}")->assertSuccessful();
    $this->getJson("/api/v2/festival/news/{$withoutFeed->id}")->assertNotFound();
});
