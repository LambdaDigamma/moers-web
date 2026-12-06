<?php

use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\Management\Models\OrganisationInvitation;
use Modules\Management\Notifications\OrganisationInvitationNotification;
use Modules\Management\Support\InvitationThrottle;
use Symfony\Component\Mailer\Exception\TransportException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

beforeEach(function () {
    Notification::fake();

    $this->owner = User::factory()->create(['name' => 'Olga Owner']);
    $this->organisation = Organisation::factory()->withOwner($this->owner)->create();
});

function membersUrl(Organisation $organisation): string
{
    return route('organisations.members.index', $organisation);
}

it('shows the members page to owners with members, invitations and roles', function () {
    $editor = User::factory()->create(['name' => 'Erik Editor']);
    $this->organisation->users()->attach($editor, ['role' => OrganisationRole::Editor->value]);
    OrganisationInvitation::factory()->for($this->organisation)->role(OrganisationRole::Author)->create(['email' => 'neu@example.com']);
    OrganisationInvitation::factory()->for($this->organisation)->accepted()->create();

    actingAs($this->owner);

    get(membersUrl($this->organisation))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organisations/members')
            ->has('members', 2)
            ->where('members.0.name', 'Erik Editor')
            ->where('members.0.role', 'editor')
            ->where('members.1.isCurrentUser', true)
            ->has('invitations', 1)
            ->where('invitations.0.email', 'neu@example.com')
            ->where('invitations.0.role', 'author')
            ->has('roles', 4)
            ->where('assignableRoles', ['owner', 'editor', 'author', 'viewer']));
});

it('forbids the members page to members without ManageMembers', function (OrganisationRole $role) {
    $member = User::factory()->create();
    $this->organisation->users()->attach($member, ['role' => $role->value]);

    actingAs($member);

    get(membersUrl($this->organisation))->assertForbidden();
    post(route('organisations.members.store', $this->organisation), ['email' => 'x@example.com', 'role' => 'viewer'])->assertForbidden();
    patch(route('organisations.members.update', [$this->organisation, $this->owner]), ['role' => 'viewer'])->assertForbidden();
    delete(route('organisations.members.destroy', [$this->organisation, $this->owner]))->assertForbidden();
})->with([OrganisationRole::Editor, OrganisationRole::Author, OrganisationRole::Viewer]);

it('lets platform admins manage members of any organisation', function () {
    actingAs(User::factory()->admin()->create());

    get(membersUrl($this->organisation))->assertSuccessful();
});

it('invites existing accounts by mail too, with the same response as for unknown addresses', function () {
    $user = User::factory()->create(['email' => 'anna@example.com']);

    actingAs($this->owner);

    $known = post(route('organisations.members.store', $this->organisation), ['email' => ' Anna@Example.com ', 'role' => 'editor'])
        ->assertRedirect(membersUrl($this->organisation))
        ->assertInertiaFlash('success', 'Eine Einladung an anna@example.com wurde verschickt.');
    $unknown = post(route('organisations.members.store', $this->organisation), ['email' => 'niemand@example.com', 'role' => 'editor'])
        ->assertRedirect(membersUrl($this->organisation))
        ->assertInertiaFlash('success', 'Eine Einladung an niemand@example.com wurde verschickt.');

    expect($known->getStatusCode())->toBe($unknown->getStatusCode())
        ->and($user->belongsToOrganisation($this->organisation))->toBeFalse()
        ->and(OrganisationInvitation::query()->pluck('email')->sort()->values()->all())->toBe(['anna@example.com', 'niemand@example.com']);

    Notification::assertSentOnDemandTimes(OrganisationInvitationNotification::class, 2);
});

it('invites an unknown email with a hashed token and a mail', function () {
    actingAs($this->owner);

    post(route('organisations.members.store', $this->organisation), ['email' => 'Neu@Example.com', 'role' => 'author'])
        ->assertRedirect(membersUrl($this->organisation));

    $invitation = OrganisationInvitation::query()->sole();
    $sentToken = null;

    Notification::assertSentOnDemand(
        OrganisationInvitationNotification::class,
        function (OrganisationInvitationNotification $notification, array $channels, AnonymousNotifiable $notifiable) use (&$sentToken) {
            $sentToken = $notification->token;

            return $notifiable->routes['mail'] === 'neu@example.com';
        },
    );

    expect($invitation->email)->toBe('neu@example.com')
        ->and($invitation->role)->toBe(OrganisationRole::Author)
        ->and($invitation->invited_by)->toBe($this->owner->id)
        ->and($invitation->token)->not->toBe($sentToken)
        ->and($invitation->token)->toBe(OrganisationInvitation::hashToken($sentToken))
        ->and($invitation->expires_at->isFuture())->toBeTrue();

    $mail = (new OrganisationInvitationNotification($invitation, $sentToken))->toMail(new AnonymousNotifiable);

    expect($mail->actionUrl)->toBe(route('invitations.show', $sentToken))
        ->and($mail->subject)->toContain($this->organisation->name);
});

it('reuses an open invitation for the same address with a new token', function () {
    actingAs($this->owner);

    post(route('organisations.members.store', $this->organisation), ['email' => 'neu@example.com', 'role' => 'viewer']);
    $firstToken = OrganisationInvitation::query()->sole()->token;

    post(route('organisations.members.store', $this->organisation), ['email' => 'neu@example.com', 'role' => 'editor']);

    $invitation = OrganisationInvitation::query()->sole();

    expect($invitation->token)->not->toBe($firstToken)
        ->and($invitation->role)->toBe(OrganisationRole::Editor);

    Notification::assertSentOnDemandTimes(OrganisationInvitationNotification::class, 2);
});

it('rejects inviting someone who is already a member', function () {
    $member = User::factory()->create(['email' => 'mitglied@example.com']);
    $this->organisation->users()->attach($member, ['role' => OrganisationRole::Viewer->value]);

    actingAs($this->owner);

    from(membersUrl($this->organisation))
        ->post(route('organisations.members.store', $this->organisation), ['email' => 'MITGLIED@example.com', 'role' => 'owner'])
        ->assertSessionHasErrors(['email' => 'Diese Person ist bereits Mitglied der Organisation.']);

    expect($member->roleIn($this->organisation))->toBe(OrganisationRole::Viewer);
});

it('validates invitations with german messages', function (array $payload, string $field, string $message) {
    actingAs($this->owner);

    from(membersUrl($this->organisation))
        ->post(route('organisations.members.store', $this->organisation), $payload)
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'missing email' => [['role' => 'viewer'], 'email', 'Bitte gib eine E-Mail-Adresse an.'],
    'invalid email' => [['email' => 'keine-adresse', 'role' => 'viewer'], 'email', 'Bitte gib eine gültige E-Mail-Adresse an.'],
    'missing role' => [['email' => 'a@example.com'], 'role', 'Bitte wähle eine Rolle aus.'],
    'unknown role' => [['email' => 'a@example.com', 'role' => 'admin'], 'role', 'Bitte wähle eine gültige Rolle aus.'],
]);

it('changes the role of a member', function () {
    $member = User::factory()->create();
    $this->organisation->users()->attach($member, ['role' => OrganisationRole::Viewer->value]);

    actingAs($this->owner);

    patch(route('organisations.members.update', [$this->organisation, $member]), ['role' => 'editor'])
        ->assertRedirect(membersUrl($this->organisation));

    expect($member->roleIn($this->organisation))->toBe(OrganisationRole::Editor)
        ->and($this->owner->roleIn($this->organisation))->toBe(OrganisationRole::Owner);
});

it('does not let the last owner be demoted, not even by a platform admin', function (bool $asAdmin) {
    actingAs($asAdmin ? User::factory()->admin()->create() : $this->owner);

    from(membersUrl($this->organisation))
        ->patch(route('organisations.members.update', [$this->organisation, $this->owner]), ['role' => 'editor'])
        ->assertSessionHasErrors('member');

    expect($this->owner->roleIn($this->organisation))->toBe(OrganisationRole::Owner);
})->with(['owner' => false, 'platform admin' => true]);

it('lets an owner step down when another owner remains', function () {
    $second = User::factory()->create();
    $this->organisation->users()->attach($second, ['role' => OrganisationRole::Owner->value]);

    actingAs($this->owner);

    patch(route('organisations.members.update', [$this->organisation, $this->owner]), ['role' => 'editor'])
        ->assertSessionHasNoErrors();

    expect($this->owner->roleIn($this->organisation))->toBe(OrganisationRole::Editor);
});

it('removes a member', function () {
    $member = User::factory()->create();
    $this->organisation->users()->attach($member, ['role' => OrganisationRole::Author->value]);

    actingAs($this->owner);

    delete(route('organisations.members.destroy', [$this->organisation, $member]))
        ->assertRedirect(membersUrl($this->organisation));

    expect($member->belongsToOrganisation($this->organisation))->toBeFalse()
        ->and($this->owner->belongsToOrganisation($this->organisation))->toBeTrue();
});

it('does not let the last owner be removed', function () {
    actingAs($this->owner);

    from(membersUrl($this->organisation))
        ->delete(route('organisations.members.destroy', [$this->organisation, $this->owner]))
        ->assertSessionHasErrors('member');

    expect($this->owner->belongsToOrganisation($this->organisation))->toBeTrue();
});

it('sends an owner who leaves back to the organisations', function () {
    $second = User::factory()->create();
    $this->organisation->users()->attach($second, ['role' => OrganisationRole::Owner->value]);

    actingAs($this->owner);

    delete(route('organisations.members.destroy', [$this->organisation, $this->owner]))
        ->assertRedirect(route('organisations.index'));

    expect($this->owner->belongsToOrganisation($this->organisation))->toBeFalse();
});

it('returns 404 for users who are not members of the organisation', function () {
    $stranger = User::factory()->create();

    actingAs($this->owner);

    patch(route('organisations.members.update', [$this->organisation, $stranger]), ['role' => 'editor'])->assertNotFound();
    delete(route('organisations.members.destroy', [$this->organisation, $stranger]))->assertNotFound();
});

it('resends an invitation with a new link and expiry', function () {
    $invitation = OrganisationInvitation::factory()->for($this->organisation)->expired()->create(['email' => 'neu@example.com']);
    $oldToken = $invitation->token;

    actingAs($this->owner);

    post(route('organisations.members.invitations.resend', [$this->organisation, $invitation]))
        ->assertRedirect(membersUrl($this->organisation));

    $invitation->refresh();

    expect($invitation->token)->not->toBe($oldToken)
        ->and($invitation->isPending())->toBeTrue();

    Notification::assertSentOnDemand(OrganisationInvitationNotification::class);
});

it('cancels an invitation', function () {
    $invitation = OrganisationInvitation::factory()->for($this->organisation)->create();

    actingAs($this->owner);

    delete(route('organisations.members.invitations.destroy', [$this->organisation, $invitation]))
        ->assertRedirect(membersUrl($this->organisation));

    expect(OrganisationInvitation::query()->count())->toBe(0);
});

it('does not touch invitations of another organisation', function () {
    $foreign = OrganisationInvitation::factory()->create();

    actingAs($this->owner);

    post(route('organisations.members.invitations.resend', [$this->organisation, $foreign]))->assertNotFound();
    delete(route('organisations.members.invitations.destroy', [$this->organisation, $foreign]))->assertNotFound();

    expect($foreign->fresh())->not->toBeNull();
});

it('keeps a member who may manage members from raising anyone above their own role', function () {
    Gate::before(fn (User $user, string $ability) => $ability === 'manageMembers' ? true : null);

    $editor = User::factory()->create();
    $viewer = User::factory()->create();
    $this->organisation->users()->attach($editor, ['role' => OrganisationRole::Editor->value]);
    $this->organisation->users()->attach($viewer, ['role' => OrganisationRole::Viewer->value]);

    actingAs($editor);

    from(membersUrl($this->organisation))
        ->post(route('organisations.members.store', $this->organisation), ['email' => 'neu@example.com', 'role' => 'owner'])
        ->assertSessionHasErrors(['role' => 'Du kannst niemanden mit einer höheren Rolle als deiner eigenen einladen.']);

    from(membersUrl($this->organisation))
        ->patch(route('organisations.members.update', [$this->organisation, $viewer]), ['role' => 'owner'])
        ->assertSessionHasErrors(['member' => 'Du kannst niemandem eine höhere Rolle als deine eigene geben.']);

    from(membersUrl($this->organisation))
        ->patch(route('organisations.members.update', [$this->organisation, $this->owner]), ['role' => 'viewer'])
        ->assertSessionHasErrors(['member' => 'Du kannst die Rolle von Mitgliedern mit einer höheren Rolle als deiner eigenen nicht ändern.']);

    from(membersUrl($this->organisation))
        ->delete(route('organisations.members.destroy', [$this->organisation, $this->owner]))
        ->assertSessionHasErrors(['member' => 'Du kannst keine Mitglieder mit einer höheren Rolle als deiner eigenen entfernen.']);

    patch(route('organisations.members.update', [$this->organisation, $viewer]), ['role' => 'editor'])->assertSessionHasNoErrors();

    expect($viewer->roleIn($this->organisation))->toBe(OrganisationRole::Editor)
        ->and($this->owner->roleIn($this->organisation))->toBe(OrganisationRole::Owner)
        ->and(OrganisationInvitation::query()->count())->toBe(0);
});

it('limits how many invitations one user sends per hour', function () {
    actingAs($this->owner);

    foreach (range(1, InvitationThrottle::PER_USER_PER_HOUR) as $number) {
        post(route('organisations.members.store', $this->organisation), ['email' => "person{$number}@example.com", 'role' => 'viewer'])
            ->assertSessionHasNoErrors();
    }

    from(membersUrl($this->organisation))
        ->post(route('organisations.members.store', $this->organisation), ['email' => 'eine-zu-viel@example.com', 'role' => 'viewer'])
        ->assertSessionHasErrors(['email' => 'Du hast in kurzer Zeit zu viele Einladungen verschickt. Bitte versuche es in 60 Minuten erneut.']);

    $invitation = OrganisationInvitation::query()->where('email', 'person1@example.com')->sole();

    from(membersUrl($this->organisation))
        ->post(route('organisations.members.invitations.resend', [$this->organisation, $invitation]))
        ->assertSessionHasErrors('invitation');

    expect(OrganisationInvitation::query()->where('email', 'eine-zu-viel@example.com')->exists())->toBeFalse();
    Notification::assertSentOnDemandTimes(OrganisationInvitationNotification::class, InvitationThrottle::PER_USER_PER_HOUR);

    $this->travel(61)->minutes();

    post(route('organisations.members.store', $this->organisation), ['email' => 'eine-zu-viel@example.com', 'role' => 'viewer'])
        ->assertSessionHasNoErrors();
});

it('limits how many invitations an organisation sends per day, across inviters', function () {
    $secondOwner = User::factory()->create();
    $this->organisation->users()->attach($secondOwner, ['role' => OrganisationRole::Owner->value]);

    foreach (range(1, InvitationThrottle::PER_ORGANISATION_PER_DAY) as $number) {
        app(InvitationThrottle::class)->hit($this->owner, $this->organisation);
    }

    actingAs($secondOwner);

    from(membersUrl($this->organisation))
        ->post(route('organisations.members.store', $this->organisation), ['email' => 'neu@example.com', 'role' => 'viewer'])
        ->assertSessionHasErrors(['email' => 'Für diese Organisation wurden heute zu viele Einladungen verschickt. Bitte versuche es morgen erneut.']);

    $other = Organisation::factory()->withOwner($secondOwner)->create();

    post(route('organisations.members.store', $other), ['email' => 'neu@example.com', 'role' => 'viewer'])
        ->assertSessionHasNoErrors();

    Notification::assertSentOnDemandTimes(OrganisationInvitationNotification::class, 1);
});

it('keeps the invitation open and says so when the mail cannot be sent', function () {
    $channels = new ChannelManager(app());
    $channels->extend('mail', fn () => new class
    {
        public function send(mixed $notifiable, mixed $notification): void
        {
            throw new TransportException('The mail server is down.');
        }
    });
    Notification::swap($channels);
    actingAs($this->owner);

    from(membersUrl($this->organisation))
        ->post(route('organisations.members.store', $this->organisation), ['email' => 'neu@example.com', 'role' => OrganisationRole::Editor->value])
        ->assertRedirect(membersUrl($this->organisation))
        ->assertSessionHasErrors(['email' => 'Die Einladung konnte gerade nicht per E-Mail verschickt werden. Sie bleibt offen; versuche es später mit „Erneut senden“.']);

    expect($this->organisation->invitations()->open()->where('email', 'neu@example.com')->exists())->toBeTrue();
});
