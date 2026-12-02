<?php

use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\Management\Models\OrganisationInvitation;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(function () {
    $this->token = Str::random(64);
    $this->organisation = Organisation::factory()->create(['name' => 'Moers Kultur']);
    $this->invitation = OrganisationInvitation::factory()
        ->for($this->organisation)
        ->withToken($this->token)
        ->role(OrganisationRole::Editor)
        ->create(['email' => 'neu@example.com']);
});

it('shows the invitation to guests and remembers it for after signing in', function () {
    get(route('cms.invitations.show', $this->token))
        ->assertSuccessful()
        ->assertSessionHas('url.intended', route('cms.invitations.show', $this->token))
        ->assertInertia(fn (Assert $page) => $page
            ->component('cms/invitation')
            ->where('invitation.organisationName', 'Moers Kultur')
            ->where('invitation.role.value', 'editor')
            ->where('invitation.email', 'neu@example.com')
            ->where('invitation.status', 'pending')
            ->where('signedInEmail', null)
            ->where('isForSignedInUser', false));
});

it('returns 404 for unknown tokens', function () {
    get(route('cms.invitations.show', Str::random(64)))->assertNotFound();

    actingAs(User::factory()->create());
    post(route('cms.invitations.accept', Str::random(64)))->assertNotFound();
});

it('requires signing in to accept', function () {
    post(route('cms.invitations.accept', $this->token))->assertRedirect(route('login'));

    expect($this->invitation->fresh()->isAccepted())->toBeFalse();
});

it('lets the invited person accept and become a member with the invited role', function () {
    $user = User::factory()->create(['email' => 'Neu@Example.com']);

    actingAs($user);

    get(route('cms.invitations.show', $this->token))
        ->assertInertia(fn (Assert $page) => $page->where('isForSignedInUser', true));

    post(route('cms.invitations.accept', $this->token))
        ->assertRedirect(route('cms.dashboard', $this->organisation))
        ->assertInertiaFlash('success', 'Willkommen bei Moers Kultur!');

    expect($user->roleIn($this->organisation))->toBe(OrganisationRole::Editor)
        ->and($this->invitation->fresh()->isAccepted())->toBeTrue();
});

it('lets a new user register and come back to the invitation', function () {
    get(route('cms.invitations.show', $this->token));

    post(route('register'), [
        'name' => 'Neue Person',
        'email' => 'neu@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('cms.invitations.show', $this->token));

    post(route('cms.invitations.accept', $this->token))
        ->assertRedirect(route('cms.dashboard', $this->organisation));

    expect(User::query()->where('email', 'neu@example.com')->sole()->roleIn($this->organisation))->toBe(OrganisationRole::Editor);
});

it('refuses a user signed in with another email', function () {
    $user = User::factory()->create(['email' => 'andere@example.com']);

    actingAs($user);

    get(route('cms.invitations.show', $this->token))
        ->assertInertia(fn (Assert $page) => $page
            ->where('signedInEmail', 'andere@example.com')
            ->where('isForSignedInUser', false));

    from(route('cms.invitations.show', $this->token))
        ->post(route('cms.invitations.accept', $this->token))
        ->assertSessionHasErrors(['invitation' => 'Diese Einladung gilt für eine andere E-Mail-Adresse. Melde dich mit der eingeladenen Adresse an.']);

    expect($user->belongsToOrganisation($this->organisation))->toBeFalse()
        ->and($this->invitation->fresh()->isAccepted())->toBeFalse();
});

it('refuses expired invitations', function () {
    $this->invitation->forceFill(['expires_at' => now()->subMinute()])->save();
    $user = User::factory()->create(['email' => 'neu@example.com']);

    actingAs($user);

    get(route('cms.invitations.show', $this->token))
        ->assertInertia(fn (Assert $page) => $page->where('invitation.status', 'expired'));

    from(route('cms.invitations.show', $this->token))
        ->post(route('cms.invitations.accept', $this->token))
        ->assertSessionHasErrors(['invitation' => 'Diese Einladung ist abgelaufen. Bitte lass dir eine neue schicken.']);

    expect($user->belongsToOrganisation($this->organisation))->toBeFalse();
});

it('accepts each invitation only once', function () {
    $user = User::factory()->create(['email' => 'neu@example.com']);

    actingAs($user);
    post(route('cms.invitations.accept', $this->token))->assertSessionHasNoErrors();

    $user->membershipIn($this->organisation)->update(['role' => OrganisationRole::Viewer]);

    from(route('cms.invitations.show', $this->token))
        ->post(route('cms.invitations.accept', $this->token))
        ->assertSessionHasErrors(['invitation' => 'Diese Einladung wurde bereits angenommen.']);

    expect($user->roleIn($this->organisation))->toBe(OrganisationRole::Viewer);
});

it('keeps the role of someone who is already a member', function () {
    $user = User::factory()->create(['email' => 'neu@example.com']);
    $this->organisation->users()->attach($user, ['role' => OrganisationRole::Owner->value]);

    actingAs($user);

    post(route('cms.invitations.accept', $this->token))->assertSessionHasNoErrors();

    expect($user->roleIn($this->organisation))->toBe(OrganisationRole::Owner)
        ->and($this->invitation->fresh()->isAccepted())->toBeTrue();
});
