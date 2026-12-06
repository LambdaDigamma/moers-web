<?php

namespace Modules\News\Policies;

use App\Models\User;
use Modules\Management\Enums\OrganisationAbility;
use Modules\Management\Policies\Concerns\AuthorizesOrganisationContent;
use Modules\News\Models\Post;

/**
 * Posts of an organisation: authors write and edit their own drafts, editors edit, publish and archive
 * every post of the organisation.
 */
class PostPolicy
{
    use AuthorizesOrganisationContent;

    public function update(User $user, Post $post): bool
    {
        if ($this->hasOrganisationAbility($user, $post, OrganisationAbility::EditAllContent)) {
            return true;
        }

        return $post->published_at === null && $this->canEditContent($user, $post);
    }

    public function publish(User $user, Post $post): bool
    {
        return $this->hasOrganisationAbility($user, $post, OrganisationAbility::PublishContent);
    }

    public function archive(User $user, Post $post): bool
    {
        return $this->hasOrganisationAbility($user, $post, OrganisationAbility::DeleteContent);
    }
}
