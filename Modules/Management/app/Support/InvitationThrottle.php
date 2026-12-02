<?php

namespace Modules\Management\Support;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Management\Models\Organisation;

/**
 * Limits how many invitation mails are sent, per inviting user and per
 * organisation, so the invite form cannot be used to send mail in bulk.
 * Every sent mail counts, whether a new invitation or a resend.
 */
class InvitationThrottle
{
    public const PER_USER_PER_HOUR = 20;

    public const PER_ORGANISATION_PER_DAY = 50;

    /**
     * A German message for the limit that is reached, or null if a mail may be sent.
     */
    public function exceededMessage(User $user, Organisation $organisation): ?string
    {
        if (RateLimiter::tooManyAttempts($this->userKey($user), self::PER_USER_PER_HOUR)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($this->userKey($user)) / 60));

            return "Du hast in kurzer Zeit zu viele Einladungen verschickt. Bitte versuche es in {$minutes} Minuten erneut.";
        }

        if (RateLimiter::tooManyAttempts($this->organisationKey($organisation), self::PER_ORGANISATION_PER_DAY)) {
            return 'Für diese Organisation wurden heute zu viele Einladungen verschickt. Bitte versuche es morgen erneut.';
        }

        return null;
    }

    public function hit(User $user, Organisation $organisation): void
    {
        RateLimiter::hit($this->userKey($user), 60 * 60);
        RateLimiter::hit($this->organisationKey($organisation), 24 * 60 * 60);
    }

    private function userKey(User $user): string
    {
        return "cms-invitations:user:{$user->id}";
    }

    private function organisationKey(Organisation $organisation): string
    {
        return "cms-invitations:organisation:{$organisation->id}";
    }
}
