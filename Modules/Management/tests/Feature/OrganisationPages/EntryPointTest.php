<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('lists the viewer\'s own organisations first in the directory', function () {
    $user = User::factory()->create();
    Organisation::factory()->withOwner($user)->create(['name' => 'Alpha']);
    Organisation::factory()->withMember($user, OrganisationRole::Editor)->create(['name' => 'Beta']);
    Organisation::factory()->create(['name' => 'Gamma']);

    actingAs($user);

    get(route('organisations.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->has('memberOrganisations', 2)
            ->where('memberOrganisations.0.name', 'Alpha')
            ->where('memberOrganisations.0.role', 'owner')
            ->where('memberOrganisations.1.name', 'Beta')
            ->where('memberOrganisations.1.roleLabel', OrganisationRole::Editor->label()));
});

it('lists no own organisations for guests and users without memberships', function (?string $who) {
    Organisation::factory()->create();

    if ($who === 'user') {
        actingAs(User::factory()->create());
    }

    get(route('organisations.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->has('memberOrganisations', 0));
})->with(['guest' => [null], 'user without membership' => ['user']]);

it('shows platform admins the unlisted organisations in the directory', function () {
    $city = Organisation::city();

    get(route('organisations.index', ['search' => $city->name]))
        ->assertInertia(fn (Assert $page) => $page->has('organisations.data', 0));

    actingAs(User::factory()->admin()->create());

    get(route('organisations.index', ['search' => $city->name]))
        ->assertInertia(fn (Assert $page) => $page->where('organisations.data.0.slug', $city->slug));
});

it('no longer shares a link to a separate CMS', function () {
    $user = User::factory()->create();
    Organisation::factory()->withOwner($user)->create();

    actingAs($user);

    get(route('organisations.index'))
        ->assertInertia(fn (Assert $page) => $page->missing('auth.canAccessCms'));
});
