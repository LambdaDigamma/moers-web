<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->organisation = Organisation::factory()->withOwner($this->owner)->create([
        'name' => 'Moers Kultur',
        'slug' => 'moers-kultur',
        'email' => 'alt@example.com',
    ]);
});

function validSettings(array $overrides = []): array
{
    return [
        'name' => 'Moers Kultur e. V.',
        'description' => 'Kultur für Moers.',
        'email' => 'info@moers-kultur.example',
        'phone' => '+49 2841 123456',
        'website_url' => 'https://moers-kultur.example',
        'street' => 'Kastell 5',
        'postcode' => '47441',
        'city' => 'Moers',
        ...$overrides,
    ];
}

it('shows the settings to owners', function () {
    actingAs($this->owner);

    get(route('organisations.settings.edit', $this->organisation))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organisations/settings')
            ->where('settings.name', 'Moers Kultur')
            ->where('settings.slug', 'moers-kultur')
            ->where('settings.email', 'alt@example.com'));
});

it('forbids the settings to members without ManageSettings', function (OrganisationRole $role) {
    $member = User::factory()->create();
    $this->organisation->users()->attach($member, ['role' => $role->value]);

    actingAs($member);

    get(route('organisations.settings.edit', $this->organisation))->assertForbidden();
    put(route('organisations.settings.update', $this->organisation), validSettings())->assertForbidden();

    expect($this->organisation->fresh()->name)->toBe('Moers Kultur');
})->with([OrganisationRole::Editor, OrganisationRole::Author, OrganisationRole::Viewer]);

it('updates the settings but never the slug', function () {
    actingAs($this->owner);

    put(route('organisations.settings.update', $this->organisation), validSettings(['slug' => 'anders']))
        ->assertRedirect(route('organisations.settings.edit', $this->organisation))
        ->assertInertiaFlash('success', 'Die Einstellungen wurden gespeichert.');

    $organisation = $this->organisation->fresh();

    expect($organisation->name)->toBe('Moers Kultur e. V.')
        ->and($organisation->slug)->toBe('moers-kultur')
        ->and($organisation->description)->toBe('Kultur für Moers.')
        ->and($organisation->email)->toBe('info@moers-kultur.example')
        ->and($organisation->phone)->toBe('+49 2841 123456')
        ->and($organisation->website_url)->toBe('https://moers-kultur.example')
        ->and($organisation->street)->toBe('Kastell 5')
        ->and($organisation->postcode)->toBe('47441')
        ->and($organisation->city)->toBe('Moers');
});

it('stores an emptied description and clears optional fields', function () {
    actingAs($this->owner);

    put(route('organisations.settings.update', $this->organisation), [
        'name' => 'Moers Kultur',
        'description' => '',
        'email' => '',
    ])->assertSessionHasNoErrors();

    $organisation = $this->organisation->fresh();

    expect($organisation->description)->toBe('')
        ->and($organisation->email)->toBeNull();
});

it('validates the settings with german messages', function (array $overrides, string $field, string $message) {
    actingAs($this->owner);

    from(route('organisations.settings.edit', $this->organisation))
        ->put(route('organisations.settings.update', $this->organisation), validSettings($overrides))
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'missing name' => [['name' => ''], 'name', 'Bitte gib einen Namen für die Organisation an.'],
    'short name' => [['name' => 'M'], 'name', 'Der Name muss mindestens 2 Zeichen lang sein.'],
    'invalid email' => [['email' => 'keine-adresse'], 'email', 'Bitte gib eine gültige E-Mail-Adresse an.'],
    'invalid phone' => [['phone' => 'ruf an'], 'phone', 'Bitte gib eine gültige Telefonnummer an.'],
    'invalid website' => [['website_url' => 'ftp://example.com'], 'website_url', 'Bitte gib eine gültige Website-URL mit http oder https an.'],
    'long postcode' => [['postcode' => str_repeat('1', 21)], 'postcode', 'Die Postleitzahl darf höchstens 20 Zeichen lang sein.'],
]);

it('replaces and removes the organisation logo', function () {
    Storage::fake('media');
    actingAs($this->owner);

    post(route('organisations.settings.update', $this->organisation), [...validSettings(), '_method' => 'put', 'logo' => UploadedFile::fake()->image('alt.png')]);
    post(route('organisations.settings.update', $this->organisation), [...validSettings(), '_method' => 'put', 'logo' => UploadedFile::fake()->image('neu.png')])
        ->assertSessionHasNoErrors();

    expect($this->organisation->fresh()->getMedia(Organisation::LOGO_COLLECTION)->pluck('file_name')->all())->toBe(['neu.png']);

    get(route('organisations.settings.edit', $this->organisation))
        ->assertInertia(fn (Assert $page) => $page->where('settings.logo_url', fn (string $url) => str_ends_with($url, 'neu.png')));

    put(route('organisations.settings.update', $this->organisation), validSettings(['remove_logo' => true]));

    expect($this->organisation->fresh()->logo_path)->toBeNull();
});

it('accepts only pictures as the logo', function () {
    actingAs($this->owner);

    post(route('organisations.settings.update', $this->organisation), [...validSettings(), '_method' => 'put', 'logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors(['logo' => 'Das Logo muss ein Bild sein.']);
});

it('sends the old organisation edit page to the settings tab', function () {
    actingAs($this->owner);

    get(route('organisations.edit', $this->organisation))
        ->assertRedirect(route('organisations.settings.edit', $this->organisation));
});
