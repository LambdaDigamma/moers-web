<?php

use App\Festival\FestivalFeed;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Screens\FixedScreens;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;
use Modules\News\Models\NewsSection;
use Modules\News\Models\Post;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Storage::fake('media');

    config(['app.url' => 'https://moers.app']);
});

/**
 * A section of the festival news tab, as the migrations seed it.
 */
function festivalNewsSection(string $key): NewsSection
{
    return NewsSection::query()->ownedBy(Organisation::festival())->where('key', $key)->sole();
}

/**
 * Changes the rows of the festival News page, which the migrations converted from the seeded
 * sections, in German and, where it overrides them, in English.
 *
 * @param  callable(list<array<string, mixed>>): list<array<string, mixed>>  $change
 */
function festivalNewsRows(callable $change): void
{
    $page = app(FixedScreens::class)->page(Organisation::festival(), 'news', 'de');

    foreach ([$page, app(EntryRepository::class)->localization($page, 'en')] as $entry) {
        if (isset($entry->data['blocks'])) {
            $entry->update(['data' => [...$entry->data, 'blocks' => $change($entry->data['blocks'])]]);
        }
    }
}

/**
 * Changes one row of the festival News page; a null value removes the field.
 *
 * @param  array<string, mixed>  $changes
 */
function festivalNewsRow(string $id, array $changes): void
{
    festivalNewsRows(fn (array $rows): array => array_map(
        fn (array $row): array => $row['id'] === $id ? array_filter([...$row, ...$changes], fn (mixed $value): bool => $value !== null) : $row,
        $rows,
    ));
}

function festivalNewsDocument(array $content): array
{
    return ['type' => 'doc', 'content' => $content];
}

function festivalNewsParagraph(string $text): array
{
    return ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]];
}

test('the news feed matches the contract the ios app decodes', function () {
    $post = festivalPost(festivalFeed('moers-festival-recaps', 'Daily recaps'), [
        'title' => ['en' => 'Day 1'],
        'summary' => ['en' => 'The first day in 30 seconds.'],
        'external_href' => ['en' => 'https://www.instagram.com/reel/abc/'],
        'published_at' => Carbon::parse('2026-11-29T09:00:13Z'),
        'extras' => [
            'video' => [
                'url' => 'https://example.com/a.m3u8',
                'poster_url' => 'https://example.com/p.jpg',
                'width' => 1080,
                'height' => 1920,
                'duration' => 34.5,
            ],
        ],
    ]);

    $post->addMedia(UploadedFile::fake()->image('a.jpg', 1080, 1350))->toMediaCollection('header');
    $header = $post->refresh()->getFirstMedia('header');

    getJson('https://moers.app/api/v2/festival/news/feed')
        ->assertSuccessful()
        ->assertHeader('ETag')
        ->assertExactJson([
            'data' => [
                'sections' => [[
                    'id' => 'recaps',
                    'layout' => 'videos',
                    'title' => 'Daily recaps',
                    'items' => [[
                        'id' => $post->id,
                        'kind' => 'video',
                        'title' => 'Day 1',
                        'summary' => 'The first day in 30 seconds.',
                        'published_at' => '2026-11-29T09:00:13Z',
                        'image' => [
                            'url' => $header->getFullUrl('phone'),
                            'width' => 1080,
                            'height' => 1350,
                            'alt' => null,
                            'credits' => null,
                        ],
                        'video' => [
                            'url' => 'https://example.com/a.m3u8',
                            'poster_url' => 'https://example.com/p.jpg',
                            'width' => 1080,
                            'height' => 1920,
                            'duration' => 34.5,
                        ],
                        'url' => 'https://www.instagram.com/reel/abc/',
                    ]],
                ]],
            ],
        ]);

    expect($header->getFullUrl('phone'))->not->toBe('')->not->toBe($header->getFullUrl());
});

test('the news feed builds its sections from feeds in the configured order', function () {
    festivalNewsRow('latest', ['limit' => 2]);
    $featured = festivalFeed('moers-festival-featured', 'Featured');
    $news = festivalFeed('moers-festival-news', 'Neuigkeiten');
    $instagram = festivalFeed('moers-festival-instagram', 'Instagram');
    festivalFeed('moers-festival-recaps', 'Recaps');

    $old = festivalPost($news, ['title' => ['en' => 'Old'], 'published_at' => now()->subDays(3)]);
    $newest = festivalPost($news, ['title' => ['en' => 'Newest'], 'published_at' => now()->subHour()]);
    $middle = festivalPost($news, ['title' => ['en' => 'Middle'], 'published_at' => now()->subDay()]);
    festivalPost($news, ['title' => ['en' => 'Draft'], 'published_at' => null]);

    $pinnedSecond = festivalPost($featured, ['published_at' => now()], 2);
    $pinnedFirst = festivalPost($featured, ['published_at' => now()->subWeek()], 1);
    $withoutPicture = festivalPost($featured, ['published_at' => now()], 0);

    $picture = festivalPost($instagram, [
        'title' => ['en' => 'A caption that was cut...'],
        'external_href' => ['en' => 'https://www.instagram.com/p/abc'],
        'extras' => ['guid' => 'x', 'type' => 'instagram'],
    ]);

    foreach ([$pinnedFirst, $pinnedSecond, $picture] as $post) {
        $post->addMedia(UploadedFile::fake()->image('picture.jpg', 2000, 1500))->toMediaCollection('header');
    }

    $response = getJson('https://moers.app/api/v2/festival/news/feed')->assertSuccessful();

    expect($response->json('data.sections.*.id'))->toBe(['featured', 'latest', 'instagram'])
        ->and($response->json('data.sections.*.layout'))->toBe(['hero', 'list', 'grid'])
        ->and($response->json('data.sections.*.title'))->toBe([null, 'News', 'Instagram'])
        ->and($response->json('data.sections.0.items.*.id'))->toBe([$pinnedFirst->id, $pinnedSecond->id])
        ->and($response->json('data.sections.1.items.*.id'))->toBe([$newest->id, $middle->id])
        ->and($response->json('data.sections.1.items.0.kind'))->toBe('article')
        ->and($response->json('data.sections.1.items.0'))->not->toHaveKeys(['image', 'video'])
        ->and($response->json('data.sections.1.items.0.url'))->toBe("https://moers.app/news/{$newest->id}")
        ->and($response->json('data.sections.2.link'))->toBe(['title' => '@moersfestival', 'url' => 'https://www.instagram.com/moersfestival/'])
        ->and($response->json('data.sections.2.items.0'))->toMatchArray([
            'id' => $picture->id,
            'kind' => 'instagram',
            'title' => 'A caption that was cut…',
            'url' => 'https://www.instagram.com/p/abc',
        ])
        ->and($response->json('data.sections.2.items.0.image.width'))->toBe(1200)
        ->and($response->json('data.sections.2.items.0.image.height'))->toBe(900);
});

test('a post is shown once, in the first section that has it', function () {
    $featured = festivalFeed('moers-festival-featured');
    $news = festivalFeed('moers-festival-news');

    $both = festivalPost($news, ['published_at' => now()]);
    $featured->posts()->attach($both->id, ['order' => 1]);
    $both->addMedia(UploadedFile::fake()->image('picture.jpg'))->toMediaCollection('header');

    $older = festivalPost($news, ['published_at' => now()->subDay()]);
    $oldest = festivalPost($news, ['published_at' => now()->subDays(2)]);

    $response = getJson('/api/v2/festival/news/feed')->assertSuccessful();

    expect($response->json('data.sections.0.items.*.id'))->toBe([$both->id])
        ->and($response->json('data.sections.1.items.*.id'))->toBe([$older->id, $oldest->id]);
});

test('a section is filled with posts it can show although newer posts cannot be shown', function () {
    festivalNewsRow('recaps', ['limit' => 2]);
    festivalNewsRow('featured', ['limit' => 2]);
    festivalNewsRows(fn (array $rows): array => [$rows[1], $rows[0], ...array_slice($rows, 2)]);
    $recaps = festivalFeed(FestivalFeed::Recaps->value);
    $featured = festivalFeed(FestivalFeed::Featured->value);

    $clip = fn (string $url, int $hoursAgo): Post => festivalPost($recaps, ['published_at' => now()->subHours($hoursAgo), 'extras' => ['video' => ['url' => $url]]]);
    $clip('', 1);
    $clip('', 2);
    $second = $clip('https://example.com/b.m3u8', 3);
    $clip('', 4);
    $first = $clip('https://example.com/a.m3u8', 5);
    $third = $clip('https://example.com/c.m3u8', 6);

    $pinned = festivalPost($featured, ['published_at' => now()->subWeek()], 1);
    $pinned->addMedia(UploadedFile::fake()->image('pinned.jpg'))->toMediaCollection('header');
    $document = festivalPost($featured, ['published_at' => now()], 2);
    $document->addMedia(UploadedFile::fake()->create('flyer.pdf', 10, 'application/pdf'))->toMediaCollection('header');
    $unpinned = festivalPost($featured, ['published_at' => now()->subDay()]);
    $unpinned->addMedia(UploadedFile::fake()->image('unpinned.jpg'))->toMediaCollection('header');

    $response = getJson('/api/v2/festival/news/feed')->assertSuccessful();

    expect($response->json('data.sections.0.items.*.id'))->toBe([$second->id, $first->id])
        ->and($response->json('data.sections.0.items.*.id'))->not->toContain($third->id)
        ->and($response->json('data.sections.1.items.*.id'))->toBe([$pinned->id, $unpinned->id]);
});

test('the seeded sections fill the news tab as the shipped configuration did', function () {
    $picture = function (Post $post): Post {
        $post->addMedia(UploadedFile::fake()->image('picture.jpg'))->toMediaCollection('header');

        return $post;
    };

    $highlight = $picture(festivalPost(festivalFeed(FestivalFeed::Featured->value), ['published_at' => now()], 1));
    $recap = festivalPost(festivalFeed(FestivalFeed::Recaps->value), ['extras' => ['video' => ['url' => 'https://example.com/a.m3u8']]]);
    $news = collect(range(1, 21))->map(fn (int $hours): Post => festivalPost(festivalFeed(FestivalFeed::News->value), ['published_at' => now()->subHours($hours)]));
    $instagram = $picture(festivalPost(festivalFeed(FestivalFeed::Instagram->value), ['extras' => ['type' => 'instagram']]));

    $response = getJson('/api/v2/festival/news/feed')->assertSuccessful();

    expect($response->json('data.sections.*.id'))->toBe(['featured', 'recaps', 'latest', 'instagram'])
        ->and($response->json('data.sections.*.layout'))->toBe(['hero', 'videos', 'list', 'grid'])
        ->and($response->json('data.sections.*.title'))->toBe([null, 'Daily recaps', 'News', 'Instagram'])
        ->and($response->json('data.sections.0.items.*.id'))->toBe([$highlight->id])
        ->and($response->json('data.sections.1.items.*.id'))->toBe([$recap->id])
        ->and($response->json('data.sections.2.items.*.id'))->toBe($news->take(20)->pluck('id')->all())
        ->and($response->json('data.sections.3.items.*.id'))->toBe([$instagram->id])
        ->and($response->json('data.sections.3.link.url'))->toBe('https://www.instagram.com/moersfestival/');
});

test('the news feed is cached per language', function () {
    collect(range(1, 2))->each(fn (int $hours): Post => festivalPost(festivalFeed(FestivalFeed::News->value), ['published_at' => now()->subHours($hours)]));

    $german = getJson('/api/v2/festival/news/feed', ['Accept-Language' => 'de'])->assertSuccessful();
    $english = getJson('/api/v2/festival/news/feed', ['Accept-Language' => 'en'])->assertSuccessful();

    expect($german->json('data.sections.*.title'))->toBe(['Neuigkeiten'])
        ->and($english->json('data.sections.*.title'))->toBe(['News']);
});

test('the section feeds exist after migrating', function () {
    expect(Feed::query()->byIdentifier('moers-festival-featured')->sole()->getTranslation('name', 'de'))->toBe('Highlights')
        ->and(Feed::query()->byIdentifier('moers-festival-recaps')->sole()->getTranslation('name', 'en'))->toBe('Daily recaps');
});

test('the news feed is empty without posts', function () {
    getJson('/api/v2/festival/news/feed')
        ->assertSuccessful()
        ->assertExactJson(['data' => ['sections' => []]]);
});

test('a video in the media collection of a post is served with its stored size and duration', function () {
    $post = festivalPost(festivalFeed('moers-festival-recaps'), ['title' => ['en' => 'Recap']]);

    $post->addMedia(UploadedFile::fake()->createWithContent('recap.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free"))
        ->withCustomProperties(['width' => 1080, 'height' => 1920, 'duration' => 34.5])
        ->toMediaCollection('video');
    $post->addMedia(UploadedFile::fake()->image('poster.jpg', 1080, 1920))->toMediaCollection('video_poster');
    $post->refresh();

    getJson('https://moers.app/api/v2/festival/news/feed')
        ->assertSuccessful()
        ->assertJsonPath('data.sections.0.items.0.kind', 'video')
        ->assertJsonPath('data.sections.0.items.0.video', [
            'url' => $post->getFirstMedia('video')->getFullUrl(),
            'poster_url' => $post->getFirstMedia('video_poster')->getFullUrl('phone'),
            'width' => 1080,
            'height' => 1920,
            'duration' => 34.5,
        ]);
});

test('the url of a video file comes from the database without asking the storage', function () {
    $post = festivalPost(festivalFeed('moers-festival-recaps'), ['title' => ['en' => 'Recap']]);

    $video = $post->addMedia(UploadedFile::fake()->createWithContent('recap.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free"))
        ->toMediaCollection('video');
    Storage::disk('media')->delete($video->getPathRelativeToRoot());

    getJson('https://moers.app/api/v2/festival/news/feed')
        ->assertSuccessful()
        ->assertJsonPath('data.sections.0.items.0.video.url', $video->storedFullUrl());
});

test('a post is served as typed blocks built from its page', function () {
    $page = Page::factory()->published()->create([
        'title' => ['en' => 'Festival News Page'],
        'slug' => ['en' => 'festival26/news/festival-update'],
    ]);

    PageBlock::factory()->published()->create([
        'page_id' => $page->id,
        'type' => 'tiptap-text',
        'order' => 1,
        'data' => ['en' => ['text' => festivalNewsDocument([
            festivalNewsParagraph('Before the quote.'),
            ['type' => 'blockquote', 'content' => [festivalNewsParagraph('Improvise!'), festivalNewsParagraph('— The festival')]],
            festivalNewsParagraph('After the quote.'),
            ['type' => 'paragraph'],
        ])]],
    ]);

    $gallery = PageBlock::factory()->published()->create(['page_id' => $page->id, 'type' => 'image-collection', 'order' => 2]);
    festivalNewsBlockImage($gallery, 'one.jpg', 1);
    festivalNewsBlockImage($gallery, 'two.jpg', 2);

    $image = PageBlock::factory()->published()->create(['page_id' => $page->id, 'type' => 'image-collection', 'order' => 3]);
    festivalNewsBlockImage($image, 'single.jpg', 1, ['en' => 'On stage']);

    PageBlock::factory()->published()->create([
        'page_id' => $page->id,
        'type' => 'youtube-video',
        'order' => 4,
        'data' => ['en' => ['video_id' => 'abc123']],
    ]);

    PageBlock::factory()->create(['page_id' => $page->id, 'type' => 'tiptap-text', 'order' => 5, 'published_at' => null, 'data' => [
        'en' => ['text' => festivalNewsDocument([festivalNewsParagraph('Draft block.')])],
    ]]);

    $post = festivalPost(festivalFeed(FestivalFeed::News->value), ['title' => ['en' => 'Festival Update'], 'page_id' => $page->id]);

    $response = getJson("https://moers.app/api/v2/festival/news/{$post->id}")
        ->assertSuccessful()
        ->assertHeader('ETag')
        ->assertJsonPath('data.item.id', $post->id)
        ->assertJsonPath('data.item.kind', 'article')
        ->assertJsonPath('data.item.title', 'Festival Update');

    expect($response->json('data.blocks.*.type'))->toBe(['text', 'quote', 'text', 'gallery', 'image', 'link'])
        ->and($response->json('data.blocks.0.text'))->toBe(festivalNewsDocument([festivalNewsParagraph('Before the quote.')]))
        ->and($response->json('data.blocks.1'))->toBe(['type' => 'quote', 'text' => 'Improvise!', 'source' => 'The festival'])
        ->and($response->json('data.blocks.2.text.content.0'))->toBe(festivalNewsParagraph('After the quote.'))
        ->and($response->json('data.blocks.3.images'))->toHaveCount(2)
        ->and($response->json('data.blocks.3.images.0'))->toHaveKeys(['url', 'width', 'height', 'alt'])
        ->and($response->json('data.blocks.4.image.url'))->toStartWith('https://moers.app/')
        ->and($response->json('data.blocks.4.caption'))->toBe('On stage')
        ->and($response->json('data.blocks.5'))->toBe(['type' => 'link', 'title' => 'YouTube', 'url' => 'https://www.youtube.com/watch?v=abc123']);
});

test('the typed blocks of the post editor are served as blocks of their own', function () {
    $page = Page::factory()->published()->create(['slug' => ['en' => 'festival26/news/typed']]);
    $post = festivalPost(festivalFeed(FestivalFeed::News->value), ['page_id' => $page->id]);
    $stage = $post->addMedia(UploadedFile::fake()->image('stage.jpg', 800, 600))->toMediaCollection(Post::CONTENT_IMAGES_COLLECTION);
    $crowd = $post->addMedia(UploadedFile::fake()->image('crowd.jpg', 800, 600))->toMediaCollection(Post::CONTENT_IMAGES_COLLECTION);
    $foreign = Post::factory()->create()->addMedia(UploadedFile::fake()->image('foreign.jpg'))->toMediaCollection(Post::CONTENT_IMAGES_COLLECTION);

    PageBlock::factory()->published()->create([
        'page_id' => $page->id,
        'type' => 'tiptap-text',
        'order' => 1,
        'data' => ['en' => ['text' => festivalNewsDocument([
            festivalNewsParagraph('Intro.'),
            ['type' => 'imageBlock', 'attrs' => ['mediaId' => $stage->id, 'src' => 'https://editor.preview/stage.jpg', 'caption' => ' On stage ']],
            ['type' => 'galleryBlock', 'attrs' => ['images' => [['mediaId' => $stage->id], ['mediaId' => $crowd->id], ['mediaId' => $foreign->id]]]],
            festivalNewsParagraph('Between.'),
            ['type' => 'quoteBlock', 'attrs' => ['text' => 'Improvise!', 'source' => '']],
            ['type' => 'linkBlock', 'attrs' => ['url' => 'https://www.moers-festival.de/programm', 'title' => null]],
            ['type' => 'linkBlock', 'attrs' => ['url' => 'javascript:alert(1)', 'title' => 'Bad']],
            ['type' => 'imageBlock', 'attrs' => ['mediaId' => $foreign->id]],
            ['type' => 'quoteBlock', 'attrs' => ['text' => '  ']],
            ['type' => 'videoBlock', 'attrs' => ['url' => 'https://stream.example.com/clip/master.m3u8', 'caption' => ' Soundcheck ', 'width' => 1920, 'height' => 1080, 'duration' => 12.5]],
            ['type' => 'videoBlock', 'attrs' => ['url' => 'file:///etc/passwd']],
        ])]],
    ]);

    $response = getJson("https://moers.app/api/v2/festival/news/{$post->id}")->assertSuccessful();

    expect($response->json('data.blocks.*.type'))->toBe(['text', 'image', 'gallery', 'text', 'quote', 'link', 'video'])
        ->and($response->json('data.blocks.6'))->toBe([
            'type' => 'video',
            'video' => ['url' => 'https://stream.example.com/clip/master.m3u8', 'poster_url' => null, 'width' => 1920, 'height' => 1080, 'duration' => 12.5],
            'caption' => 'Soundcheck',
        ])
        ->and($response->json('data.blocks.1.image.url'))->toStartWith('https://moers.app/')
        ->and($response->json('data.blocks.1.image.width'))->toBe(800)
        ->and($response->json('data.blocks.1.caption'))->toBe('On stage')
        ->and($response->json('data.blocks.2.images'))->toHaveCount(2)
        ->and($response->json('data.blocks.3.text'))->toBe(festivalNewsDocument([festivalNewsParagraph('Between.')]))
        ->and($response->json('data.blocks.4'))->toBe(['type' => 'quote', 'text' => 'Improvise!', 'source' => null])
        ->and($response->json('data.blocks.5'))->toBe(['type' => 'link', 'title' => 'moers-festival.de', 'url' => 'https://www.moers-festival.de/programm']);
});

test('link marks in a text keep only targets the apps can open', function () {
    $page = Page::factory()->published()->create(['slug' => ['en' => 'festival26/news/links']]);
    $post = festivalPost(festivalFeed(FestivalFeed::News->value), ['page_id' => $page->id]);
    $link = fn (string $text, string $href): array => ['type' => 'text', 'text' => $text, 'marks' => [['type' => 'bold'], ['type' => 'link', 'attrs' => ['href' => $href]]]];

    PageBlock::factory()->published()->create([
        'page_id' => $page->id,
        'type' => 'tiptap-text',
        'order' => 1,
        'data' => ['en' => ['text' => festivalNewsDocument([
            ['type' => 'paragraph', 'content' => [
                $link('Program', 'https://www.moers-festival.de/programm'),
                $link('Script', 'javascript:alert(1)'),
                $link('Shouting', ' JavaScript:alert(1)'),
                $link('Mail', 'mailto:info@moers-festival.de'),
                $link('Phone', 'tel:+492841000'),
                $link('Emergency', 'tel:112'),
                $link('Spaced', ' https://www.moers-festival.de/tickets '),
                $link('Relative', '/programm'),
            ]],
            ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [
                ['type' => 'paragraph', 'content' => [$link('Nested', 'data:text/html,<script>alert(1)</script>')]],
            ]]]],
        ])]],
    ]);

    $text = getJson("/api/v2/festival/news/{$post->id}")->assertSuccessful()->json('data.blocks.0.text');

    expect($text['content'][0]['content'])->toBe([
        $link('Program', 'https://www.moers-festival.de/programm'),
        ['type' => 'text', 'text' => 'Script', 'marks' => [['type' => 'bold']]],
        ['type' => 'text', 'text' => 'Shouting', 'marks' => [['type' => 'bold']]],
        $link('Mail', 'mailto:info@moers-festival.de'),
        $link('Phone', 'tel:+492841000'),
        $link('Emergency', 'tel:112'),
        $link('Spaced', 'https://www.moers-festival.de/tickets'),
        ['type' => 'text', 'text' => 'Relative', 'marks' => [['type' => 'bold']]],
    ])
        ->and($text['content'][1]['content'][0]['content'][0]['content'][0])
        ->toBe(['type' => 'text', 'text' => 'Nested', 'marks' => [['type' => 'bold']]]);
});

test('a post without a page yields its summary as one text block', function () {
    $post = festivalPost(festivalFeed(FestivalFeed::Instagram->value), [
        'title' => ['en' => 'Caption'],
        'summary' => ['en' => "First line.\n\nSecond line."],
    ]);

    getJson("/api/v2/festival/news/{$post->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.blocks', [[
            'type' => 'text',
            'text' => festivalNewsDocument([festivalNewsParagraph('First line.'), festivalNewsParagraph('Second line.')]),
        ]]);
});

test('unpublished, unknown and non-festival posts are not found', function () {
    $draft = Post::factory()->notPublished()->create();
    festivalFeed(FestivalFeed::News->value)->posts()->attach($draft->id);
    $city = festivalPost(festivalFeed('rheinische-post'));

    getJson("/api/v2/festival/news/{$draft->id}")->assertNotFound();
    getJson("/api/v2/festival/news/{$city->id}")->assertNotFound();
    getJson('/api/v2/festival/news/999999')->assertNotFound();
});

test('a section shows the posts of all its feeds once, newest first', function () {
    $interviews = Feed::factory()->for(Organisation::festival())->create(['name' => ['en' => 'Interviews']]);
    $news = festivalFeed(FestivalFeed::News->value);
    festivalNewsRow('latest', ['feeds' => [(string) $news->id, (string) $interviews->id]]);

    $older = festivalPost($news, ['published_at' => now()->subDay()]);
    $inBoth = festivalPost($interviews, ['published_at' => now()->subHours(2)]);
    $news->posts()->attach($inBoth->id);
    $newest = festivalPost($interviews, ['published_at' => now()->subHour()]);

    expect(getJson('/api/v2/festival/news/feed')->json('data.sections.0.items.*.id'))->toBe([$newest->id, $inBoth->id, $older->id]);
});

test('a section that names no title shows the name of its first feed', function () {
    festivalNewsRow('latest', ['title' => null]);
    $news = festivalFeed(FestivalFeed::News->value);
    $news->update(['name' => ['de' => 'Neues vom Festival', 'en' => 'Festival news']]);
    festivalPost($news, ['published_at' => now()]);

    expect(getJson('/api/v2/festival/news/feed', ['Accept-Language' => 'de'])->json('data.sections.0.title'))->toBe('Neues vom Festival');
});

test('inactive sections and the sections of other organisations are left out', function () {
    festivalNewsRow('latest', ['enabled' => false]);
    festivalPost(festivalFeed(FestivalFeed::News->value), ['published_at' => now()]);
    $cityFeed = Feed::factory()->for(Organisation::city())->create();
    festivalPost($cityFeed, ['published_at' => now()]);
    $cityPage = app(EntryRepository::class)->create(Organisation::city(), 'pages', [
        'title' => 'News',
        'blocks' => [['id' => 'city-news', 'type' => 'feed_section', 'enabled' => true, 'layout' => 'list', 'limit' => 10, 'feeds' => [(string) $cityFeed->id]]],
    ], published: true);
    app(FixedScreens::class)->assign(Organisation::city(), 'news', $cityPage->id);

    getJson('/api/v2/festival/news/feed')->assertExactJson(['data' => ['sections' => []]]);
});

test('a post of any feed of the festival organisation opens as an article', function () {
    $interviews = Feed::factory()->for(Organisation::festival())->create();
    $post = festivalPost($interviews, ['title' => ['en' => 'Interview']]);

    getJson("/api/v2/festival/news/{$post->id}")->assertSuccessful()->assertJsonPath('data.item.title', 'Interview');
});

test('the festival news tab is seeded with the sections it shipped with', function () {
    $sections = NewsSection::query()->ownedBy(Organisation::festival())->inTabOrder()->with('feeds')->get();

    expect($sections->pluck('key')->all())->toBe(['featured', 'recaps', 'latest', 'instagram'])
        ->and($sections->map(fn (NewsSection $section) => $section->feeds->sole()->identifier)->all())
        ->toBe(['moers-festival-featured', 'moers-festival-recaps', 'moers-festival-news', 'moers-festival-instagram'])
        ->and($sections->pluck('item_limit')->all())->toBe([6, 12, 20, 18])
        ->and($sections->pluck('manual_order')->all())->toBe([true, false, false, false])
        ->and($sections->pluck('show_title')->all())->toBe([false, true, true, true])
        ->and($sections->every(fn (NewsSection $section) => $section->feeds->sole()->organisation_id === Organisation::festival()->id))->toBeTrue();
});

test('seeding the news tab again changes nothing and rolling it back removes the sections', function () {
    $migration = require database_path('migrations/2026_12_02_190001_seed_festival_news_sections.php');
    festivalNewsSection('latest')->update(['item_limit' => 3]);

    $migration->up();
    expect(NewsSection::query()->count())->toBe(4)
        ->and(festivalNewsSection('latest')->item_limit)->toBe(3);

    $migration->down();
    expect(NewsSection::query()->count())->toBe(0)
        ->and(Feed::query()->byIdentifier('moers-festival-news')->exists())->toBeTrue();
});
