<?php

namespace Modules\Management\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Management\Models\OrganisationInvitation;

/**
 * The mail with the link to accept an organisation invitation.
 * It is sent right away rather than queued, so the plain token is never
 * written to the queue store (like Laravel's password reset mail).
 */
class OrganisationInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public OrganisationInvitation $invitation,
        public string $token,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $organisation = $this->invitation->organisation;
        $inviter = $this->invitation->inviter;

        return (new MailMessage)
            ->subject("Einladung zu {$organisation->name}")
            ->greeting('Hallo!')
            ->line(($inviter ? "{$inviter->name} lädt dich" : 'Du wirst')." ein, bei {$organisation->name} als {$this->invitation->role->label()} mitzuarbeiten.")
            ->line('Melde dich mit dieser E-Mail-Adresse an oder registriere dich mit ihr, um die Einladung anzunehmen.')
            ->action('Einladung ansehen', $this->url())
            ->line('Der Link ist gültig bis '.$this->invitation->expires_at->timezone('Europe/Berlin')->format('d.m.Y, H:i').' Uhr.')
            ->line('Wenn du diese Einladung nicht erwartet hast, kannst du diese E-Mail ignorieren.');
    }

    public function url(): string
    {
        return route('cms.invitations.show', $this->token);
    }
}
