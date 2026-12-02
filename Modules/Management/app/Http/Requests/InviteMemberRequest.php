<?php

namespace Modules\Management\Http\Requests;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Management\Enums\OrganisationRole;

class InviteMemberRequest extends OrganisationMemberRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(OrganisationRole::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Bitte gib eine E-Mail-Adresse an.',
            'email.email' => 'Bitte gib eine gültige E-Mail-Adresse an.',
            'email.max' => 'Die E-Mail-Adresse darf höchstens 255 Zeichen lang sein.',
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

                $this->ensureActorCanAssign(
                    $validator,
                    $this->role(),
                    'role',
                    'Du kannst niemanden mit einer höheren Rolle als deiner eigenen einladen.',
                );

                $isMember = User::query()
                    ->whereRaw('lower(email) = ?', [$this->input('email')])
                    ->whereHas('memberships', fn ($query) => $query->where('organisation_id', $this->organisation()->id))
                    ->exists();

                if ($isMember) {
                    $validator->errors()->add('email', 'Diese Person ist bereits Mitglied der Organisation.');
                }

                $this->ensureInvitationsNotThrottled($validator, 'email');
            },
        ];
    }

    public function role(): OrganisationRole
    {
        return OrganisationRole::from($this->input('role'));
    }
}
