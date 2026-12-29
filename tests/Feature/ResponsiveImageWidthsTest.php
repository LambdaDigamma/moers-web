<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Events\Models\Event;
use Spatie\MediaLibrary\ResponsiveImages\WidthCalculator\FileSizeOptimizedWidthCalculator;
use Spatie\MediaLibrary\ResponsiveImages\WidthCalculator\WidthCalculator;

it('offers distinct mobile and desktop sizes for a large city image without a full-size GD copy', function (int $width, int $height) {
    config(['media-library.image_driver' => 'gd']);

    $widths = app(WidthCalculator::class)->calculateWidths(fileSize: 2_800_993, width: $width, height: $height);

    expect($widths->first())->toBeGreaterThanOrEqual(1200)
        ->and($widths->last())->toBeLessThan(800)
        ->and($widths->all())->toBe($widths->unique()->sortDesc()->values()->all());

    foreach ($widths as $targetWidth) {
        expect(max($targetWidth, round($targetWidth * $height / $width)))->toBeLessThanOrEqual(2048);
    }
})->with([
    'landscape' => [7952, 5304],
    'portrait' => [5304, 7952],
]);

it('still returns a usable variant for a highly compressed large image', function () {
    config(['media-library.image_driver' => 'gd']);

    $widths = app(WidthCalculator::class)->calculateWidths(fileSize: 12_000, width: 6000, height: 4000);

    expect($widths)->toHaveCount(1)
        ->and($widths->first())->toBeBetween(1200, 2048);
});

it('keeps the default responsive sizes for other images', function (string $driver, int $width, int $height) {
    config(['media-library.image_driver' => $driver]);

    $default = new FileSizeOptimizedWidthCalculator;
    $widths = app(WidthCalculator::class)->calculateWidths(fileSize: 2_800_993, width: $width, height: $height);

    expect($widths->all())->toBe($default->calculateWidths(fileSize: 2_800_993, width: $width, height: $height)->all());
})->with([
    'small GD image' => ['gd', 800, 600],
    'regular GD photo' => ['gd', 4000, 3000],
    '20 megapixel GD photo' => ['gd', 5000, 4000],
    'large Imagick photo' => ['imagick', 7952, 5304],
]);

it('keeps the original and the phone image when the event header needs smaller responsive files', function () {
    config([
        'media-library.image_driver' => 'gd',
        'media-library.disk_name' => 'media',
        'media-library.queue_connection_name' => 'sync',
        'media-library.queue_conversions_after_database_commit' => false,
    ]);
    $disk = Storage::fake('media');
    $event = Event::factory()->published()->create();
    $file = UploadedFile::fake()->image('header.jpg', 6000, 4000);
    $checksum = hash_file('sha256', $file->path());

    $media = $event->addMedia($file)->toMediaCollection(Event::HEADER_MEDIA_COLLECTION)->refresh();
    $data = $media->toArray();

    expect(hash('sha256', $disk->get($media->getPathRelativeToRoot())))->toBe($checksum)
        ->and($media->getCustomProperty('phone.width'))->toBe(1200)
        ->and($media->getCustomProperty('phone.height'))->toBe(800)
        ->and($data['responsive_width'])->toBe(2048)
        ->and($data['responsive_height'])->toBe(1365)
        ->and($data['srcset'])->toContain('2048w');
});
