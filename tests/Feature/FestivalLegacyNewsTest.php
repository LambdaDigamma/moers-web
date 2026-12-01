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
        ->and(getJson('/api/v1/festival/feeds/moers-festival-news/posts')->assertSuccessful()->json('data.*.id'))->toBe($expected);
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

    expect(getJson('/api/v1/festival/news')->assertSuccessful()->json('data.*.id'))->toBe([$recap->id, $highlight->id])
        ->not->toContain($city->id);
});
