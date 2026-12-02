<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('tells the header whether to link to the cms', function (?string $who, bool $expected) {
    $user = match ($who) {
        'member' => User::factory()->create(),
        'admin' => User::factory()->admin()->create(),
        'user' => User::factory()->create(),
        default => null,
    };

    if ($who === 'member') {
        Organisation::factory()->withMember($user, OrganisationRole::Viewer)->create();
    }

    if ($user !== null) {
        actingAs($user);
    }

    get(route('organisations.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->where('auth.canAccessCms', $expected));
})->with([
    'guest' => [null, false],
    'user without membership' => ['user', false],
    'member' => ['member', true],
    'platform admin' => ['admin', true],
]);
