<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;

uses(RefreshDatabase::class);

test('guests are redirected to the login page', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

test('authenticated users can visit the dashboard', function () {
    $this->actingAs($user = User::factory()->create());

    $this->get('/dashboard')->assertOk();
});

test('the dashboard lists only the organisations the user belongs to', function () {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->withMember($user, OrganisationRole::Editor)->create(['name' => 'Grafschafter Kulturverein']);
    Organisation::factory()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('memberOrganisations', 1)
            ->where('memberOrganisations.0.slug', $organisation->slug)
            ->where('memberOrganisations.0.roleLabel', OrganisationRole::Editor->label()));
});
