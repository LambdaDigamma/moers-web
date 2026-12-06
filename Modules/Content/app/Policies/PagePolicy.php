<?php

namespace Modules\Content\Policies;

use App\Models\User;
use Modules\Content\Models\Entry;
use Modules\Management\Enums\OrganisationAbility;
use Modules\Management\Models\Organisation;
use Modules\Management\Policies\Concerns\AuthorizesOrganisationContent;

/**
 * Who may do what with an organisation's pages:
 *
 * | Ability            | Allows                                                            |
 * |--------------------|-------------------------------------------------------------------|
 * | `view-content`     | seeing the pages and their editor, read-only                      |
 * | `create-content`   | creating pages; saving, snapshotting and discarding own pages     |
 * | `edit-all-content` | saving, snapshotting and discarding every page                    |
 * | `publish-content`  | publishing, unpublishing, restoring revisions, assigning screens  |
 * | `delete-content`   | deleting pages                                                    |
 *
 * An own page is one the user created. Saving a published page changes only its working copy,
 * so an author's changes go live once someone who may publish publishes them. Platform admins
 * may do everything.
 */
class PagePolicy
{
    use AuthorizesOrganisationContent;

    public function before(User $user): ?bool
    {
        return $user->isAdmin() ? true : null;
    }

    public function view(User $user, Entry $page): bool
    {
        return $this->hasOrganisationAbility($user, $page, OrganisationAbility::ViewContent);
    }

    public function create(User $user, Organisation $organisation): bool
    {
        return $user->hasAbilityIn($organisation, OrganisationAbility::CreateContent);
    }

    /**
     * Saving values, creating a revision and discarding the working copy.
     */
    public function update(User $user, Entry $page): bool
    {
        if ($this->hasOrganisationAbility($user, $page, OrganisationAbility::EditAllContent)) {
            return true;
        }

        $origin = $page->isLocalization() ? $page->origin : $page;

        return $origin !== null
            && $this->hasOrganisationAbility($user, $page, OrganisationAbility::CreateContent)
            && $this->canEditContent($user, $origin);
    }

    /**
     * Publishing, unpublishing and restoring a revision.
     */
    public function publish(User $user, Entry $page): bool
    {
        return $this->hasOrganisationAbility($user, $page, OrganisationAbility::PublishContent);
    }

    public function delete(User $user, Entry $page): bool
    {
        return $this->hasOrganisationAbility($user, $page, OrganisationAbility::DeleteContent);
    }

    /**
     * Choosing which page an app screen shows, such as the News tab.
     */
    public function assignScreens(User $user, Organisation $organisation): bool
    {
        return $user->hasAbilityIn($organisation, OrganisationAbility::PublishContent);
    }
}
