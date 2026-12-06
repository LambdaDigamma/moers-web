<?php

namespace Modules\Management\Http\Requests;

use Illuminate\Validation\Validator;
use Modules\Management\Models\OrganisationInvitation;

/**
 * Resending or cancelling an open invitation of the organisation.
 */
class ManageInvitationRequest extends OrganisationMemberRequest
{
    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $invitation = $this->invitation();

                if ($invitation->isAccepted()) {
                    $validator->errors()->add('invitation', 'Diese Einladung wurde bereits angenommen.');

                    return;
                }

                $this->ensureActorCanAssign(
                    $validator,
                    $invitation->role,
                    'invitation',
                    'Du kannst keine Einladungen mit einer höheren Rolle als deiner eigenen verwalten.',
                );

                if ($this->routeIs('organisations.members.invitations.resend')) {
                    $this->ensureInvitationsNotThrottled($validator, 'invitation');
                }
            },
        ];
    }

    public function invitation(): OrganisationInvitation
    {
        return $this->route('invitation');
    }
}
