<?php

namespace Modules\Management\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Management\Actions\AcceptOrganisationInvitation;
use Modules\Management\Models\OrganisationInvitation;

/**
 * The page behind the link in an invitation mail. Anyone with the link may see
 * it; accepting needs an account with the invited, verified address. Guests and
 * unverified users are sent back here after signing in, registering or verifying.
 */
class InvitationAcceptanceController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $invitation = $this->findOrFail($token);
        $user = $request->user();

        if ($user === null || ! $user->hasVerifiedEmail()) {
            redirect()->setIntendedUrl($request->url());
        }

        return inertia('invitations/show', [
            'token' => $token,
            'invitation' => [
                'organisationName' => $invitation->organisation->name,
                'role' => $invitation->role->toOption(),
                'email' => $invitation->email,
                'expiresAt' => $invitation->expires_at->toIso8601String(),
                'status' => match (true) {
                    $invitation->isAccepted() => 'accepted',
                    $invitation->isExpired() => 'expired',
                    default => 'pending',
                },
            ],
            'signedInEmail' => $user?->email,
            'isForSignedInUser' => $user !== null && $invitation->isFor($user),
            'signedInEmailVerified' => $user?->hasVerifiedEmail() ?? false,
        ]);
    }

    public function accept(Request $request, string $token, AcceptOrganisationInvitation $acceptOrganisationInvitation): RedirectResponse
    {
        $invitation = $this->findOrFail($token);

        $acceptOrganisationInvitation->handle($invitation, $request->user());

        Inertia::flash('success', "Willkommen bei {$invitation->organisation->name}!");

        return redirect()->route('organisations.show', $invitation->organisation);
    }

    private function findOrFail(string $token): OrganisationInvitation
    {
        $invitation = OrganisationInvitation::findByToken($token);

        abort_if($invitation === null, 404);

        return $invitation->load('organisation');
    }
}
