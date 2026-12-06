<?php

use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Enums\OrganisationAbility;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

$membersOnlyTabs = [
    'members' => 'organisations.members.index',
    'settings' => 'organisations.settings.edit',
    'feeds' => 'organisations.feeds.index',
    'news tab' => 'organisations.news-tab.index',
    'new post' => 'organisations.posts.create',
];

it('shows the public tabs to guests, without a role or abilities', function (string $route) {
    $organisation = Organisation::factory()->create(['name' => 'Moers Kultur']);

    get(route($route, $organisation))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('organisationAccess.organisation.slug', $organisation->slug)
            ->where('organisationAccess.organisation.name', 'Moers Kultur')
            ->where('organisationAccess.role', null)
            ->where('organisationAccess.abilities', [])
            ->where('organisationAccess.isPlatformAdmin', false));
})->with([
    'overview' => 'organisations.show',
    'events' => 'organisations.events.index',
    'posts' => 'organisations.posts.index',
]);

it('sends guests to the login for the members-only tabs', function (string $route) {
    get(route($route, Organisation::factory()->create()))->assertRedirect(route('login'));
})->with($membersOnlyTabs);

it('forbids the members-only tabs to users who are not members', function (string $route) {
    $organisation = Organisation::factory()->withOwner(User::factory()->create())->create();

    actingAs(User::factory()->create());

    get(route($route, $organisation))->assertForbidden();
})->with($membersOnlyTabs);

it('returns 404 for an unknown organisation', function () {
    get('/organisations/does-not-exist')->assertNotFound();

    actingAs(User::factory()->admin()->create());

    get('/organisations/does-not-exist/feeds')->assertNotFound();
});

it('shares every member\'s role and abilities on the organisation\'s pages', function (OrganisationRole $role) {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->withMember($user, $role)->create();

    actingAs($user);

    get(route('organisations.show', $organisation))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organisations/show-organisation')
            ->where('organisationAccess.role.value', $role->value)
            ->where('organisationAccess.role.label', $role->label())
            ->where('organisationAccess.abilities', array_map(fn (OrganisationAbility $ability) => $ability->value, $role->abilities()))
            ->where('organisationAccess.isPlatformAdmin', false));
})->with(OrganisationRole::cases());

it('gives platform admins every ability in any organisation', function () {
    $organisation = Organisation::factory()->create();

    actingAs(User::factory()->admin()->create());

    get(route('organisations.feeds.index', $organisation))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('organisationAccess.role', null)
            ->where('organisationAccess.isPlatformAdmin', true)
            ->where('organisationAccess.abilities', array_map(fn (OrganisationAbility $ability) => $ability->value, OrganisationAbility::cases())));
});

it('shares organisation access only on organisation pages', function () {
    $user = User::factory()->create();
    Organisation::factory()->withOwner($user)->create();

    actingAs($user);

    get(route('organisations.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->missing('organisationAccess'));
});

it('hides an unlisted organisation from everyone but its members', function (string $route) {
    $city = Organisation::city();
    $member = User::factory()->create();
    $city->users()->attach($member, ['role' => OrganisationRole::Viewer->value]);

    get(route($route, $city))->assertNotFound();

    actingAs(User::factory()->create());
    get(route($route, $city))->assertNotFound();

    actingAs($member);
    get(route($route, $city))->assertSuccessful();

    actingAs(User::factory()->admin()->create());
    get(route($route, $city))->assertSuccessful();
})->with([
    'overview' => 'organisations.show',
    'events' => 'organisations.events.index',
    'posts' => 'organisations.posts.index',
]);

it('leads old CMS links to the organisation pages', function (string $old, string $new) {
    get($old)->assertRedirect($new);
})->with([
    'entry' => ['/cms', '/organisations'],
    'dashboard' => ['/cms/moers-kultur', '/organisations/moers-kultur'],
    'posts' => ['/cms/moers-kultur/posts', '/organisations/moers-kultur/posts'],
    'post editor' => ['/cms/moers-kultur/posts/5/edit', '/organisations/moers-kultur/posts/5/edit'],
    'members' => ['/cms/moers-kultur/members', '/organisations/moers-kultur/members'],
]);

it('keeps the query string when leading old CMS links on', function () {
    get('/cms/moers-kultur/posts?page=2')->assertRedirect('/organisations/moers-kultur/posts?page=2');
});

it('treats a member without a verified email like a guest on the public tabs', function () {
    $unverified = User::factory()->unverified()->create();
    $organisation = Organisation::factory()->withMember($unverified, OrganisationRole::Owner)->create();
    $city = Organisation::city();
    $city->users()->attach($unverified, ['role' => OrganisationRole::Owner->value]);

    actingAs($unverified);

    get(route('organisations.show', $organisation))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('organisationAccess.role', null)
            ->where('organisationAccess.abilities', []));
    get(route('organisations.show', $city))->assertNotFound();
});

it('leads old invitation links to the invitation', function () {
    $token = Str::random(64);

    get('/cms/invitations/'.$token)->assertRedirect(route('invitations.show', $token));
});
