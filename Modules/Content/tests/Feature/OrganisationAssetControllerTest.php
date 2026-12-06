<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Content\Assets\AssetRepository;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Models\Asset;
use Modules\Content\Tests\Support\ContentFixtures;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    config(['media-library.disk_name' => 'media']);
    ContentFixtures::useFixtureDefinitions();
    Storage::fake('media');
});

function assetMember(OrganisationRole $role): array
{
    $user = User::factory()->create();

    return [$user, Organisation::factory()->withMember($user, $role)->create()];
}

function storedAsset(Organisation $organisation, string $name = 'buehne.jpg', array $data = []): Asset
{
    return app(AssetRepository::class)->upload($organisation, 'pages', UploadedFile::fake()->image($name, 600, 400), $data);
}

it('uploads an image', function () {
    [$user, $organisation] = assetMember(OrganisationRole::Author);
    actingAs($user);

    $response = postJson(route('organisations.assets.store', [$organisation, 'pages']), [
        'file' => UploadedFile::fake()->image('Sommerfest.jpg', 600, 400),
        'alt' => 'Gäste im Park',
    ])->assertCreated();

    $asset = Asset::query()->sole();

    $response->assertJson([
        'id' => $asset->id,
        'reference' => 'pages::sommerfest.jpg',
        'path' => 'sommerfest.jpg',
        'width' => 600,
        'height' => 400,
        'alt' => 'Gäste im Park',
        'credits' => null,
        'version' => $asset->version,
    ]);
    expect($response->json('url'))->toEndWith("organisations/{$organisation->id}/pages/sommerfest.jpg?v={$asset->version}")
        ->and($asset->organisation_id)->toBe($organisation->id);
});

it('lists and searches the assets of the organisation only', function () {
    [$user, $organisation] = assetMember(OrganisationRole::Viewer);
    storedAsset($organisation, 'rathaus.jpg', ['alt' => 'Das Alte Rathaus']);
    storedAsset($organisation, 'schloss.jpg', ['alt' => 'Grafschafter Schloss']);
    storedAsset(Organisation::factory()->create(), 'rathaus.jpg', ['alt' => 'Fremdes Rathaus']);
    actingAs($user);

    getJson(route('organisations.assets.index', [$organisation, 'pages']))
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.path', 'schloss.jpg')
        ->assertJsonPath('data.1.path', 'rathaus.jpg');

    getJson(route('organisations.assets.index', [$organisation, 'pages', 'search' => 'schafter']))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.alt', 'Grafschafter Schloss');

    getJson(route('organisations.assets.index', [$organisation, 'pages', 'search' => 'RATHAUS']))
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.alt', 'Das Alte Rathaus');

    getJson(route('organisations.assets.index', [$organisation, 'unknown']))->assertNotFound();
});

it('describes and replaces an image', function () {
    [$user, $organisation] = assetMember(OrganisationRole::Author);
    $asset = storedAsset($organisation);
    actingAs($user);

    putJson(route('organisations.assets.update', [$organisation, 'pages', $asset->id]), ['alt' => 'Bühne', 'credits' => 'Foto: Stadt', 'focus' => '40-60-1'])
        ->assertOk()
        ->assertJson(['alt' => 'Bühne', 'credits' => 'Foto: Stadt', 'focus' => '40-60-1']);

    putJson(route('organisations.assets.update', [$organisation, 'pages', $asset->id]), ['focus' => 'mitte'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('focus');

    $response = postJson(route('organisations.assets.replace', [$organisation, 'pages', $asset->id]), [
        'file' => UploadedFile::fake()->image('neu.jpg', 300, 300),
    ])->assertOk()->assertJson(['path' => $asset->path, 'width' => 300, 'alt' => 'Bühne']);

    expect($response->json('version'))->not->toBe($asset->version);
});

it('deletes an unused image and refuses a used one', function () {
    [$user, $organisation] = assetMember(OrganisationRole::Editor);
    $unused = storedAsset($organisation, 'alt.jpg');
    $used = storedAsset($organisation, 'titel.jpg');
    app(EntryRepository::class)->create($organisation, 'features', ['title' => 'Titel', 'image' => $used->path]);
    actingAs($user);

    delete(route('organisations.assets.destroy', [$organisation, 'pages', $unused->id]))->assertNoContent();
    delete(route('organisations.assets.destroy', [$organisation, 'pages', $used->id]), [], ['Accept' => 'application/json'])
        ->assertConflict()
        ->assertJsonPath('code', 'asset_in_use');

    expect(Asset::query()->pluck('path')->all())->toBe(['titel.jpg']);
});

it('rejects uploads that are not images or too large', function (Closure $file) {
    [$user, $organisation] = assetMember(OrganisationRole::Author);
    actingAs($user);

    postJson(route('organisations.assets.store', [$organisation, 'pages']), ['file' => $file()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(Asset::query()->count())->toBe(0);
})->with([
    'pdf' => fn () => UploadedFile::fake()->create('flyer.pdf', 10, 'application/pdf'),
    'svg' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
    'too large' => fn () => UploadedFile::fake()->image('riesig.jpg', 10, 10)->size(20000),
]);

it('allows each role what it may do with assets', function (?OrganisationRole $role, array $statuses) {
    $user = User::factory()->create();
    $organisation = $role === null
        ? Organisation::factory()->create()
        : Organisation::factory()->withMember($user, $role)->create();
    $asset = storedAsset($organisation);
    actingAs($user);

    $actual = [
        'index' => getJson(route('organisations.assets.index', [$organisation, 'pages']))->status(),
        'store' => postJson(route('organisations.assets.store', [$organisation, 'pages']), ['file' => UploadedFile::fake()->image('neu.jpg', 20, 20)])->status(),
        'update' => putJson(route('organisations.assets.update', [$organisation, 'pages', $asset->id]), ['alt' => 'Neu'])->status(),
        'replace' => postJson(route('organisations.assets.replace', [$organisation, 'pages', $asset->id]), ['file' => UploadedFile::fake()->image('neu.jpg', 20, 20)])->status(),
        'destroy' => delete(route('organisations.assets.destroy', [$organisation, 'pages', $asset->id]), [], ['Accept' => 'application/json'])->status(),
    ];

    expect($actual)->toBe($statuses);
})->with([
    'owner' => [OrganisationRole::Owner, ['index' => 200, 'store' => 201, 'update' => 200, 'replace' => 200, 'destroy' => 204]],
    'editor' => [OrganisationRole::Editor, ['index' => 200, 'store' => 201, 'update' => 200, 'replace' => 200, 'destroy' => 204]],
    'author' => [OrganisationRole::Author, ['index' => 200, 'store' => 201, 'update' => 200, 'replace' => 200, 'destroy' => 403]],
    'viewer' => [OrganisationRole::Viewer, ['index' => 200, 'store' => 403, 'update' => 403, 'replace' => 403, 'destroy' => 403]],
    'non-member' => [null, ['index' => 403, 'store' => 403, 'update' => 403, 'replace' => 403, 'destroy' => 403]],
]);

it('treats an asset of another organisation as missing', function () {
    [$user, $organisation] = assetMember(OrganisationRole::Owner);
    $foreign = storedAsset(Organisation::factory()->withMember($user, OrganisationRole::Owner)->create());
    actingAs($user);

    putJson(route('organisations.assets.update', [$organisation, 'pages', $foreign->id]), ['alt' => 'Neu'])->assertNotFound();
    postJson(route('organisations.assets.replace', [$organisation, 'pages', $foreign->id]), ['file' => UploadedFile::fake()->image('neu.jpg', 20, 20)])->assertNotFound();
    delete(route('organisations.assets.destroy', [$organisation, 'pages', $foreign->id]), [], ['Accept' => 'application/json'])->assertNotFound();

    expect($foreign->refresh()->data())->toBe([]);
});

it('sends guests to the login', function () {
    $organisation = Organisation::factory()->create();

    post(route('organisations.assets.store', [$organisation, 'pages']))->assertRedirect(route('login'));
});
