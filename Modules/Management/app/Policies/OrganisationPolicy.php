<?php

namespace Modules\Management\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\Management\Enums\OrganisationAbility;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;

/**
 * Rights inside an organisation come from the member's role
 * (OrganisationRole::abilities()); platform admins may do everything.
 * The public organisation pages do not authorize through this policy.
 */
class OrganisationPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return null;
    }

    public function viewAny(?User $user): bool
    {
        return true;
    }

    /**
     * The organisation's pages for members: any member.
     */
    public function view(User $user, Organisation $organisation): bool
    {
        return $user->hasAbilityIn($organisation, OrganisationAbility::ViewContent);
    }

    /**
     * Only platform admins (see before()) create organisations; they hand one
     * to its first owner by invitation.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Editing the organisation's settings (name, description, contact).
     */
    public function update(User $user, Organisation $organisation): bool
    {
        return $user->hasAbilityIn($organisation, OrganisationAbility::ManageSettings);
    }

    public function manageMembers(User $user, Organisation $organisation): bool
    {
        return $user->hasAbilityIn($organisation, OrganisationAbility::ManageMembers);
    }

    public function delete(User $user, Organisation $organisation): bool
    {
        return $user->roleIn($organisation) === OrganisationRole::Owner;
    }

    /**
     * Arranging what the organisation publishes where: its feeds and the sections of its
     * news tab.
     */
    public function arrangeNews(User $user, Organisation $organisation): bool
    {
        return $user->hasAbilityIn($organisation, OrganisationAbility::PublishContent);
    }

    public function createContent(User $user, Organisation $organisation): bool
    {
        return $user->hasAbilityIn($organisation, OrganisationAbility::CreateContent);
    }

    /**
     * Changing what the public sees of the organisation's content, such as replacing an image
     * that published pages show.
     */
    public function publishContent(User $user, Organisation $organisation): bool
    {
        return $user->hasAbilityIn($organisation, OrganisationAbility::PublishContent);
    }

    /**
     * Deleting the organisation's content, such as the images of its pages.
     */
    public function deleteContent(User $user, Organisation $organisation): bool
    {
        return $user->hasAbilityIn($organisation, OrganisationAbility::DeleteContent);
    }

    public function createEvents(User $user, Organisation $organisation): bool
    {
        return $user->hasAbilityIn($organisation, OrganisationAbility::CreateContent);
    }
}
