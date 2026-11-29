<?php

use App\Blocks\TipTapTextWithMedia;
use App\Blocks\VimeoVideo;
use App\Models\PageBlock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('media');
    Queue::fake();
});

it('loads the registered block types and their media collections', function () {
    expect(PageBlock::allBlockables()->keys()->all())->toBe([
        'hero',
        'tiptap-text',
        'tip-tap-text-with-media',
        'vimeo-video',
        'youtube-video',
        'link-list',
        'image-collection',
        'audio-player',
    ])
        ->and(PageBlock::allDefaultMediaCollections()->values()->all())->toBe(['header', 'images', 'audio_file'])
        ->and(TipTapTextWithMedia::slotSchema())->toBe(['aside' => [VimeoVideo::class]]);
});

it('attaches a local media file to its existing block collection', function (string $type, string $collection, string $filename) {
    $block = PageBlock::factory()->published()->create(['type' => $type]);
    $file = str_ends_with($filename, '.mp3')
        ? UploadedFile::fake()->create($filename, 10, 'audio/mpeg')
        : UploadedFile::fake()->image($filename);

    $media = $block->addMedia($file)->toMediaCollection($collection, 'media');

    expect($block->generateBlockable()::typeIdentifier())->toBe($type)
        ->and($block->fresh()->getMedia($collection)->sole()->id)->toBe($media->id)
        ->and($media->collection_name)->toBe($collection)
        ->and($media->model_type)->toBe(PageBlock::class)
        ->and($media->model_id)->toBe($block->id);

    Storage::disk('media')->assertExists($media->getPathRelativeToRoot());
})->with([
    'hero header' => ['hero', 'header', 'header.jpg'],
    'image collection' => ['image-collection', 'images', 'image.jpg'],
    'audio player' => ['audio-player', 'audio_file', 'audio.mp3'],
]);
