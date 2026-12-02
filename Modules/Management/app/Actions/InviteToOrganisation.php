<?php

namespace Modules\Management\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\Management\Models\OrganisationInvitation;
use Modules\Management\Notifications\OrganisationInvitationNotification;
use Modules\Management\Support\InvitationThrottle;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Invites an email address to an organisation. Everyone joins through the
 * mailed link, whether or not the address already has an account, so the
 * invite form never reveals which addresses are registered. An open
 * invitation for the same address is reused, with a new link and expiry.
 * The caller has checked the inviter's rights and the rate limits.
 */
class InviteToOrganisation
{
    public function __construct(private InvitationThrottle $invitationThrottle) {}

    public function handle(Organisation $organisation, string $email, OrganisationRole $role, User $inviter): OrganisationInvitation
    {
        $email = Str::lower(trim($email));

        $invitation = $organisation->invitations()->open()->where('email', $email)->first()
            ?? new OrganisationInvitation(['organisation_id' => $organisation->id, 'email' => $email]);

        $this->send($invitation, $role, $inviter);

        return $invitation;
    }

    /**
     * Gives the invitation a fresh link and mails it. When the mail cannot be
     * sent, the invitation stays open (so it can be resent) and the form shows why.
     *
     * @throws ValidationException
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

        $invitation = $invitation->fresh(['organisation', 'inviter']);

        $this->invitationThrottle->hit($inviter, $invitation->organisation);

        try {
            Notification::route('mail', $invitation->email)
                ->notify(new OrganisationInvitationNotification($invitation, $token));
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'email' => 'Die Einladung konnte gerade nicht per E-Mail verschickt werden. Sie bleibt offen; versuche es später mit „Erneut senden“.',
            ]);
        }
    }
}
