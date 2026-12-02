<?php

namespace Modules\Management\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\Management\Models\OrganisationInvitation;
use Modules\Management\Models\OrganisationMembership;
use Modules\Management\Notifications\OrganisationInvitationNotification;

/**
 * Adds someone to an organisation by email: an existing account becomes a
 * member right away, any other address gets an invitation mail. An open
 * invitation for the same address is reused, with a new link and expiry.
 * The caller has checked that the inviter may hand out the role.
 */
class InviteToOrganisation
{
    public const ADDED = 'added';

    public const INVITED = 'invited';

    /**
     * @return self::ADDED|self::INVITED
     */
    public function handle(Organisation $organisation, string $email, OrganisationRole $role, User $inviter): string
    {
        $email = Str::lower(trim($email));
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user !== null) {
            OrganisationMembership::query()->firstOrCreate(
                ['organisation_id' => $organisation->id, 'user_id' => $user->id],
                ['role' => $role],
            );

            return self::ADDED;
        }

        $invitation = $organisation->invitations()->open()->where('email', $email)->first()
            ?? new OrganisationInvitation(['organisation_id' => $organisation->id, 'email' => $email]);

        $this->send($invitation, $role, $inviter);

        return self::INVITED;
    }

    /**
     * Gives the invitation a fresh link and mails it.
     */
    public function send(OrganisationInvitation $invitation, OrganisationRole $role, User $inviter): void
    {
        $token = DB::transaction(function () use ($invitation, $role, $inviter): string {
            $invitation->role = $role;
            $invitation->invited_by = $inviter->id;
            $token = $invitation->issueToken();
            $invitation->save();

            return $token;
        });

        Notification::route('mail', $invitation->email)
            ->notify(new OrganisationInvitationNotification($invitation->fresh(['organisation', 'inviter']), $token));
    }
}
