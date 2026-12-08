<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Events\Models\Event;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

it('redirects guests away from protected organisation pages', function () {
    $organisation = Organisation::factory()->create([
        'slug' => 'test-organisation',
    ]);

    get(route('organisations.create'))
        ->assertRedirect('/login');

    get(route('organisations.edit', $organisation))
        ->assertRedirect('/login');
});

it('shows public organisation pages without authentication', function () {
    $organisation = Organisation::factory()->create([
        'name' => 'Moers Kultur',
        'slug' => 'moers-kultur',
    ]);

    get(route('organisations.index'))
        ->assertSuccessful();

    get(route('organisations.show', $organisation))
        ->assertSuccessful();
});

it('shows an organisation\'s contact, next events and latest posts on its overview', function () {
    $organisation = Organisation::factory()->create(['email' => 'info@kultur.example', 'city' => 'Moers']);
    $next = Event::factory()->for($organisation)->published()->create(['name' => 'Konzert', 'start_date' => now()->addDays(2), 'end_date' => null]);
    Event::factory()->for($organisation)->published()->create(['start_date' => now()->subWeek(), 'end_date' => now()->subWeek()->addHours(2)]);
    Event::factory()->for($organisation)->notPublished()->create(['start_date' => now()->addDay()]);
    Event::factory()->published()->create(['start_date' => now()->addDay()]);
    $post = Post::factory()->for($organisation)->published()->create(['title' => 'Neues Programm']);
    Post::factory()->for($organisation)->notPublished()->create();

    get(route('organisations.show', $organisation))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organisations/show-organisation')
            ->where('contact.email', 'info@kultur.example')
            ->where('contact.city', 'Moers')
            ->has('upcomingEvents', 1)
            ->where('upcomingEvents.0.id', $next->id)
            ->has('latestPosts', 1)
            ->where('latestPosts.0.id', $post->id));
});

it('lets only platform admins create organisations', function () {
    actingAs(User::factory()->create());

    get(route('organisations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canCreate', false));
    get(route('organisations.create'))->assertForbidden();
    post(route('organisations.store'), ['name' => 'Neuer Verein', 'slug' => 'neuer-verein'])->assertForbidden();

    expect(Organisation::query()->where('slug', 'neuer-verein')->exists())->toBeFalse();
});

it('creates an organisation without making the platform admin a member', function () {
    $admin = User::factory()->admin()->create();

    actingAs($admin);

    get(route('organisations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canCreate', true));
    get(route('organisations.create'))->assertSuccessful();

    post(route('organisations.store'), ['name' => 'Neuer Verein', 'slug' => 'neuer-verein'])
        ->assertRedirect(route('organisations.members.index', 'neuer-verein'));

    $organisation = Organisation::query()->where('slug', 'neuer-verein')->sole();

    expect($organisation->memberships()->count())->toBe(0)
        ->and($admin->belongsToOrganisation($organisation))->toBeFalse();
});
