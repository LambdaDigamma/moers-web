<?php

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Events\Models\Event;

use function Pest\Laravel\artisan;
use function Pest\Laravel\getJson;

beforeEach(function () {
    Storage::fake('media');
    config(['app.url' => 'https://moers.app', 'festival.current_collection' => 'moers-festival-2026']);
});

/**
 * A header picture as uploads left it before sizes were stored and the phone conversion existed.
 */
function festivalEventWithLegacyPicture(UploadedFile $file): Media
{
    $event = Event::factory()->published()->create([
        'url' => null,
        'extras' => ['collection' => 'moers-festival-2026', 'external_id' => random_int(1, 1_000_000)],
    ]);
    $media = $event->addMedia($file)->toMediaCollection(Event::HEADER_MEDIA_COLLECTION);
    $media = Media::query()->findOrFail($media->getKey());

    if ($media->hasGeneratedConversion(Media::PHONE_CONVERSION)) {
        Storage::disk($media->conversions_disk)->delete($media->getPathRelativeToRoot(Media::PHONE_CONVERSION));
    }

    $media->forgetCustomProperty('width');
    $media->forgetCustomProperty('height');
    $media->forgetCustomProperty(Media::PHONE_CONVERSION);
    $media->markAsConversionNotGenerated(Media::PHONE_CONVERSION);
    $media->save();

    return $media;
}

function festivalEventImage(Media $media): ?array
{
    return getJson("https://moers.app/api/v2/festival/events/{$media->model_id}")->assertSuccessful()->json('data.image');
}

test('pictures without stored sizes get them, and the v2 event then carries width and height', function () {
    $media = festivalEventWithLegacyPicture(UploadedFile::fake()->image('portrait.jpg', 1080, 1350));

    expect(festivalEventImage($media))->toMatchArray(['width' => null, 'height' => null]);

    artisan('media:backfill-dimensions')
        ->expectsOutputToContain('Pictures updated: 1, already complete: 0, failed: 0.')
        ->assertSuccessful();

    $media->refresh();

    expect($media->custom_properties)->toMatchArray(['width' => 1080, 'height' => 1350, 'phone' => ['width' => 1080, 'height' => 1350]])
        ->and($media->hasGeneratedConversion(Media::PHONE_CONVERSION))->toBeTrue()
        ->and(festivalEventImage($media))->toMatchArray(['width' => 1080, 'height' => 1350])
        ->and(festivalEventImage($media)['url'])->toContain('/conversions/');
});

test('a picture wider than a phone needs is served in the size of its new phone conversion', function () {
    $media = festivalEventWithLegacyPicture(UploadedFile::fake()->image('wide.jpg', 1600, 900));

    artisan('media:backfill-dimensions')->assertSuccessful();

    expect($media->refresh()->custom_properties)->toMatchArray(['width' => 1600, 'height' => 900])
        ->and(festivalEventImage($media))->toMatchArray(['width' => 1200, 'height' => 675]);
});

test('a generated phone conversion without a stored size is measured instead of generated again', function () {
    $media = festivalEventWithLegacyPicture(UploadedFile::fake()->image('wide.jpg', 1600, 900));
    artisan('media:backfill-dimensions')->assertSuccessful();
    $media->refresh()->forgetCustomProperty(Media::PHONE_CONVERSION)->save();
    $conversionPath = $media->getPathRelativeToRoot(Media::PHONE_CONVERSION);
    $generatedAt = Storage::disk('media')->lastModified($conversionPath);

    expect(festivalEventImage($media))->toMatchArray(['width' => null, 'height' => null]);

    $this->travel(1)->minutes();
    artisan('media:backfill-dimensions')->assertSuccessful();

    expect(festivalEventImage($media))->toMatchArray(['width' => 1200, 'height' => 675])
        ->and(Storage::disk('media')->lastModified($conversionPath))->toBe($generatedAt);
});

test('running it again changes nothing', function () {
    $media = festivalEventWithLegacyPicture(UploadedFile::fake()->image('portrait.jpg', 1080, 1350));
    artisan('media:backfill-dimensions')->assertSuccessful();
    $updatedAt = $media->refresh()->updated_at;

    $this->travel(1)->minutes();
    artisan('media:backfill-dimensions')
        ->expectsOutputToContain('Pictures updated: 0, already complete: 1, failed: 0.')
        ->assertSuccessful();

    expect($media->refresh()->updated_at->equalTo($updatedAt))->toBeTrue();
});

test('files that are no pictures are left alone', function () {
    $media = festivalEventWithLegacyPicture(UploadedFile::fake()->create('programme.pdf', 10, 'application/pdf'));

    artisan('media:backfill-dimensions')
        ->expectsOutputToContain('Pictures updated: 0, already complete: 0, failed: 0.')
        ->assertSuccessful();

    expect($media->refresh()->custom_properties)->not->toHaveKeys(['width', 'height', 'phone']);
});

test('a picture whose file is gone is reported without stopping the others', function () {
    $missing = festivalEventWithLegacyPicture(UploadedFile::fake()->image('missing.jpg', 800, 600));
    Storage::disk($missing->disk)->delete($missing->getPathRelativeToRoot());
    $healthy = festivalEventWithLegacyPicture(UploadedFile::fake()->image('healthy.jpg', 800, 600));

    artisan('media:backfill-dimensions', ['--chunk' => 1])
        ->expectsOutputToContain("Media {$missing->id} (missing.jpg)")
        ->expectsOutputToContain('Pictures updated: 1, already complete: 0, failed: 1.')
        ->assertFailed();

    expect(festivalEventImage($healthy))->toMatchArray(['width' => 800, 'height' => 600])
        ->and(festivalEventImage($missing))->toMatchArray(['width' => null, 'height' => null]);
});
