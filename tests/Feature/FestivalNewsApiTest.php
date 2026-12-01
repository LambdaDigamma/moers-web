<?php

use App\Models\Media;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Storage::fake('media');

    config([
        'app.url' => 'https://moers.app',
        'festival.news.sections' => [
            ['id' => 'featured', 'feed' => 'moers-festival-featured', 'layout' => 'hero', 'order' => 'manual', 'limit' => 6, 'title' => null],
            ['id' => 'recaps', 'feed' => 'moers-festival-recaps', 'layout' => 'videos', 'limit' => 12],
            ['id' => 'latest', 'feed' => 'moers-festival-news', 'layout' => 'list', 'limit' => 2, 'title' => ['de' => 'Neuigkeiten', 'en' => 'News']],
            [
                'id' => 'instagram',
                'feed' => 'moers-festival-instagram',
                'layout' => 'grid',
                'limit' => 18,
                'link' => ['title' => '@moersfestival', 'url' => 'https://www.instagram.com/moersfestival/'],
            ],
        ],
    ]);
});

function festivalNewsFeed(string $identifier, string $name = 'Feed'): Feed
{
    return Feed::query()->byIdentifier($identifier)->first()
        ?? Feed::factory()->create(['identifier' => $identifier, 'name' => ['en' => $name, 'de' => $name]]);
}

function festivalNewsPost(Feed $feed, array $attributes = [], ?int $order = null): Post
{
    $post = Post::factory()->published()->create($attributes);
    $feed->posts()->attach($post->id, ['order' => $order]);

    return $post;
}

/**
 * Page blocks cannot take media through the media library here, as their collections need
 * Media Library Pro. Rows from the previous system exist, so one is written directly.
 */
function festivalNewsBlockImage(PageBlock $block, string $fileName, int $order, array $caption = []): Media
{
    $media = (new Media)->forceFill([
        'model_type' => $block->getMorphClass(),
        'model_id' => $block->id,
        'uuid' => (string) Str::uuid(),
        'collection_name' => 'images',
        'name' => $fileName,
        'file_name' => $fileName,
        'mime_type' => 'image/jpeg',
        'disk' => 'media',
        'conversions_disk' => 'media',
        'size' => 100,
        'manipulations' => [],
        'custom_properties' => [],
        'generated_conversions' => [],
        'responsive_images' => [],
        'order_column' => $order,
        'caption' => $caption,
    ]);
    $media->save();

    Storage::disk('media')->put($media->getPathRelativeToRoot(), 'image');

    return $media;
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
    $post = festivalNewsPost(festivalNewsFeed('moers-festival-recaps', 'Daily recaps'), [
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

    getJson('https://moers.app/api/v1/festival/news/feed')
        ->assertSuccessful()
        ->assertHeader('ETag')
        ->assertExactJson([
            'data' => [
                'sections' => [[
                    'id' => 'recaps',
                    'layout' => 'videos',
                    'title' => 'Daily recaps',
                    'link' => null,
                    'items' => [[
                        'id' => $post->id,
                        'kind' => 'video',
                        'title' => 'Day 1',
                        'summary' => 'The first day in 30 seconds.',
                        'published_at' => '2026-11-29T09:00:13+00:00',
                        'image' => [
                            'url' => $header->getFullUrl('phone'),
                            'width' => 1080,
                            'height' => 1350,
                            'alt' => null,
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
    $featured = festivalNewsFeed('moers-festival-featured', 'Featured');
    $news = festivalNewsFeed('moers-festival-news', 'Neuigkeiten');
    $instagram = festivalNewsFeed('moers-festival-instagram', 'Instagram');
    festivalNewsFeed('moers-festival-recaps', 'Recaps');

    $old = festivalNewsPost($news, ['title' => ['en' => 'Old'], 'published_at' => now()->subDays(3)]);
    $newest = festivalNewsPost($news, ['title' => ['en' => 'Newest'], 'published_at' => now()->subHour()]);
    $middle = festivalNewsPost($news, ['title' => ['en' => 'Middle'], 'published_at' => now()->subDay()]);
    festivalNewsPost($news, ['title' => ['en' => 'Draft'], 'published_at' => null]);

    $pinnedSecond = festivalNewsPost($featured, ['published_at' => now()], 2);
    $pinnedFirst = festivalNewsPost($featured, ['published_at' => now()->subWeek()], 1);
    $withoutPicture = festivalNewsPost($featured, ['published_at' => now()], 0);

    $picture = festivalNewsPost($instagram, [
        'title' => ['en' => 'A caption that was cut...'],
        'external_href' => ['en' => 'https://www.instagram.com/p/abc'],
        'extras' => ['guid' => 'x', 'type' => 'instagram'],
    ]);

    foreach ([$pinnedFirst, $pinnedSecond, $picture] as $post) {
        $post->addMedia(UploadedFile::fake()->image('picture.jpg', 2000, 1500))->toMediaCollection('header');
    }

    $response = getJson('https://moers.app/api/v1/festival/news/feed')->assertSuccessful();

    expect($response->json('data.sections.*.id'))->toBe(['featured', 'latest', 'instagram'])
        ->and($response->json('data.sections.*.layout'))->toBe(['hero', 'list', 'grid'])
        ->and($response->json('data.sections.*.title'))->toBe([null, 'News', 'Instagram'])
        ->and($response->json('data.sections.0.items.*.id'))->toBe([$pinnedFirst->id, $pinnedSecond->id])
        ->and($response->json('data.sections.0.items.*.id'))->not->toContain($withoutPicture->id)
        ->and($response->json('data.sections.1.items.*.id'))->toBe([$newest->id, $middle->id])
        ->and($response->json('data.sections.1.items.*.id'))->not->toContain($old->id)
        ->and($response->json('data.sections.1.items.0.kind'))->toBe('article')
        ->and($response->json('data.sections.1.items.0.image'))->toBeNull()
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
    $featured = festivalNewsFeed('moers-festival-featured');
    $news = festivalNewsFeed('moers-festival-news');

    $both = festivalNewsPost($news, ['published_at' => now()]);
    $featured->posts()->attach($both->id, ['order' => 1]);
    $both->addMedia(UploadedFile::fake()->image('picture.jpg'))->toMediaCollection('header');

    $older = festivalNewsPost($news, ['published_at' => now()->subDay()]);
    $oldest = festivalNewsPost($news, ['published_at' => now()->subDays(2)]);

    $response = getJson('/api/v1/festival/news/feed')->assertSuccessful();

    expect($response->json('data.sections.0.items.*.id'))->toBe([$both->id])
        ->and($response->json('data.sections.1.items.*.id'))->toBe([$older->id, $oldest->id]);
});

test('the section feeds exist after migrating', function () {
    expect(Feed::query()->byIdentifier('moers-festival-featured')->sole()->getTranslation('name', 'de'))->toBe('Highlights')
        ->and(Feed::query()->byIdentifier('moers-festival-recaps')->sole()->getTranslation('name', 'en'))->toBe('Daily recaps');
});

test('the news feed is empty without posts', function () {
    getJson('/api/v1/festival/news/feed')
        ->assertSuccessful()
        ->assertExactJson(['data' => ['sections' => []]]);
});

test('a video in the media collection of a post is served with its stored size and duration', function () {
    $post = festivalNewsPost(festivalNewsFeed('moers-festival-recaps'), ['title' => ['en' => 'Recap']]);

    $post->addMedia(UploadedFile::fake()->createWithContent('recap.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free"))
        ->withCustomProperties(['width' => 1080, 'height' => 1920, 'duration' => 34.5])
        ->toMediaCollection('video');
    $post->addMedia(UploadedFile::fake()->image('poster.jpg', 1080, 1920))->toMediaCollection('video_poster');
    $post->refresh();

    getJson('https://moers.app/api/v1/festival/news/feed')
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

    $post = Post::factory()->published()->create(['title' => ['en' => 'Festival Update'], 'page_id' => $page->id]);

    $response = getJson("https://moers.app/api/v1/festival/news/{$post->id}")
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
    $post = Post::factory()->published()->create(['page_id' => $page->id]);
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

    $response = getJson("https://moers.app/api/v1/festival/news/{$post->id}")->assertSuccessful();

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

test('a post without a page yields its summary as one text block', function () {
    $post = Post::factory()->published()->create([
        'title' => ['en' => 'Caption'],
        'summary' => ['en' => "First line.\n\nSecond line."],
    ]);

    getJson("/api/v1/festival/news/{$post->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.blocks', [[
            'type' => 'text',
            'text' => festivalNewsDocument([festivalNewsParagraph('First line.'), festivalNewsParagraph('Second line.')]),
        ]]);
});

test('unpublished and unknown posts are not found', function () {
    $post = Post::factory()->notPublished()->create();

    getJson("/api/v1/festival/news/{$post->id}")->assertNotFound();
    getJson('/api/v1/festival/news/999999')->assertNotFound();
});

test('the legacy news endpoints list the newest posts first', function () {
    $feed = festivalNewsFeed('moers-festival-news');

    $old = festivalNewsPost($feed, ['published_at' => now()->subDays(2)], 0);
    $newest = festivalNewsPost($feed, ['published_at' => now()->subHour()], 2);
    $middle = festivalNewsPost($feed, ['published_at' => now()->subDay()], 1);

    $expected = [$newest->id, $middle->id, $old->id];

    expect(getJson('/api/v1/festival/news')->assertSuccessful()->json('data.*.id'))->toBe($expected)
        ->and(getJson('/api/v1/festival/feeds/moers-festival-news/posts')->assertSuccessful()->json('data.*.id'))->toBe($expected);
});

test('the endpoints of app versions in the stores keep the payload those versions decode', function () {
    $feed = festivalNewsFeed('moers-festival-news');
    $post = festivalNewsPost($feed, [
        'title' => ['en' => 'Recap'],
        'summary' => ['en' => 'Day one.'],
        'extras' => ['type' => 'instagram', 'video' => ['url' => 'https://example.com/a.m3u8', 'width' => 1080, 'height' => 1920, 'duration' => 34.5]],
    ], 1);

    $post->addMedia(UploadedFile::fake()->image('header.jpg', 2000, 1500))->toMediaCollection('header');
    $post->addMedia(UploadedFile::fake()->createWithContent('recap.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free"))->toMediaCollection('video');
    $post->addMedia(UploadedFile::fake()->image('poster.jpg'))->toMediaCollection('video_poster');
    $post->addMedia(UploadedFile::fake()->image('inline.png'))->toMediaCollection(Post::CONTENT_IMAGES_COLLECTION);

    $payloads = [
        getJson('/api/v1/festival/news')->assertSuccessful()->json('data.0'),
        getJson("/api/v1/festival/feeds/{$feed->id}/posts")->assertSuccessful()->json('data.0'),
        getJson("/api/v1/festival/posts/{$post->id}")->assertSuccessful()->json('data'),
        getJson("/api/v1/feeds/{$feed->id}/posts")->assertSuccessful()->json('data.0'),
        getJson("/api/v1/posts/{$post->id}")->assertSuccessful()->json('data'),
    ];

    foreach ($payloads as $payload) {
        expect($payload['id'])->toBe($post->id)
            ->and($payload['title'])->toBe('Recap')
            ->and($payload['summary'])->toBe('Day one.')
            ->and($payload['extras']['type'])->toBe('instagram')
            ->and(array_keys($payload['media_collections']))->toBe(['header'])
            ->and($payload['media_collections']['header'][0])->toMatchArray([
                'collection_name' => 'header',
                'mime_type' => 'image/jpeg',
                'file_name' => 'header.jpg',
            ])
            ->and($payload['media_collections']['header'][0]['full_url'])->toEndWith('/header.jpg')
            ->and(collect($payload['media'] ?? [])->pluck('mime_type')->unique()->values()->all())->toBe(['image/jpeg']);
    }
});

test('posts of the featured and recaps feeds are festival news for app versions in the stores', function () {
    $recap = festivalNewsPost(festivalNewsFeed('moers-festival-recaps'), ['published_at' => now()]);
    $highlight = festivalNewsPost(festivalNewsFeed('moers-festival-featured'), ['published_at' => now()->subDay()]);
    $city = festivalNewsPost(festivalNewsFeed('rheinische-post'));

    expect(getJson('/api/v1/festival/news')->assertSuccessful()->json('data.*.id'))->toBe([$recap->id, $highlight->id])
        ->not->toContain($city->id);
});
