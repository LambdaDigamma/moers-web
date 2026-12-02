<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

it('sends unverified members to the verification notice for every cms page', function () {
    $user = User::factory()->unverified()->create();
    $organisation = Organisation::factory()->withOwner($user)->create();

    actingAs($user);

    get(route('cms.index'))->assertRedirect(route('verification.notice'));
    get(route('cms.dashboard', $organisation))->assertRedirect(route('verification.notice'));
    get(route('cms.members.index', $organisation))->assertRedirect(route('verification.notice'));
    get(route('cms.settings.edit', $organisation))->assertRedirect(route('verification.notice'));
});

it('asks unverified platform admins to verify too', function () {
    actingAs(User::factory()->admin()->unverified()->create());

    get(route('cms.index'))->assertRedirect(route('verification.notice'));
});

it('resends the verification mail from the notice', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    actingAs($user);

    get(route('verification.notice'))->assertSuccessful();

    from(route('verification.notice'))
        ->post(route('verification.send'))
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('status', 'verification-link-sent');

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('returns to the cms page that asked for verification', function () {
    $user = User::factory()->unverified()->create();
    $organisation = Organisation::factory()->withMember($user, OrganisationRole::Editor)->create();

    actingAs($user);

    get(route('cms.dashboard', $organisation))->assertRedirect(route('verification.notice'));

    get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]))
        ->assertRedirect(route('cms.dashboard', $organisation));

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    get(route('cms.dashboard', $organisation))->assertSuccessful();
});

it('sends a verification mail when someone registers', function () {
    Notification::fake();

    post(route('register'), [
        'name' => 'Neue Person',
        'email' => 'neu@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    Notification::assertSentTo(User::query()->where('email', 'neu@example.com')->sole(), VerifyEmail::class);
});
