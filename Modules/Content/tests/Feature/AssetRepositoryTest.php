<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Content\Assets\AssetReferences;
use Modules\Content\Assets\AssetRepository;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Exceptions\AssetInUse;
use Modules\Content\Globals\GlobalVariables;
use Modules\Content\Jobs\WarmAssetPresets;
use Modules\Content\Models\Asset;
use Modules\Content\Models\Entry;
use Modules\Content\Models\GlobalSetVariables;
use Modules\Content\Models\Revision;
use Modules\Content\Revisions\EntryRevisions;
use Modules\Content\Tests\Support\ContentFixtures;
use Modules\Management\Models\Organisation;

beforeEach(function () {
    config(['media-library.disk_name' => 'media']);
    ContentFixtures::useFixtureDefinitions();
    Storage::fake('media');
});

function uploadContentImage(Organisation $organisation, string $name = 'Bühne am Abend.jpg', int $width = 1600, int $height = 1000, array $data = []): Asset
{
    return app(AssetRepository::class)->upload($organisation, 'pages', UploadedFile::fake()->image($name, $width, $height), $data);
}

it('uploads an image with its meta and warms the phone preset', function () {
    $organisation = Organisation::factory()->create();
    $assets = app(AssetRepository::class);

    $asset = uploadContentImage($organisation, data: ['alt' => 'Die Bühne', 'credits' => 'Stadt Moers'])->refresh();

    expect($asset)
        ->organisation_id->toBe($organisation->id)
        ->container->toBe('pages')
        ->folder->toBe('')
        ->basename->toBe('buhne-am-abend.jpg')
        ->filename->toBe('buhne-am-abend')
        ->extension->toBe('jpg')
        ->path->toBe('buhne-am-abend.jpg')
        ->and($asset->version)->toBeUuid()
        ->and($asset->meta)->toMatchArray([
            'width' => 1600,
            'height' => 1000,
            'mime_type' => 'image/jpeg',
            'data' => ['alt' => 'Die Bühne', 'credits' => 'Stadt Moers'],
            'presets' => ['phone' => ['width' => 1200, 'height' => 750]],
        ])
        ->and($asset->meta['size'])->toBeGreaterThan(0)
        ->and($asset->meta['last_modified'])->toBeInt()
        ->and($asset->reference())->toBe('pages::buhne-am-abend.jpg');

    Storage::disk('media')->assertExists("organisations/{$organisation->id}/pages/buhne-am-abend.jpg");
    Storage::disk('media')->assertExists("organisations/{$organisation->id}/pages/.presets/phone/buhne-am-abend.jpg");

    expect(array_slice(getimagesizefromstring(Storage::disk('media')->get($assets->presetPath($asset, 'phone'))), 0, 2))->toBe([1200, 750])
        ->and($assets->delivery($asset))->toBe([
            'url' => Storage::disk('media')->url($assets->presetPath($asset, 'phone')).'?v='.$asset->version,
            'width' => 1200,
            'height' => 750,
            'alt' => 'Die Bühne',
            'credits' => 'Stadt Moers',
        ]);
});

it('does not enlarge images smaller than the preset', function () {
    $asset = uploadContentImage(Organisation::factory()->create(), 'klein.png', 400, 300)->refresh();

    expect($asset->extension)->toBe('png')
        ->and($asset->presetSize('phone'))->toBe(['width' => 400, 'height' => 300]);
});

it('delivers the original until the preset exists', function () {
    Queue::fake();
    $assets = app(AssetRepository::class);
    $asset = uploadContentImage(Organisation::factory()->create());

    Queue::assertPushed(WarmAssetPresets::class, fn (WarmAssetPresets $job) => $job->assetId === $asset->id && $job->version === $asset->version);

    expect($assets->delivery($asset))->toMatchArray([
        'url' => Storage::disk('media')->url($assets->storagePath($asset)).'?v='.$asset->version,
        'width' => 1600,
        'height' => 1000,
    ]);
});

it('numbers a file name that is taken and keeps organisations apart', function () {
    $organisation = Organisation::factory()->create();

    $first = uploadContentImage($organisation, 'Plakat.jpg');
    $second = uploadContentImage($organisation, 'plakat.jpg');
    $third = uploadContentImage($organisation, 'PLAKAT.jpg');
    $elsewhere = uploadContentImage(Organisation::factory()->create(), 'Plakat.jpg');

    expect([$first->path, $second->path, $third->path, $elsewhere->path])
        ->toBe(['plakat.jpg', 'plakat-1.jpg', 'plakat-2.jpg', 'plakat.jpg']);
});

it('rejects files that are not images or too large', function (Closure $file) {
    expect(fn () => app(AssetRepository::class)->upload(Organisation::factory()->create(), 'pages', $file()))
        ->toThrow(ValidationException::class);

    expect(Asset::query()->count())->toBe(0);
})->with([
    'pdf' => fn () => UploadedFile::fake()->create('flyer.pdf', 10, 'application/pdf'),
    'svg' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
    'text named jpg' => fn () => UploadedFile::fake()->createWithContent('foto.jpg', 'not an image'),
    'too large' => fn () => UploadedFile::fake()->image('riesig.jpg', 10, 10)->size(20000),
]);

it('validates alt, credits and the focus point through the container blueprint', function () {
    $assets = app(AssetRepository::class);
    $asset = uploadContentImage(Organisation::factory()->create());

    $asset = $assets->updateData($asset, ['alt' => 'Neu', 'focus' => '30-70-1.5']);

    expect($asset->refresh()->data())->toBe(['alt' => 'Neu', 'focus' => '30-70-1.5'])
        ->and($asset->presetSize('phone'))->not->toBeNull();

    try {
        $assets->updateData($asset, ['alt' => str_repeat('a', 501), 'credits' => ['x'], 'focus' => '120-0-1', 'other' => 'x']);
        $this->fail('Expected a validation error.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKeys(['alt', 'credits', 'focus']);
    }

    expect(fn () => $assets->updateData($asset, ['focus' => "30-70-1\n"]))->toThrow(ValidationException::class, 'Der Fokuspunkt hat das Format x-y-zoom');
});

it('replaces the file under the same path with a new version and new presets', function () {
    $assets = app(AssetRepository::class);
    $asset = uploadContentImage(Organisation::factory()->create(), data: ['alt' => 'Bleibt']);
    $version = $asset->refresh()->version;

    $replaced = $assets->replace($asset, UploadedFile::fake()->image('anderes.jpg', 800, 1600))->refresh();

    expect($replaced)
        ->path->toBe($asset->path)
        ->version->not->toBe($version)
        ->and($replaced->meta)->toMatchArray([
            'width' => 800,
            'height' => 1600,
            'data' => ['alt' => 'Bleibt'],
            'presets' => ['phone' => ['width' => 800, 'height' => 1600]],
        ])
        ->and(getimagesizefromstring(Storage::disk('media')->get($assets->storagePath($replaced)))[0])->toBe(800)
        ->and(getimagesizefromstring(Storage::disk('media')->get($assets->presetPath($replaced, 'phone')))[0])->toBe(800)
        ->and($assets->url($replaced))->toEndWith('?v='.$replaced->version);
});

it('drops the old presets on replace and ignores a warm job of an older version', function () {
    Queue::fake();
    $assets = app(AssetRepository::class);
    $asset = uploadContentImage(Organisation::factory()->create());
    $oldVersion = $asset->version;
    $assets->warm($asset->id, $oldVersion);

    $assets->replace($asset->refresh(), UploadedFile::fake()->image('neu.jpg', 2000, 500));
    Storage::disk('media')->assertMissing($assets->presetPath($asset, 'phone'));

    $assets->warm($asset->id, $oldVersion);
    expect($asset->refresh()->meta['presets'])->toBe([]);

    $assets->warm($asset->id, $asset->version);
    expect($asset->refresh()->presetSize('phone'))->toBe(['width' => 1200, 'height' => 300]);
});

it('only replaces with an image of the same type', function () {
    $asset = uploadContentImage(Organisation::factory()->create());

    expect(fn () => app(AssetRepository::class)->replace($asset, UploadedFile::fake()->image('neu.png', 100, 100)))
        ->toThrow(ValidationException::class);
});

it('deletes an unreferenced asset with its files', function () {
    $assets = app(AssetRepository::class);
    $organisation = Organisation::factory()->create();
    $asset = uploadContentImage($organisation);
    $other = uploadContentImage(Organisation::factory()->create());
    app(EntryRepository::class)->create($other->organisation, 'features', ['title' => 'Fremd', 'image' => $other->path]);
    uploadContentImage($organisation, 'logo.jpg');
    app(GlobalVariables::class)->save($organisation, 'branding', 'de', ['logo' => 'logo.jpg'], 0);

    $assets->delete($asset);

    expect(Asset::query()->whereKey($asset->id)->exists())->toBeFalse();
    Storage::disk('media')->assertMissing($assets->storagePath($asset));
    Storage::disk('media')->assertMissing($assets->presetPath($asset, 'phone'));
});

it('refuses to delete an asset used in entry data, a working copy or a revision', function (Closure $use) {
    $organisation = Organisation::factory()->create();
    $asset = uploadContentImage($organisation);
    uploadContentImage($organisation, 'anderes.jpg');

    $use($organisation, $asset->path);

    expect(fn () => app(AssetRepository::class)->delete($asset))->toThrow(AssetInUse::class)
        ->and(Asset::query()->whereKey($asset->id)->exists())->toBeTrue();
    Storage::disk('media')->assertExists(app(AssetRepository::class)->storagePath($asset));
})->with([
    'entry field' => function (Organisation $organisation, string $path) {
        app(EntryRepository::class)->create($organisation, 'features', ['title' => 'Bühne', 'image' => $path]);
    },
    'replicator set' => function (Organisation $organisation, string $path) {
        app(EntryRepository::class)->create($organisation, 'features', [
            'title' => 'Bühne',
            'blocks' => [['id' => 'b1', 'type' => 'banner', 'enabled' => true, 'image' => $path]],
        ]);
    },
    'deleted entry' => function (Organisation $organisation, string $path) {
        $entry = app(EntryRepository::class)->create($organisation, 'features', ['title' => 'Bühne', 'image' => $path]);
        app(EntryRepository::class)->delete($entry, $entry->version);
    },
    'working copy' => function (Organisation $organisation, string $path) {
        $entry = app(EntryRepository::class)->create($organisation, 'features', ['title' => 'Bühne', 'image' => 'anderes.jpg'], published: true);
        app(EntryRevisions::class)->save($entry, ['title' => 'Bühne', 'image' => $path], $entry->version);
    },
    'revision' => function (Organisation $organisation, string $path) {
        $revisions = app(EntryRevisions::class);
        $entry = app(EntryRepository::class)->create($organisation, 'features', ['title' => 'Bühne', 'image' => $path], published: true);
        $revisions->createRevision($entry, $entry->version);
        $entry = $revisions->save($entry, ['title' => 'Bühne', 'image' => 'anderes.jpg'], $entry->version);
        $revisions->publish($entry, $entry->version);
    },
    'global set' => function (Organisation $organisation, string $path) {
        app(GlobalVariables::class)->save($organisation, 'branding', 'de', ['logo' => $path], 0);
    },
    'row of a set removed from the blueprint' => function (Organisation $organisation, string $path) {
        Entry::factory()->for($organisation)->create(['collection' => 'features', 'blueprint' => 'feature', 'data' => [
            'title' => 'Alt',
            'blocks' => [['id' => 'g1', 'type' => 'gallery', 'enabled' => true, 'images' => [$path]]],
        ]]);
    },
    'field removed from the blueprint' => function (Organisation $organisation, string $path) {
        Entry::factory()->for($organisation)->create(['collection' => 'features', 'blueprint' => 'feature', 'data' => ['title' => 'Alt', 'hero' => $path]]);
    },
    'old revision' => function (Organisation $organisation, string $path) {
        $entry = Entry::factory()->for($organisation)->create(['collection' => 'features', 'blueprint' => 'feature', 'data' => ['title' => 'Neu']]);
        Revision::factory()->of($entry, ['title' => 'Alt', 'image' => $path])->create();
    },
]);

it('ignores references of other organisations', function () {
    $organisation = Organisation::factory()->create();
    $asset = uploadContentImage($organisation);
    $other = Organisation::factory()->create();
    $entry = Entry::factory()->for($other)->create(['collection' => 'features', 'blueprint' => 'feature', 'data' => ['image' => $asset->path]]);
    Revision::factory()->of($entry)->create();
    GlobalSetVariables::factory()->for($other)->create(['handle' => 'branding', 'data' => ['logo' => $asset->path]]);

    expect(app(AssetReferences::class)->isReferenced($asset))->toBeFalse();
});

it('checks references with the same few queries however many entries there are', function () {
    $organisation = Organisation::factory()->create();
    $asset = uploadContentImage($organisation);
    $queries = function () use ($asset): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(AssetReferences::class)->isReferenced($asset);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    Entry::factory()->for($organisation)->create(['collection' => 'features', 'blueprint' => 'feature']);
    $few = $queries();
    Entry::factory()->for($organisation)->count(6)->create(['collection' => 'features', 'blueprint' => 'feature']);

    expect($queries())->toBe($few)->toBeLessThanOrEqual(3);
});

it('locks the chosen assets while content is saved and the asset while it is deleted', function () {
    $organisation = Organisation::factory()->create();
    $used = uploadContentImage($organisation, 'titel.jpg');
    $unused = uploadContentImage($organisation, 'frei.jpg');
    $queries = function (Closure $callback): Collection {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        DB::disableQueryLog();

        return collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_contains($query, '"assets_meta"'));
    };

    $saving = $queries(fn () => app(EntryRepository::class)->create($organisation, 'features', ['title' => 'Bühne', 'image' => $used->path]));
    $deleting = $queries(fn () => app(AssetRepository::class)->delete($unused));

    expect($saving->contains(fn (string $query): bool => str_ends_with($query, 'for share')))->toBeTrue()
        ->and($deleting->contains(fn (string $query): bool => str_ends_with($query, 'for update')))->toBeTrue();
});
