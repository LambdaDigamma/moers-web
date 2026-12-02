<?php

namespace Modules\Management\Http\Requests;

use Illuminate\Validation\Validator;
use Modules\Management\Models\OrganisationMembership;

class RemoveMemberRequest extends OrganisationMemberRequest
{
    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $membership = $this->membership();

                $this->ensureActorCanAssign(
                    $validator,
                    $membership->role,
                    'member',
                    'Du kannst keine Mitglieder mit einer höheren Rolle als deiner eigenen entfernen.',
                );

                if ($this->isLastOwner($membership)) {
                    $validator->errors()->add('member', 'Die letzte Inhaberin bzw. der letzte Inhaber kann nicht entfernt werden. Ernenne zuerst eine weitere Person zur Inhaber:in.');
                }
            },
        ];
    }

    public function membership(): OrganisationMembership
    {
        return $this->organisation()->memberships()->where('user_id', $this->route('member')->id)->firstOrFail();
    }
}
