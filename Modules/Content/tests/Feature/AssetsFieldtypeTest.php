<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Content\Assets\AssetRepository;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Models\Asset;
use Modules\Content\Tests\Support\ContentFixtures;
use Modules\Management\Models\Organisation;

beforeEach(function () {
    config(['media-library.disk_name' => 'media']);
    ContentFixtures::useFixtureDefinitions();
    Storage::fake('media');
});

function fieldtypeAsset(Organisation $organisation, string $name, array $data = []): Asset
{
    return app(AssetRepository::class)->upload($organisation, 'pages', UploadedFile::fake()->image($name, 1600, 1000), $data);
}

/**
 * @return array<string, array<string, mixed>>
 */
function assetFields(): array
{
    return ContentFixtures::fields([
        ['handle' => 'hero', 'field' => ['type' => 'assets', 'container' => 'pages', 'max_files' => 1]],
        ['handle' => 'gallery', 'field' => ['type' => 'assets', 'container' => 'pages', 'max_files' => 3]],
    ])->fields;
}

it('stores one path or a list of paths of the organisation', function () {
    $organisation = Organisation::factory()->create();
    fieldtypeAsset($organisation, 'a.jpg');
    fieldtypeAsset($organisation, 'b.jpg');

    $processed = app(FieldPipeline::class)->process(['hero' => ['a.jpg'], 'gallery' => ['b.jpg', 'a.jpg']], assetFields(), ContentFixtures::context($organisation));

    expect($processed)->toBe(['hero' => 'a.jpg', 'gallery' => ['b.jpg', 'a.jpg']]);
});

it('rejects missing paths, paths of another organisation and too many files', function (array $values, string $error) {
    $organisation = Organisation::factory()->create();
    fieldtypeAsset($organisation, 'a.jpg');
    fieldtypeAsset($organisation, 'b.jpg');
    fieldtypeAsset(Organisation::factory()->create(), 'fremd.jpg');

    expect(fn () => app(FieldPipeline::class)->process($values, assetFields(), ContentFixtures::context($organisation)))
        ->toThrow(ValidationException::class, $error);
})->with([
    'missing' => [['hero' => 'fehlt.jpg'], 'Wähle Bilder dieser Organisation.'],
    'other organisation' => [['hero' => 'fremd.jpg'], 'Wähle Bilder dieser Organisation.'],
    'path traversal' => [['hero' => '../1/pages/a.jpg'], 'Wähle Bilder über ihren Pfad.'],
    'trailing newline' => [['hero' => "a.jpg\n"], 'Wähle Bilder über ihren Pfad.'],
    'two for one' => [['hero' => ['a.jpg', 'b.jpg']], 'Wähle ein Bild.'],
    'duplicates' => [['gallery' => ['a.jpg', 'a.jpg']], 'Wähle jedes Bild nur einmal.'],
]);

it('delivers the phone preset with size, alt and credits', function () {
    $organisation = Organisation::factory()->create();
    $asset = fieldtypeAsset($organisation, 'a.jpg', ['alt' => 'Markt', 'credits' => 'Foto: Stadt'])->refresh();
    $assets = app(AssetRepository::class);

    $delivered = app(FieldPipeline::class)->deliver(['hero' => 'a.jpg', 'gallery' => ['a.jpg', 'geloescht.jpg']], assetFields(), ContentFixtures::context($organisation));
    $expected = [
        'url' => Storage::disk('media')->url($assets->presetPath($asset, 'phone')).'?v='.$asset->version,
        'width' => 1200,
        'height' => 750,
        'alt' => 'Markt',
        'credits' => 'Foto: Stadt',
    ];

    expect($delivered)->toBe(['hero' => $expected, 'gallery' => [$expected]]);
});

it('delivers nothing for an asset of another organisation', function () {
    fieldtypeAsset(Organisation::factory()->create(), 'a.jpg');

    expect(app(FieldPipeline::class)->deliver(['hero' => 'a.jpg'], assetFields(), ContentFixtures::context(Organisation::factory()->create())))
        ->toBe(['hero' => null]);
});

it('refers to assets by container and path and gives the picker their data', function () {
    $organisation = Organisation::factory()->create();
    $asset = fieldtypeAsset($organisation, 'a.jpg', ['alt' => 'Markt']);
    $pipeline = app(FieldPipeline::class);
    $context = ContentFixtures::context($organisation);

    expect($pipeline->references(['hero' => 'a.jpg', 'gallery' => ['b.jpg']], assetFields(), $context))
        ->toEqualCanonicalizing(['pages::a.jpg', 'pages::b.jpg'])
        ->and($pipeline->metadata(['hero' => 'a.jpg'], assetFields(), $context)['hero']['meta'])
        ->container->toBe('pages')
        ->assets->toHaveCount(1)
        ->assets->{0}->toMatchArray(['id' => $asset->id, 'reference' => 'pages::a.jpg', 'alt' => 'Markt']);
});

it('stores nothing for an empty image and requires one when the field is required', function (mixed $empty) {
    $organisation = Organisation::factory()->create();
    $pipeline = app(FieldPipeline::class);
    $required = ContentFixtures::fields([['handle' => 'hero', 'field' => ['type' => 'assets', 'container' => 'pages', 'max_files' => 1, 'required' => true]]])->fields;

    expect($pipeline->process(['hero' => $empty, 'gallery' => $empty], assetFields(), ContentFixtures::context($organisation)))->toBe([])
        ->and(fn () => $pipeline->process(['hero' => $empty], $required, ContentFixtures::context($organisation)))
        ->toThrow(ValidationException::class, 'Dieses Feld ist ein Pflichtfeld.');
})->with([
    'empty list' => [[]],
    'null' => [null],
    'empty string' => [''],
]);
