<?php

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Management\Enums\OrganisationAbility;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\Management\Models\OrganisationMembership;

it('exposes the membership pivot with its role on both sides', function () {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->withMember($user, OrganisationRole::Editor)->create();

    $member = $organisation->users()->first();
    $joined = $user->organisations()->first();

    expect($member->membership)->toBeInstanceOf(OrganisationMembership::class)
        ->and($member->membership->role)->toBe(OrganisationRole::Editor)
        ->and($member->membership->created_at)->not->toBeNull()
        ->and($joined->membership->role)->toBe(OrganisationRole::Editor)
        ->and($organisation->memberships()->withRole(OrganisationRole::Editor)->count())->toBe(1);
});

it('defaults new memberships to the viewer role', function () {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->create();

    $organisation->users()->attach($user);

    expect($user->roleIn($organisation))->toBe(OrganisationRole::Viewer);
});

it('resolves the role and abilities of a member', function (OrganisationRole $role) {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->withMember($user, $role)->create();

    expect($user->roleIn($organisation))->toBe($role)
        ->and($user->belongsToOrganisation($organisation))->toBeTrue()
        ->and($user->abilitiesIn($organisation))->toBe($role->abilities());

    foreach (OrganisationAbility::cases() as $ability) {
        expect($user->hasAbilityIn($organisation, $ability))->toBe($role->grants($ability));
    }
})->with(OrganisationRole::cases());

it('gives non-members no role and no abilities', function () {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->withMember(User::factory()->create(), OrganisationRole::Owner)->create();

    expect($user->roleIn($organisation))->toBeNull()
        ->and($user->belongsToOrganisation($organisation))->toBeFalse()
        ->and($user->abilitiesIn($organisation))->toBe([])
        ->and($user->hasAbilityIn($organisation, OrganisationAbility::ViewContent))->toBeFalse();
});

it('scopes a role to its organisation', function () {
    $user = User::factory()->create();
    $owned = Organisation::factory()->withOwner($user)->create();
    $other = Organisation::factory()->withMember($user, OrganisationRole::Viewer)->create();

    expect($user->hasAbilityIn($owned, OrganisationAbility::ManageMembers))->toBeTrue()
        ->and($user->hasAbilityIn($other, OrganisationAbility::ManageMembers))->toBeFalse();
});

it('gives platform admins every ability without a membership', function () {
    $admin = User::factory()->admin()->create();
    $organisation = Organisation::factory()->create();

    expect($admin->roleIn($organisation))->toBeNull()
        ->and($admin->abilitiesIn($organisation))->toBe(OrganisationAbility::cases());

    foreach (OrganisationAbility::cases() as $ability) {
        expect($admin->hasAbilityIn($organisation, $ability))->toBeTrue();
    }
});

it('migrates existing membership rows to editors and removes duplicates', function () {
    $migration = require database_path('migrations/2026_12_02_113202_add_role_and_timestamps_to_organisation_user_table.php');
    $migration->down();

    $organisation = Organisation::factory()->create();
    $first = User::factory()->create();
    $second = User::factory()->create();

    DB::table('organisation_user')->insert([
        ['organisation_id' => $organisation->id, 'user_id' => $first->id],
        ['organisation_id' => $organisation->id, 'user_id' => $first->id],
        ['organisation_id' => $organisation->id, 'user_id' => $second->id],
    ]);

    $migration->up();

    expect(Schema::hasColumns('organisation_user', ['role', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::getColumnType('organisation_user', 'user_id'))->toBe('int8')
        ->and(DB::table('organisation_user')->count())->toBe(2)
        ->and($first->roleIn($organisation))->toBe(OrganisationRole::Editor)
        ->and($second->roleIn($organisation))->toBe(OrganisationRole::Editor);

    $newcomer = User::factory()->create();
    $organisation->users()->attach($newcomer);

    expect($newcomer->roleIn($organisation))->toBe(OrganisationRole::Viewer);

    expect(fn () => DB::table('organisation_user')->insert([
        'organisation_id' => $organisation->id,
        'user_id' => $first->id,
        'role' => OrganisationRole::Owner->value,
    ]))->toThrow(UniqueConstraintViolationException::class);
});
