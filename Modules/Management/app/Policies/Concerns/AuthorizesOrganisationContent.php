<?php

namespace Modules\Management\Policies\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\Management\Enums\OrganisationAbility;
use Modules\Management\Models\Organisation;

/**
 * The shared base for policies of content that belongs to an organisation.
 * A policy resolves the content's organisation and asks whether the user's
 * role there grants an ability; platform admins are always allowed.
 *
 * By default the organisation is the content's `organisation` relation and
 * the author is its `created_by` column; override organisationOf() or
 * authorIdOf() where a content type stores them differently. Whether "own"
 * content must also still be a draft is up to the concrete policy.
 */
trait AuthorizesOrganisationContent
{
    protected function organisationOf(Model $content): ?Organisation
    {
        $organisation = $content->getRelationValue('organisation');

        return $organisation instanceof Organisation ? $organisation : null;
    }

    protected function authorIdOf(Model $content): ?int
    {
        $authorId = $content->getAttribute('created_by');

        return $authorId === null ? null : (int) $authorId;
    }

    protected function hasOrganisationAbility(User $user, Model $content, OrganisationAbility $ability): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $organisation = $this->organisationOf($content);

        return $organisation !== null && $user->hasAbilityIn($organisation, $ability);
    }

    /**
     * Editors may edit all content of their organisation, authors only their own.
     */
    protected function canEditContent(User $user, Model $content): bool
    {
        if ($this->hasOrganisationAbility($user, $content, OrganisationAbility::EditAllContent)) {
            return true;
        }

        return $this->authorIdOf($content) === $user->id
            && $this->hasOrganisationAbility($user, $content, OrganisationAbility::EditOwnContent);
    }
}
