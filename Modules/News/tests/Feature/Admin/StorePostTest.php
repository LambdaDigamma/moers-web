<?php

use App\Models\Page;
use App\Models\PageBlock;
use Database\Factories\UserFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

beforeEach(function () {
    Storage::fake('media');
});

test('authenticated non admins cannot access post management routes', function () {
    $post = Post::factory()->create();

    actingAs(UserFactory::new()->create());

    get(route('posts.index'))->assertForbidden();
    get(route('posts.create'))->assertForbidden();
    get(route('posts.edit', $post))->assertForbidden();
    post(route('posts.store'))->assertForbidden();
    put(route('posts.update', $post))->assertForbidden();
    post(route('posts.content-images.store', $post))->assertForbidden();
    post(route('posts.publish', $post))->assertForbidden();
    post(route('posts.unpublish', $post))->assertForbidden();
    post(route('posts.archive', $post))->assertForbidden();
    post(route('posts.unarchive', $post))->assertForbidden();
});

test('admin users can store posts with feeds and tiptap content', function () {
    app()->setLocale('de');

    $feeds = Feed::factory()
        ->count(2)
        ->sequence(
            ['name' => ['de' => 'Rathaus'], 'identifier' => 'rathaus'],
            ['name' => ['de' => 'Kultur'], 'identifier' => 'kultur'],
        )
        ->create();

    $document = [
        'type' => 'doc',
        'content' => [
            [
                'type' => 'paragraph',
                'content' => [
                    [
                        'type' => 'text',
                        'text' => 'Der neue Beitragstext.',
                    ],
                ],
            ],
        ],
    ];

    actingAs(UserFactory::new()->admin()->create());

    post(route('posts.store'), [
        'title' => 'Neue Baustelle',
        'summary' => 'Die Arbeiten beginnen am Montag.',
        'external_href' => 'https://example.com/baustelle',
        'slug' => 'neue-baustelle',
        'feed_ids' => $feeds->pluck('id')->all(),
        'content' => $document,
        'header_image' => UploadedFile::fake()->image('header.jpg'),
    ])->assertRedirect();

    $post = Post::query()
        ->withNotPublished()
        ->with('feeds')
        ->sole();

    expect($post->title)->toBe('Neue Baustelle')
        ->and($post->summary)->toBe('Die Arbeiten beginnen am Montag.')
        ->and($post->external_href)->toBe('https://example.com/baustelle')
        ->and($post->slug)->toBe('neue-baustelle')
        ->and($post->feeds->pluck('id')->sort()->values()->all())->toBe($feeds->pluck('id')->sort()->values()->all())
        ->and($post->getMedia('header'))->toHaveCount(1)
        ->and($post->getFirstMedia('header')?->file_name)->toBe('header.jpg');

    $page = Page::query()
        ->withNotPublished()
        ->withArchived()
        ->findOrFail($post->page_id);
    $bodyBlocks = $page->blocks()
        ->withNotPublished()
        ->where('type', 'tiptap-text')
        ->get();

    expect($page->title)->toBe('Neue Baustelle')
        ->and($page->summary)->toBe('Die Arbeiten beginnen am Montag.')
        ->and($page->slug)->toBe('news/neue-baustelle')
        ->and($bodyBlocks)->toHaveCount(1);

    $bodyBlock = $bodyBlocks->sole();
    $data = $bodyBlock->getTranslation('data', 'de', false);

    expect($bodyBlock->type)->toBe('tiptap-text')
        ->and($data)->toHaveKey('text')
        ->and($data['text'])->toBe($document);

    getJson(route('festival.v1.pages.show', $post->page_id))
        ->assertNotFound();

    post(route('posts.publish', $post))->assertRedirect();

    getJson(route('festival.v1.pages.show', $post->page_id))
        ->assertSuccessful()
        ->assertJsonPath('data.id', $post->page_id)
        ->assertJsonPath('data.blocks.0.type', 'tiptap-text');
});

test('admin users can update posts without replacing unrelated page blocks', function () {
    app()->setLocale('de');

    $oldFeed = Feed::factory()->create(['name' => ['de' => 'Alt'], 'identifier' => 'alt']);
    $newFeed = Feed::factory()->create(['name' => ['de' => 'Neu'], 'identifier' => 'neu']);
    $page = Page::factory()->create([
        'title' => ['de' => 'Alter Titel'],
        'summary' => ['de' => 'Alter Auszug'],
        'slug' => ['de' => 'news/alter-titel'],
        'published_at' => now(),
    ]);
    $post = Post::factory()->create([
        'title' => ['de' => 'Alter Titel'],
        'summary' => ['de' => 'Alter Auszug'],
        'slug' => ['de' => 'alter-titel'],
        'external_href' => ['de' => 'https://example.com/alt'],
        'page_id' => $page->id,
    ]);

    $post->feeds()->attach($oldFeed, ['order' => 7]);

    $oldDocument = [
        'type' => 'doc',
        'content' => [
            [
                'type' => 'paragraph',
                'content' => [
                    ['type' => 'text', 'text' => 'Alter Text.'],
                ],
            ],
        ],
    ];
    $newDocument = [
        'type' => 'doc',
        'content' => [
            [
                'type' => 'paragraph',
                'content' => [
                    ['type' => 'text', 'text' => 'Aktualisierter Text.'],
                ],
            ],
        ],
    ];

    $unrelatedBlock = PageBlock::factory()->for($page)->create([
        'type' => 'hero',
        'order' => 0,
        'data' => ['de' => ['headline' => 'Bleibt bestehen']],
        'published_at' => now(),
    ]);
    $legacyBodyBlock = PageBlock::factory()->for($page)->create([
        'type' => 'tip-tap-text',
        'order' => 1,
        'data' => ['de' => ['text' => $oldDocument, 'style' => 'intro']],
        'published_at' => now(),
    ]);

    actingAs(UserFactory::new()->admin()->create());

    put(route('posts.update', $post), [
        'title' => 'Aktualisierter Titel',
        'summary' => 'Aktualisierter Auszug',
        'external_href' => 'https://example.com/neu',
        'slug' => 'aktualisierter-titel',
        'feed_ids' => [$newFeed->id],
        'content' => $newDocument,
    ])->assertRedirect();

    $post->refresh()->load(['feeds', 'page']);
    $legacyBodyBlock->refresh();
    $unrelatedBlock->refresh();
    $legacyBodyData = $legacyBodyBlock->getTranslation('data', 'de', false);

    expect($post->title)->toBe('Aktualisierter Titel')
        ->and($post->summary)->toBe('Aktualisierter Auszug')
        ->and($post->external_href)->toBe('https://example.com/neu')
        ->and($post->slug)->toBe('aktualisierter-titel')
        ->and($post->feeds->pluck('id')->all())->toBe([$newFeed->id])
        ->and($post->page_id)->toBe($page->id)
        ->and($legacyBodyBlock->type)->toBe('tip-tap-text')
        ->and($legacyBodyData['text'])->toBe($newDocument)
        ->and($legacyBodyData['style'])->toBe('intro')
        ->and($unrelatedBlock->type)->toBe('hero')
        ->and($unrelatedBlock->getTranslation('data', 'de', false))->toBe(['headline' => 'Bleibt bestehen']);

    expect(PageBlock::query()->withNotPublished()->where('page_id', $page->id)->count())->toBe(2)
        ->and(PageBlock::query()->withNotPublished()->where('page_id', $page->id)->whereIn('type', ['tiptap-text', 'tip-tap-text'])->count())->toBe(1)
        ->and(PageBlock::query()->withNotPublished()->whereKey($legacyBodyBlock->id)->exists())->toBeTrue()
        ->and(PageBlock::query()->withNotPublished()->whereKey($unrelatedBlock->id)->exists())->toBeTrue();
});

test('admin users can edit draft posts with draft page content', function () {
    app()->setLocale('de');

    $document = [
        'type' => 'doc',
        'content' => [
            [
                'type' => 'paragraph',
                'content' => [
                    ['type' => 'text', 'text' => 'Entwurfstext.'],
                ],
            ],
        ],
    ];
    $page = Page::factory()->notPublished()->create();
    PageBlock::factory()->for($page)->create([
        'type' => 'tiptap-text',
        'data' => ['de' => ['text' => $document]],
    ]);
    $post = Post::factory()->notPublished()->create(['page_id' => $page->id]);

    actingAs(UserFactory::new()->admin()->create());

    get(route('posts.edit', $post))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/edit-post')
            ->where('initialContent', $document));
});

test('admin users can upload pictures for the image blocks of a post', function () {
    $post = Post::factory()->create();

    actingAs(UserFactory::new()->admin()->create());

    $response = post(route('posts.content-images.store', $post), [
        'image' => UploadedFile::fake()->image('stage.jpg', 1600, 900),
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonStructure(['id', 'url']);

    $media = $post->refresh()->getFirstMedia(Post::CONTENT_IMAGES_COLLECTION);

    expect($media?->id)->toBe($response->json('id'))
        ->and($media?->file_name)->toBe('stage.jpg');
});

test('content pictures must be images', function () {
    $post = Post::factory()->create();

    actingAs(UserFactory::new()->admin()->create());

    post(route('posts.content-images.store', $post), [
        'image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');
});

test('content pictures must be of a type the body accepts', function () {
    $post = Post::factory()->create();

    actingAs(UserFactory::new()->admin()->create());

    post(route('posts.content-images.store', $post), [
        'image' => UploadedFile::fake()->image('scan.bmp'),
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['image' => 'Erlaubt sind JPEG, PNG, WebP und GIF.']);
});

test('admin users can save typed blocks in the body of a post', function () {
    app()->setLocale('de');

    $post = Post::factory()->create(['title' => ['de' => 'Bericht']]);
    $first = $post->addMedia(UploadedFile::fake()->image('one.jpg'))->toMediaCollection(Post::CONTENT_IMAGES_COLLECTION);
    $second = $post->addMedia(UploadedFile::fake()->image('two.jpg'))->toMediaCollection(Post::CONTENT_IMAGES_COLLECTION);

    $document = [
        'type' => 'doc',
        'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Einleitung.']]],
            ['type' => 'imageBlock', 'attrs' => ['mediaId' => $first->id, 'src' => $first->getFullUrl(), 'caption' => 'Auf der Bühne']],
            ['type' => 'galleryBlock', 'attrs' => ['images' => [['mediaId' => $first->id, 'src' => null], ['mediaId' => $second->id, 'src' => null]]]],
            ['type' => 'quoteBlock', 'attrs' => ['text' => 'Improvisiert!', 'source' => 'Das Festival']],
            ['type' => 'linkBlock', 'attrs' => ['url' => 'https://moers-festival.de', 'title' => null]],
        ],
    ];

    actingAs(UserFactory::new()->admin()->create());

    put(route('posts.update', $post), [
        'title' => 'Bericht',
        'content' => $document,
    ])->assertRedirect()->assertSessionHasNoErrors();

    get(route('posts.edit', $post))
        ->assertInertia(fn (Assert $page) => $page
            ->where('initialContent.content.1.type', 'imageBlock')
            ->where('initialContent.content.1.attrs.mediaId', $first->id)
            ->where('initialContent.content.3.attrs.text', 'Improvisiert!')
            ->where('initialContent.content.4.attrs.url', 'https://moers-festival.de'));
});

test('typed blocks are validated when a post is saved', function (array $node, string $errorKey) {
    $post = Post::factory()->create();
    $otherPost = Post::factory()->create();
    $foreignImage = $otherPost->addMedia(UploadedFile::fake()->image('foreign.jpg'))->toMediaCollection(Post::CONTENT_IMAGES_COLLECTION);

    if (($node['attrs']['mediaId'] ?? null) === 'foreign') {
        $node['attrs']['mediaId'] = $foreignImage->id;
    }

    actingAs(UserFactory::new()->admin()->create());

    put(route('posts.update', $post), [
        'title' => 'Bericht',
        'content' => [
            'type' => 'doc',
            'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Text.']]],
                $node,
            ],
        ],
    ])->assertSessionHasErrors($errorKey);
})->with([
    'an image of another post' => [['type' => 'imageBlock', 'attrs' => ['mediaId' => 'foreign']], 'content.content.1.attrs.mediaId'],
    'an image without a picture' => [['type' => 'imageBlock', 'attrs' => ['mediaId' => null]], 'content.content.1.attrs.mediaId'],
    'a gallery with one picture' => [['type' => 'galleryBlock', 'attrs' => ['images' => [['mediaId' => 1]]]], 'content.content.1.attrs.images'],
    'a quote without text' => [['type' => 'quoteBlock', 'attrs' => ['text' => '', 'source' => 'Jemand']], 'content.content.1.attrs.text'],
    'a link without a web address' => [['type' => 'linkBlock', 'attrs' => ['url' => 'javascript:alert(1)']], 'content.content.1.attrs.url'],
    'a video without a web address' => [['type' => 'videoBlock', 'attrs' => ['url' => 'file:///clip.mp4']], 'content.content.1.attrs.url'],
    'a video with an impossible size' => [['type' => 'videoBlock', 'attrs' => ['url' => 'https://example.com/clip.mp4', 'width' => 0]], 'content.content.1.attrs.width'],
]);

function postVideoFile(string $name = 'recap.mp4'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free")->mimeType('video/mp4');
}

test('admin users can attach a video file with its measured size and a poster', function () {
    actingAs(UserFactory::new()->admin()->create());

    post(route('posts.store'), [
        'title' => 'Tagesrückblick',
        'feed_ids' => [Feed::query()->byIdentifier('moers-festival-recaps')->sole()->id],
        'video' => postVideoFile(),
        'video_width' => 1080,
        'video_height' => 1920,
        'video_duration' => 34.5,
        'video_poster' => UploadedFile::fake()->image('poster.jpg', 1080, 1920),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $post = Post::query()->withNotPublished()->sole();
    $video = $post->getFirstMedia('video');

    expect($video?->file_name)->toBe('recap.mp4')
        ->and($video->getCustomProperty('width'))->toBe(1080)
        ->and($video->getCustomProperty('height'))->toBe(1920)
        ->and($video->getCustomProperty('duration'))->toBe(34.5)
        ->and($post->getFirstMedia('video_poster')?->file_name)->toBe('poster.jpg');

    get(route('posts.edit', $post))
        ->assertInertia(fn (Assert $page) => $page
            ->where('post.video.source', 'file')
            ->where('post.video.file_name', 'recap.mp4')
            ->where('post.video.width', 1080)
            ->where('post.video.height', 1920)
            ->where('post.video.duration', 34.5)
            ->where('post.video.has_poster', true)
            ->etc());

    put(route('posts.update', $post), ['title' => 'Tagesrückblick', 'feed_ids' => $post->feeds->pluck('id')->all(), 'video_width' => 720, 'video_height' => 1280, 'video_duration' => 34.5])
        ->assertSessionHasNoErrors();

    expect($post->refresh()->getFirstMedia('video')?->getCustomProperty('width'))->toBe(720);

    $post->publish();

    getJson("/api/v2/festival/news/{$post->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.item.kind', 'video')
        ->assertJsonPath('data.item.video.width', 720)
        ->assertJsonPath('data.item.video.height', 1280)
        ->assertJsonPath('data.item.video.duration', 34.5);
});

test('a video url replaces the video file, and the video can be removed', function () {
    actingAs(UserFactory::new()->admin()->create());

    $post = Post::factory()->create(['title' => ['de' => 'Rückblick'], 'extras' => ['type' => 'instagram']]);
    $post->addMedia(postVideoFile())->toMediaCollection('video');
    $post->addMedia(UploadedFile::fake()->image('poster.jpg'))->toMediaCollection('video_poster');

    put(route('posts.update', $post), [
        'title' => 'Rückblick',
        'video_url' => 'https://stream.example.com/recap/master.m3u8',
        'video_width' => 1080,
        'video_height' => 1920,
        'video_duration' => 61,
    ])->assertSessionHasNoErrors();

    $post = Post::query()->withNotPublished()->findOrFail($post->id);

    expect($post->getMedia('video'))->toHaveCount(0)
        ->and($post->extras->get('type'))->toBe('instagram')
        ->and($post->extras->get('video'))->toBe([
            'url' => 'https://stream.example.com/recap/master.m3u8',
            'width' => 1080,
            'height' => 1920,
            'duration' => 61,
        ]);

    get(route('posts.edit', $post))
        ->assertInertia(fn (Assert $page) => $page
            ->where('post.video.source', 'url')
            ->where('post.video.url', 'https://stream.example.com/recap/master.m3u8')
            ->etc());

    put(route('posts.update', $post), ['title' => 'Rückblick', 'remove_video' => true, 'remove_video_poster' => true])
        ->assertSessionHasNoErrors();

    $post = Post::query()->withNotPublished()->findOrFail($post->id);

    expect($post->extras->has('video'))->toBeFalse()
        ->and($post->extras->get('type'))->toBe('instagram')
        ->and($post->getMedia('video_poster'))->toHaveCount(0);

    get(route('posts.edit', $post))
        ->assertInertia(fn (Assert $page) => $page->where('post.video', null)->etc());
});

test('saving a post keeps what else is stored with its video url', function () {
    actingAs(UserFactory::new()->admin()->create());

    $post = Post::factory()->create(['extras' => ['video' => [
        'url' => 'https://stream.example.com/a.m3u8',
        'poster_url' => 'https://stream.example.com/a.jpg',
        'width' => 1080,
    ]]]);

    put(route('posts.update', $post), ['title' => 'Rückblick', 'video_url' => 'https://stream.example.com/a.m3u8', 'video_width' => 720])
        ->assertSessionHasNoErrors();

    expect(Post::query()->withNotPublished()->findOrFail($post->id)->extras->get('video'))->toBe([
        'url' => 'https://stream.example.com/a.m3u8',
        'poster_url' => 'https://stream.example.com/a.jpg',
        'width' => 720,
    ]);

    put(route('posts.update', $post), ['title' => 'Rückblick', 'video_url' => 'https://stream.example.com/b.m3u8'])
        ->assertSessionHasNoErrors();

    expect(Post::query()->withNotPublished()->findOrFail($post->id)->extras->get('video'))->toBe(['url' => 'https://stream.example.com/b.m3u8']);
});

test('posts in the featured or recaps feed get a festival page slug', function () {
    actingAs(UserFactory::new()->admin()->create());
    config(['festival.current_collection' => 'moers-festival-2026']);

    post(route('posts.store'), [
        'title' => 'Tag eins',
        'slug' => 'tag-eins',
        'feed_ids' => [Feed::query()->byIdentifier('moers-festival-recaps')->sole()->id],
    ])->assertSessionHasNoErrors();

    $post = Post::query()->withNotPublished()->sole();

    expect(Page::query()->withNotPublished()->findOrFail($post->page_id)->slug)->toBe('festival26/news/tag-eins');
});

test('the video of a post is validated', function (array $input, string $errorKey) {
    actingAs(UserFactory::new()->admin()->create());

    post(route('posts.store'), ['title' => 'Rückblick', ...$input])
        ->assertSessionHasErrors($errorKey);

    expect(Post::query()->withNotPublished()->count())->toBe(0);
})->with([
    'not a video' => [fn () => ['video' => UploadedFile::fake()->image('picture.jpg')], 'video'],
    'file and url' => [fn () => ['video' => postVideoFile(), 'video_url' => 'https://example.com/a.m3u8'], 'video_url'],
    'no web url' => [fn () => ['video_url' => 'ftp://example.com/a.mp4'], 'video_url'],
    'negative width' => [fn () => ['video_url' => 'https://example.com/a.mp4', 'video_width' => -1], 'video_width'],
    'poster is no picture' => [fn () => ['video_poster' => postVideoFile('poster.mp4')], 'video_poster'],
]);
