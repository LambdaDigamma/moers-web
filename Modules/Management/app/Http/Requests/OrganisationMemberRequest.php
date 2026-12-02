<?php

namespace Modules\Management\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\Management\Models\OrganisationMembership;

/**
 * The rules shared by every change to an organisation's members:
 * only ManageMembers may make it, nobody hands out or touches a role above
 * their own, and the last owner can neither leave nor be demoted. The last
 * rules also bind platform admins, whom the policy otherwise lets through.
 */
abstract class OrganisationMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageMembers', $this->organisation()) ?? false;
    }

    public function organisation(): Organisation
    {
        return $this->route('organisation');
    }

    /**
     * The role whose limits apply to the acting user. Platform admins act as owners.
     */
    public function actorRole(): OrganisationRole
    {
        /** @var User $user */
        $user = $this->user();

        if ($user->isAdmin()) {
            return OrganisationRole::Owner;
        }

        return $user->roleIn($this->organisation()) ?? OrganisationRole::Viewer;
    }

    protected function ensureActorCanAssign(Validator $validator, ?OrganisationRole $role, string $key, string $message): void
    {
        if ($role !== null && ! $this->actorRole()->canAssign($role)) {
            $validator->errors()->add($key, $message);
        }
    }

    protected function isLastOwner(OrganisationMembership $membership): bool
    {
        return $membership->role === OrganisationRole::Owner
            && $this->organisation()->memberships()->withRole(OrganisationRole::Owner)->count() <= 1;
    }
}
