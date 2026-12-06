<?php

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\Management\Enums\OrganisationAbility;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\Management\Policies\Concerns\AuthorizesOrganisationContent;

it('authorizes organisation abilities by role', function (?OrganisationRole $role, array $allowed) {
    $user = User::factory()->create();
    $organisation = $role === null
        ? Organisation::factory()->create()
        : Organisation::factory()->withMember($user, $role)->create();

    foreach (['view', 'update', 'manageMembers', 'delete', 'createEvents', 'publishContent', 'deleteContent'] as $ability) {
        expect($user->can($ability, $organisation))->toBe(in_array($ability, $allowed, true), $ability);
    }
})->with([
    'owner' => [OrganisationRole::Owner, ['view', 'update', 'manageMembers', 'delete', 'createEvents', 'publishContent', 'deleteContent']],
    'editor' => [OrganisationRole::Editor, ['view', 'createEvents', 'publishContent', 'deleteContent']],
    'author' => [OrganisationRole::Author, ['view', 'createEvents']],
    'viewer' => [OrganisationRole::Viewer, ['view']],
    'non-member' => [null, []],
]);

it('lets platform admins do everything in any organisation', function () {
    $admin = User::factory()->admin()->create();
    $organisation = Organisation::factory()->create();

    foreach (['view', 'update', 'manageMembers', 'delete', 'createEvents', 'publishContent', 'deleteContent'] as $ability) {
        expect($admin->can($ability, $organisation))->toBeTrue($ability);
    }
});

it('lets everyone list organisations but only platform admins create them', function () {
    $owner = User::factory()->create();
    Organisation::factory()->withOwner($owner)->create();

    expect($owner->can('viewAny', Organisation::class))->toBeTrue()
        ->and($owner->can('create', Organisation::class))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('create', Organisation::class))->toBeTrue();
});

/**
 * A stand-in for a later content policy, exposing the trait's helpers.
 */
function contentPolicy(): object
{
    return new class
    {
        use AuthorizesOrganisationContent;

        public function allows(User $user, Model $content, OrganisationAbility $ability): bool
        {
            return $this->hasOrganisationAbility($user, $content, $ability);
        }

        public function edit(User $user, Model $content): bool
        {
            return $this->canEditContent($user, $content);
        }
    };
}

function organisationContent(?Organisation $organisation, ?User $author = null): Model
{
    $content = new class extends Model
    {
        protected $guarded = [];
    };
    $content->setAttribute('created_by', $author?->id);
    $content->setRelation('organisation', $organisation);

    return $content;
}

it('checks content abilities against the role in the content organisation', function () {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->withMember($user, OrganisationRole::Editor)->create();
    $foreign = Organisation::factory()->create();

    expect(contentPolicy()->allows($user, organisationContent($organisation), OrganisationAbility::PublishContent))->toBeTrue()
        ->and(contentPolicy()->allows($user, organisationContent($organisation), OrganisationAbility::ManageSettings))->toBeFalse()
        ->and(contentPolicy()->allows($user, organisationContent($foreign), OrganisationAbility::ViewContent))->toBeFalse()
        ->and(contentPolicy()->allows($user, organisationContent(null), OrganisationAbility::ViewContent))->toBeFalse();
});

it('lets authors edit only their own content and editors all content', function () {
    $author = User::factory()->create();
    $editor = User::factory()->create();
    $viewer = User::factory()->create();
    $organisation = Organisation::factory()
        ->withMember($author, OrganisationRole::Author)
        ->withMember($editor, OrganisationRole::Editor)
        ->withMember($viewer, OrganisationRole::Viewer)
        ->create();

    $own = organisationContent($organisation, $author);
    $someoneElses = organisationContent($organisation, $editor);
    $viewersOwn = organisationContent($organisation, $viewer);

    expect(contentPolicy()->edit($author, $own))->toBeTrue()
        ->and(contentPolicy()->edit($author, $someoneElses))->toBeFalse()
        ->and(contentPolicy()->edit($editor, $own))->toBeTrue()
        ->and(contentPolicy()->edit($viewer, $viewersOwn))->toBeFalse();
});

it('lets platform admins pass content checks without a membership', function () {
    $admin = User::factory()->admin()->create();

    expect(contentPolicy()->allows($admin, organisationContent(null), OrganisationAbility::DeleteContent))->toBeTrue()
        ->and(contentPolicy()->edit($admin, organisationContent(Organisation::factory()->create())))->toBeTrue();
});
