<?php

namespace Modules\Management\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\OrganisationMembership;

class UpdateMemberRoleRequest extends OrganisationMemberRequest
{
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(OrganisationRole::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'role.required' => 'Bitte wähle eine Rolle aus.',
            'role.enum' => 'Bitte wähle eine gültige Rolle aus.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $membership = $this->membership();
                $role = $this->role();

                $this->ensureActorCanAssign(
                    $validator,
                    $membership->role,
                    'member',
                    'Du kannst die Rolle von Mitgliedern mit einer höheren Rolle als deiner eigenen nicht ändern.',
                );
                $this->ensureActorCanAssign(
                    $validator,
                    $role,
                    'member',
                    'Du kannst niemandem eine höhere Rolle als deine eigene geben.',
                );

                if ($role !== OrganisationRole::Owner && $this->isLastOwner($membership)) {
                    $validator->errors()->add('member', 'Die letzte Inhaberin bzw. der letzte Inhaber kann nicht herabgestuft werden. Ernenne zuerst eine weitere Person zur Inhaber:in.');
                }
            },
        ];
    }

    public function membership(): OrganisationMembership
    {
        return $this->organisation()->memberships()->where('user_id', $this->route('member')->id)->firstOrFail();
    }

    public function role(): OrganisationRole
    {
        return OrganisationRole::from($this->input('role'));
    }
}
