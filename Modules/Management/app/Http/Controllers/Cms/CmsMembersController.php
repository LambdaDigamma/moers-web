<?php

namespace Modules\Management\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Management\Actions\InviteToOrganisation;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Http\Requests\InviteMemberRequest;
use Modules\Management\Http\Requests\ManageInvitationRequest;
use Modules\Management\Http\Requests\RemoveMemberRequest;
use Modules\Management\Http\Requests\UpdateMemberRoleRequest;
use Modules\Management\Models\Organisation;
use Modules\Management\Models\OrganisationInvitation;

class CmsMembersController extends Controller
{
    public function index(Request $request, Organisation $organisation): Response
    {
        /** @var User $user */
        $user = $request->user();
        $actorRole = $user->isAdmin() ? OrganisationRole::Owner : ($user->roleIn($organisation) ?? OrganisationRole::Viewer);

        $members = $organisation->users()
            ->orderBy('name')
            ->get()
            ->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'role' => $member->membership->role->value,
                'roleLabel' => $member->membership->role->label(),
                'joinedAt' => $member->membership->created_at?->toIso8601String(),
                'isCurrentUser' => $member->is($user),
            ]);

        $invitations = $organisation->invitations()
            ->open()
            ->with('inviter')
            ->latest()
            ->get()
            ->map(fn (OrganisationInvitation $invitation): array => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'role' => $invitation->role->value,
                'roleLabel' => $invitation->role->label(),
                'expiresAt' => $invitation->expires_at->toIso8601String(),
                'isExpired' => $invitation->isExpired(),
                'invitedBy' => $invitation->inviter?->name,
            ]);

        return inertia('cms/members', [
            'members' => $members->all(),
            'invitations' => $invitations->all(),
            'roles' => array_map(fn (OrganisationRole $role): array => $role->toOption(), OrganisationRole::cases()),
            'assignableRoles' => array_map(fn (OrganisationRole $role): string => $role->value, $actorRole->assignableRoles()),
        ]);
    }

    public function store(InviteMemberRequest $request, Organisation $organisation, InviteToOrganisation $inviteToOrganisation): RedirectResponse
    {
        $email = $request->validated('email');
        $result = $inviteToOrganisation->handle($organisation, $email, $request->role(), $request->user());

        Inertia::flash('success', $result === InviteToOrganisation::ADDED
            ? "{$email} wurde als {$request->role()->label()} hinzugefügt."
            : "Eine Einladung an {$email} wurde verschickt.");

        return redirect()->route('cms.members.index', $organisation);
    }

    public function update(UpdateMemberRoleRequest $request, Organisation $organisation, User $member): RedirectResponse
    {
        $membership = $request->membership();
        $membership->role = $request->role();
        $membership->save();

        Inertia::flash('success', "{$member->name} ist jetzt {$membership->role->label()}.");

        return redirect()->route('cms.members.index', $organisation);
    }

    public function destroy(RemoveMemberRequest $request, Organisation $organisation, User $member): RedirectResponse
    {
        $request->membership()->delete();

        Inertia::flash('success', "{$member->name} wurde aus der Organisation entfernt.");

        if ($member->is($request->user()) && ! $request->user()->can('view', $organisation)) {
            return redirect()->route('cms.index');
        }

        return redirect()->route('cms.members.index', $organisation);
    }

    public function resendInvitation(ManageInvitationRequest $request, Organisation $organisation, OrganisationInvitation $invitation, InviteToOrganisation $inviteToOrganisation): RedirectResponse
    {
        $inviteToOrganisation->send($invitation, $invitation->role, $request->user());

        Inertia::flash('success', "Die Einladung an {$invitation->email} wurde erneut verschickt.");

        return redirect()->route('cms.members.index', $organisation);
    }

    public function cancelInvitation(ManageInvitationRequest $request, Organisation $organisation, OrganisationInvitation $invitation): RedirectResponse
    {
        $invitation->delete();

        Inertia::flash('success', "Die Einladung an {$invitation->email} wurde zurückgezogen.");

        return redirect()->route('cms.members.index', $organisation);
    }
}
