<?php

namespace Modules\Management\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Management\Models\OrganisationInvitation;
use Modules\Management\Models\OrganisationMembership;

/**
 * Turns an invitation into a membership for the signed-in user. The user
 * must be signed in with the invited address and have verified it, so that
 * owning the mailbox is proven, and each invitation can only
 * be accepted once and before it expires. Someone who is already a member
 * keeps their role.
 */
class AcceptOrganisationInvitation
{
    /**
     * @throws ValidationException
     */
    public function handle(OrganisationInvitation $invitation, User $user): OrganisationMembership
    {
        return DB::transaction(function () use ($invitation, $user): OrganisationMembership {
            $invitation = OrganisationInvitation::query()->lockForUpdate()->findOrFail($invitation->id);

            $this->ensureAcceptable($invitation, $user);

            $membership = OrganisationMembership::query()->firstOrCreate(
                ['organisation_id' => $invitation->organisation_id, 'user_id' => $user->id],
                ['role' => $invitation->role],
            );

            $invitation->accepted_at = now();
            $invitation->save();

            return $membership;
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureAcceptable(OrganisationInvitation $invitation, User $user): void
    {
        $message = match (true) {
            $invitation->isAccepted() => 'Diese Einladung wurde bereits angenommen.',
            $invitation->isExpired() => 'Diese Einladung ist abgelaufen. Bitte lass dir eine neue schicken.',
            ! $invitation->isFor($user) => 'Diese Einladung gilt für eine andere E-Mail-Adresse. Melde dich mit der eingeladenen Adresse an.',
            ! $user->hasVerifiedEmail() => 'Bitte bestätige zuerst deine E-Mail-Adresse.',
            default => null,
        };

        if ($message !== null) {
            throw ValidationException::withMessages(['invitation' => $message]);
        }
    }
}
