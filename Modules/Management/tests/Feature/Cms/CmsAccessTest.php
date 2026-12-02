<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Enums\OrganisationAbility;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('redirects guests to the login', function () {
    $organisation = Organisation::factory()->create();

    get(route('cms.index'))->assertRedirect(route('login'));
    get(route('cms.dashboard', $organisation))->assertRedirect(route('login'));
});

it('forbids the dashboard to users who are not members', function () {
    $organisation = Organisation::factory()->withOwner(User::factory()->create())->create();

    actingAs(User::factory()->create());

    get(route('cms.dashboard', $organisation))->assertForbidden();
});

it('returns 404 for an unknown organisation', function () {
    actingAs(User::factory()->create());

    get('/cms/does-not-exist')->assertNotFound();
});

it('shows the dashboard to every member with their role and abilities', function (OrganisationRole $role) {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->withMember($user, $role)->create(['name' => 'Moers Kultur']);

    actingAs($user);

    get(route('cms.dashboard', $organisation))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('cms/dashboard')
            ->where('memberCount', 1)
            ->where('cms.organisation.slug', $organisation->slug)
            ->where('cms.organisation.name', 'Moers Kultur')
            ->where('cms.role.value', $role->value)
            ->where('cms.role.label', $role->label())
            ->where('cms.abilities', array_map(fn (OrganisationAbility $ability) => $ability->value, $role->abilities()))
            ->where('cms.isPlatformAdmin', false));
})->with(OrganisationRole::cases());

it('offers only the user\'s own organisations in the switcher', function () {
    $user = User::factory()->create();
    $first = Organisation::factory()->withOwner($user)->create(['name' => 'A Verein']);
    $second = Organisation::factory()->withMember($user, OrganisationRole::Author)->create(['name' => 'B Verein']);
    Organisation::factory()->create(['name' => 'C Fremd']);

    actingAs($user);

    get(route('cms.dashboard', $first))
        ->assertInertia(fn (Assert $page) => $page
            ->has('cms.organisations', 2)
            ->where('cms.organisations.0.slug', $first->slug)
            ->where('cms.organisations.0.role', 'owner')
            ->where('cms.organisations.1.slug', $second->slug)
            ->where('cms.organisations.1.roleLabel', OrganisationRole::Author->label())
            ->missing('cms.organisations.2'));
});

it('lets platform admins open any organisation and switch between all of them', function () {
    $admin = User::factory()->admin()->create();
    $organisation = Organisation::factory()->create();
    Organisation::factory()->count(2)->create();
    $organisationsWithFestivalAndCity = 3 + 2;

    actingAs($admin);

    get(route('cms.dashboard', $organisation))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cms.role', null)
            ->where('cms.isPlatformAdmin', true)
            ->where('cms.abilities', array_map(fn (OrganisationAbility $ability) => $ability->value, OrganisationAbility::cases()))
            ->has('cms.organisations', $organisationsWithFestivalAndCity)
            ->has('cms.organisations.0', fn (Assert $item) => $item->hasAll(['id', 'name', 'slug', 'role', 'roleLabel'])));
});

it('does not share the cms context outside the cms', function () {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->withOwner($user)->create();

    actingAs($user);

    get(route('organisations.show', $organisation))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->missing('cms'));
});

it('redirects the cms entry into the only organisation', function () {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->withMember($user, OrganisationRole::Viewer)->create();

    actingAs($user);

    get(route('cms.index'))->assertRedirect(route('cms.dashboard', $organisation));
});

it('lists the organisations at the cms entry when there are several', function () {
    $user = User::factory()->create();
    Organisation::factory()->withOwner($user)->create(['name' => 'Alpha']);
    Organisation::factory()->withMember($user, OrganisationRole::Editor)->create(['name' => 'Beta']);

    actingAs($user);

    get(route('cms.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('cms/index')
            ->has('organisations', 2)
            ->where('organisations.0.name', 'Alpha')
            ->where('organisations.1.role', 'editor'));
});

it('shows an empty cms entry to users without memberships', function () {
    Organisation::factory()->create();

    actingAs(User::factory()->create());

    get(route('cms.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('cms/index')
            ->has('organisations', 0));
});
