<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\News\Models\Post;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Storage::fake('media');
});

test('the legacy news endpoints list the newest posts first', function () {
    $feed = festivalFeed('moers-festival-news');

    $old = festivalPost($feed, ['published_at' => now()->subDays(2)], 0);
    $newest = festivalPost($feed, ['published_at' => now()->subHour()], 2);
    $middle = festivalPost($feed, ['published_at' => now()->subDay()], 1);

    $expected = [$newest->id, $middle->id, $old->id];

    expect(getJson('/api/v1/festival/news')->assertSuccessful()->json('data.*.id'))->toBe($expected)
        ->and(getJson('/api/v1/festival/feeds/moers-festival-news/posts')->assertSuccessful()->json('data.*.id'))->toBe($expected)
        ->and(getJson('/api/v1/festival/feeds/moers-festival-news')->assertSuccessful()->json('data.posts.*.id'))->toBe($expected);
});

test('posts of a feed published at the same time follow the manual order of the feed', function () {
    $feed = festivalFeed('moers-festival-news');
    $publishedAt = now()->subHour();

    $second = festivalPost($feed, ['published_at' => $publishedAt], 2);
    $first = festivalPost($feed, ['published_at' => $publishedAt], 1);

    expect(getJson('/api/v1/festival/feeds/moers-festival-news/posts')->assertSuccessful()->json('data.*.id'))->toBe([$first->id, $second->id])
        ->and(getJson('/api/v1/festival/feeds/moers-festival-news')->assertSuccessful()->json('data.posts.*.id'))->toBe([$first->id, $second->id]);
});

test('the legacy news endpoints serve the requested page size up to the maximum', function (string $uri, int $perPage) {
    $feed = festivalFeed('moers-festival-news');

    foreach (range(1, 12) as $day) {
        festivalPost($feed, ['published_at' => now()->subDays($day)]);
    }

    getJson($uri)->assertSuccessful()->assertJsonPath('meta.per_page', $perPage);
})->with([
    'news by default' => ['/api/v1/festival/news', 10],
    'news with a size' => ['/api/v1/festival/news?page[size]=50', 50],
    'news above the maximum' => ['/api/v1/festival/news?page[size]=500', 100],
    'feed posts by default' => ['/api/v1/festival/feeds/moers-festival-news/posts', 10],
    'feed posts with a size' => ['/api/v1/festival/feeds/moers-festival-news/posts?page[size]=50', 50],
    'feed posts above the maximum' => ['/api/v1/festival/feeds/moers-festival-news/posts?page[size]=500', 100],
]);

test('a feed lists the requested page of its posts', function () {
    $feed = festivalFeed('moers-festival-news');

    $posts = collect(range(1, 12))
        ->map(fn (int $day): Post => festivalPost($feed, ['published_at' => now()->subDays($day)]));

    expect(getJson('/api/v1/festival/feeds/moers-festival-news')->assertSuccessful()->json('data.posts.*.id'))
        ->toBe($posts->take(10)->pluck('id')->all())
        ->and(getJson('/api/v1/festival/feeds/moers-festival-news?page[size]=5&page[number]=2')->assertSuccessful()->json('data.posts.*.id'))
        ->toBe($posts->slice(5, 5)->pluck('id')->values()->all());
});

test('the endpoints of app versions in the stores keep the payload those versions decode', function () {
    $feed = festivalFeed('moers-festival-news');
    $post = festivalPost($feed, [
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
    $recap = festivalPost(festivalFeed('moers-festival-recaps'), ['published_at' => now()]);
    $highlight = festivalPost(festivalFeed('moers-festival-featured'), ['published_at' => now()->subDay()]);
    $city = festivalPost(festivalFeed('rheinische-post'));

    expect(getJson('/api/v1/festival/news')->assertSuccessful()->json('data.*.id'))->toBe([$recap->id, $highlight->id]);
});
