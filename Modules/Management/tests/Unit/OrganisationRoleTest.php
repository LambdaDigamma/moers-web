<?php

use Modules\Management\Enums\OrganisationAbility;
use Modules\Management\Enums\OrganisationRole;

it('grants each role exactly its abilities', function (OrganisationRole $role, array $expected) {
    foreach (OrganisationAbility::cases() as $ability) {
        expect($role->grants($ability))->toBe(in_array($ability, $expected, true), "{$role->value} / {$ability->value}");
    }
})->with([
    'viewer' => [OrganisationRole::Viewer, [
        OrganisationAbility::ViewContent,
    ]],
    'author' => [OrganisationRole::Author, [
        OrganisationAbility::ViewContent,
        OrganisationAbility::CreateContent,
        OrganisationAbility::EditOwnContent,
    ]],
    'editor' => [OrganisationRole::Editor, [
        OrganisationAbility::ViewContent,
        OrganisationAbility::CreateContent,
        OrganisationAbility::EditOwnContent,
        OrganisationAbility::EditAllContent,
        OrganisationAbility::PublishContent,
        OrganisationAbility::DeleteContent,
    ]],
    'owner' => [OrganisationRole::Owner, OrganisationAbility::cases()],
]);

it('orders roles by rank', function () {
    expect(OrganisationRole::Owner->isAtLeast(OrganisationRole::Editor))->toBeTrue()
        ->and(OrganisationRole::Editor->isAtLeast(OrganisationRole::Author))->toBeTrue()
        ->and(OrganisationRole::Author->isAtLeast(OrganisationRole::Viewer))->toBeTrue()
        ->and(OrganisationRole::Viewer->isAtLeast(OrganisationRole::Author))->toBeFalse()
        ->and(OrganisationRole::Editor->isAtLeast(OrganisationRole::Owner))->toBeFalse();
});

it('never lets a role assign a role above itself', function () {
    expect(OrganisationRole::Editor->canAssign(OrganisationRole::Owner))->toBeFalse()
        ->and(OrganisationRole::Editor->canAssign(OrganisationRole::Editor))->toBeTrue()
        ->and(OrganisationRole::Author->canAssign(OrganisationRole::Editor))->toBeFalse()
        ->and(OrganisationRole::Owner->assignableRoles())->toBe(OrganisationRole::cases())
        ->and(OrganisationRole::Author->assignableRoles())->toBe([OrganisationRole::Author, OrganisationRole::Viewer]);
});

it('has a german label and description for every role', function (OrganisationRole $role) {
    expect($role->label())->not->toBeEmpty()
        ->and($role->toOption())->toHaveKeys(['value', 'label', 'description']);
})->with(OrganisationRole::cases());
