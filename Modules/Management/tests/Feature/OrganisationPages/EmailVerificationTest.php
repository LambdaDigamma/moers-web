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

it('sends unverified members to the verification notice for every members-only page', function () {
    $user = User::factory()->unverified()->create();
    $organisation = Organisation::factory()->withOwner($user)->create();

    actingAs($user);

    get(route('organisations.members.index', $organisation))->assertRedirect(route('verification.notice'));
    get(route('organisations.settings.edit', $organisation))->assertRedirect(route('verification.notice'));
    get(route('organisations.feeds.index', $organisation))->assertRedirect(route('verification.notice'));
    get(route('organisations.news-tab.index', $organisation))->assertRedirect(route('verification.notice'));
    get(route('organisations.posts.create', $organisation))->assertRedirect(route('verification.notice'));
});

it('shows unverified members the public tabs', function () {
    $user = User::factory()->unverified()->create();
    $organisation = Organisation::factory()->withOwner($user)->create();

    actingAs($user);

    get(route('organisations.show', $organisation))->assertSuccessful();
    get(route('organisations.posts.index', $organisation))->assertSuccessful();
});

it('asks unverified platform admins to verify too', function () {
    actingAs(User::factory()->admin()->unverified()->create());

    get(route('organisations.settings.edit', Organisation::factory()->create()))->assertRedirect(route('verification.notice'));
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

it('returns to the members-only page that asked for verification', function () {
    $user = User::factory()->unverified()->create();
    $organisation = Organisation::factory()->withMember($user, OrganisationRole::Editor)->create();

    actingAs($user);

    get(route('organisations.feeds.index', $organisation))->assertRedirect(route('verification.notice'));

    get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]))
        ->assertRedirect(route('organisations.feeds.index', $organisation));

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    get(route('organisations.feeds.index', $organisation))->assertSuccessful();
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
