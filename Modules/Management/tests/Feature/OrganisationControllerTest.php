<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Models\Organisation;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

it('redirects guests away from protected organisation pages', function () {
    $organisation = Organisation::factory()->create([
        'slug' => 'test-organisation',
    ]);

    get(route('organisations.create'))
        ->assertRedirect('/login');

    get(route('organisations.edit', $organisation))
        ->assertRedirect('/login');
});

it('shows public organisation pages without authentication', function () {
    $organisation = Organisation::factory()->create([
        'name' => 'Moers Kultur',
        'slug' => 'moers-kultur',
    ]);

    get(route('organisations.index'))
        ->assertSuccessful();

    get(route('organisations.show', $organisation))
        ->assertSuccessful();
});

it('lets only platform admins create organisations', function () {
    actingAs(User::factory()->create());

    get(route('organisations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canCreate', false));
    get(route('organisations.create'))->assertForbidden();
    post(route('organisations.store'), ['name' => 'Neuer Verein', 'slug' => 'neuer-verein'])->assertForbidden();

    expect(Organisation::query()->where('slug', 'neuer-verein')->exists())->toBeFalse();
});

it('creates an organisation without making the platform admin a member', function () {
    $admin = User::factory()->admin()->create();

    actingAs($admin);

    get(route('organisations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canCreate', true));
    get(route('organisations.create'))->assertSuccessful();

    post(route('organisations.store'), ['name' => 'Neuer Verein', 'slug' => 'neuer-verein'])
        ->assertRedirect(route('organisations.members.index', 'neuer-verein'));

    $organisation = Organisation::query()->where('slug', 'neuer-verein')->sole();

    expect($organisation->memberships()->count())->toBe(0)
        ->and($admin->belongsToOrganisation($organisation))->toBeFalse();
});
