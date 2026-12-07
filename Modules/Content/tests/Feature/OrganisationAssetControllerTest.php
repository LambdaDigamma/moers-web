<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Content\Assets\AssetRepository;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Models\Asset;
use Modules\Content\Tests\Support\ContentFixtures;
use Modules\Content\Tests\Support\FailingDisk;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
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
    [$user, $organisation] = assetMember(OrganisationRole::Editor);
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

it('opens shared image metadata as a scoped modal with a direct-visit fallback', function () {
    [$user, $organisation] = assetMember(OrganisationRole::Author);
    $asset = storedAsset($organisation, data: ['alt' => 'Bühne', 'focus' => '25-75-1']);
    $foreign = storedAsset(Organisation::factory()->create());
    actingAs($user);

    get(route('organisations.assets.edit', [$organisation, 'pages', $asset->id]))
        ->assertSuccessful()
        ->assertModal('organisations/assets/edit', route('organisations.pages.index', $organisation, false))
        ->assertInertia(fn (Assert $page) => $page
            ->where('asset.id', $asset->id)
            ->where('asset.alt', 'Bühne')
            ->where('asset.focus', '25-75-1')
            ->where('organisation', $organisation->slug)
            ->where('container', 'pages'));

    get(route('organisations.assets.edit', [$organisation, 'pages', $foreign->id]))->assertNotFound();
    get(route('organisations.assets.edit', [$organisation, 'unknown', $asset->id]))->assertNotFound();
});

it('keeps nothing of an upload the storage does not take', function (bool $throws) {
    [$user, $organisation] = assetMember(OrganisationRole::Author);
    $working = Storage::disk('media');
    FailingDisk::in('media', $throws);
    actingAs($user);

    postJson(route('organisations.assets.store', [$organisation, 'pages']), ['file' => UploadedFile::fake()->image('Festival Banner.png', 600, 400)])
        ->assertServiceUnavailable()
        ->assertExactJson([
            'message' => 'Das Bild konnte gerade nicht gespeichert werden. Versuche es in ein paar Minuten noch einmal.',
            'code' => 'asset_storage_unavailable',
        ]);

    expect(Asset::query()->exists())->toBeFalse();

    Storage::set('media', $working);

    postJson(route('organisations.assets.store', [$organisation, 'pages']), ['file' => UploadedFile::fake()->image('Festival Banner.png', 600, 400)])
        ->assertCreated()
        ->assertJsonPath('path', 'festival-banner.png');
})->with(['a disk that returns false' => false, 'a disk that throws' => true]);

it('leaves an image as it was when the storage does not take its replacement', function () {
    [$user, $organisation] = assetMember(OrganisationRole::Editor);
    $asset = storedAsset($organisation);
    $original = Storage::disk('media')->get(app(AssetRepository::class)->storagePath($asset));
    FailingDisk::in('media', throws: true);
    actingAs($user);

    postJson(route('organisations.assets.replace', [$organisation, 'pages', $asset->id]), ['file' => UploadedFile::fake()->image('neu.jpg', 300, 300)])
        ->assertServiceUnavailable()
        ->assertJsonPath('code', 'asset_storage_unavailable');

    $unchanged = $asset->fresh();
    expect($unchanged->version)->toBe($asset->version)
        ->and($unchanged->meta['width'])->toBe(600)
        ->and(Storage::disk('media')->get(app(AssetRepository::class)->storagePath($asset)))->toBe($original);
});

it('deletes an unused image and refuses a used one', function () {
    [$user, $organisation] = assetMember(OrganisationRole::Editor);
    $unused = storedAsset($organisation, 'alt.jpg');
    $used = storedAsset($organisation, 'titel.jpg');
    app(EntryRepository::class)->create($organisation, 'features', ['title' => 'Titel', 'image' => $used->path]);
    actingAs($user);

    delete(route('organisations.assets.destroy', [$organisation, 'pages', $unused->id]))->assertNoContent();
    deleteJson(route('organisations.assets.destroy', [$organisation, 'pages', $used->id]))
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

/**
 * Sends one asset request as the role (null: a user who is not a member).
 */
function sendAssetRequest(?OrganisationRole $role, string $action): TestResponse
{
    $user = User::factory()->create();
    $organisation = $role === null
        ? Organisation::factory()->create()
        : Organisation::factory()->withMember($user, $role)->create();
    $asset = storedAsset($organisation);
    actingAs($user);

    return match ($action) {
        'index' => getJson(route('organisations.assets.index', [$organisation, 'pages'])),
        'edit' => get(route('organisations.assets.edit', [$organisation, 'pages', $asset->id])),
        'store' => postJson(route('organisations.assets.store', [$organisation, 'pages']), ['file' => UploadedFile::fake()->image('neu.jpg', 20, 20)]),
        'update' => putJson(route('organisations.assets.update', [$organisation, 'pages', $asset->id]), ['alt' => 'Neu']),
        'replace' => postJson(route('organisations.assets.replace', [$organisation, 'pages', $asset->id]), ['file' => UploadedFile::fake()->image('neu.jpg', 20, 20)]),
        'destroy' => deleteJson(route('organisations.assets.destroy', [$organisation, 'pages', $asset->id])),
    };
}

it('lets a role do what its abilities allow', function (OrganisationRole $role, string $action) {
    sendAssetRequest($role, $action)->assertSuccessful();
})->with([
    'viewer lists' => [OrganisationRole::Viewer, 'index'],
    'author lists' => [OrganisationRole::Author, 'index'],
    'author uploads' => [OrganisationRole::Author, 'store'],
    'author edits metadata' => [OrganisationRole::Author, 'edit'],
    'author describes' => [OrganisationRole::Author, 'update'],
    'editor replaces' => [OrganisationRole::Editor, 'replace'],
    'editor deletes' => [OrganisationRole::Editor, 'destroy'],
    'owner uploads' => [OrganisationRole::Owner, 'store'],
    'owner replaces' => [OrganisationRole::Owner, 'replace'],
    'owner deletes' => [OrganisationRole::Owner, 'destroy'],
]);

it('forbids what a role or a non-member may not do', function (?OrganisationRole $role, string $action) {
    sendAssetRequest($role, $action)->assertForbidden();

    expect(Asset::query()->sole())
        ->path->toBe('buehne.jpg')
        ->and(Asset::query()->sole()->data())->toBe([]);
})->with([
    'viewer uploads' => [OrganisationRole::Viewer, 'store'],
    'viewer describes' => [OrganisationRole::Viewer, 'update'],
    'viewer edits metadata' => [OrganisationRole::Viewer, 'edit'],
    'viewer replaces' => [OrganisationRole::Viewer, 'replace'],
    'viewer deletes' => [OrganisationRole::Viewer, 'destroy'],
    'author replaces a published image' => [OrganisationRole::Author, 'replace'],
    'author deletes' => [OrganisationRole::Author, 'destroy'],
    'non-member lists' => [null, 'index'],
    'non-member uploads' => [null, 'store'],
    'non-member describes' => [null, 'update'],
    'non-member edits metadata' => [null, 'edit'],
    'non-member replaces' => [null, 'replace'],
    'non-member deletes' => [null, 'destroy'],
]);

it('treats an asset of another organisation as missing', function () {
    [$user, $organisation] = assetMember(OrganisationRole::Owner);
    $foreign = storedAsset(Organisation::factory()->withMember($user, OrganisationRole::Owner)->create());
    actingAs($user);

    putJson(route('organisations.assets.update', [$organisation, 'pages', $foreign->id]), ['alt' => 'Neu'])->assertNotFound();
    postJson(route('organisations.assets.replace', [$organisation, 'pages', $foreign->id]), ['file' => UploadedFile::fake()->image('neu.jpg', 20, 20)])->assertNotFound();
    deleteJson(route('organisations.assets.destroy', [$organisation, 'pages', $foreign->id]))->assertNotFound();

    expect($foreign->refresh()->data())->toBe([]);
});

it('sends guests to the login', function () {
    $organisation = Organisation::factory()->create();

    post(route('organisations.assets.store', [$organisation, 'pages']))->assertRedirect(route('login'));
});
