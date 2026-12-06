<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;
use Modules\News\Models\Publication;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

beforeEach(function () {
    app()->setLocale('de');
    $this->editor = User::factory()->create();
    $this->organisation = Organisation::factory()->withMember($this->editor, OrganisationRole::Editor)->create();
});

test('members list only their organisation\'s feeds', function () {
    $own = Feed::factory()->for($this->organisation)->create(['name' => ['de' => 'Eigener Feed']]);
    Feed::factory()->create(['name' => ['de' => 'Fremder Feed']]);
    actingAs($this->editor);

    get(route('organisations.feeds.index', $this->organisation))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organisations/feeds/index')
            ->has('feeds.data', 1)
            ->where('feeds.data.0.id', $own->id)
            ->where('canArrange', true));
});

test('viewers and authors see the feeds but cannot change them', function (OrganisationRole $role) {
    $member = User::factory()->create();
    $this->organisation->users()->attach($member, ['role' => $role->value]);
    $feed = Feed::factory()->for($this->organisation)->create();
    actingAs($member);

    get(route('organisations.feeds.index', $this->organisation))->assertSuccessful()->assertInertia(fn (Assert $page) => $page->where('canArrange', false));
    get(route('organisations.feeds.create', $this->organisation))->assertForbidden();
    get(route('organisations.feeds.edit', [$this->organisation, $feed->id]))->assertForbidden();
    post(route('organisations.feeds.store', $this->organisation), ['name' => 'Neu', 'identifier' => 'neu'])->assertForbidden();
    put(route('organisations.feeds.update', [$this->organisation, $feed->id]), ['name' => 'Neu'])->assertForbidden();
    delete(route('organisations.feeds.destroy', [$this->organisation, $feed->id]))->assertForbidden();
    post(route('organisations.feeds.restore', [$this->organisation, $feed->id]))->assertForbidden();
})->with([OrganisationRole::Viewer, OrganisationRole::Author]);

test('people outside the organisation do not get in', function () {
    actingAs(User::factory()->create());

    get(route('organisations.feeds.index', $this->organisation))->assertForbidden();
});

test('editors create, rename, delete and restore their feeds', function () {
    actingAs($this->editor);

    post(route('organisations.feeds.store', $this->organisation), [
        'name' => 'Stadtmeldungen',
        'identifier' => 'stadtmeldungen',
    ])->assertRedirect();

    $feed = Feed::query()->byIdentifier('stadtmeldungen')->sole();

    expect($feed->name)->toBe('Stadtmeldungen')
        ->and($feed->organisation->is($this->organisation))->toBeTrue();

    put(route('organisations.feeds.update', [$this->organisation, $feed->id]), [
        'name' => 'Aktuelle Stadtmeldungen',
        'identifier' => 'anderer-identifier',
    ])->assertRedirect();

    $feed->refresh();

    expect($feed->name)->toBe('Aktuelle Stadtmeldungen')
        ->and($feed->identifier)->toBe('stadtmeldungen');

    delete(route('organisations.feeds.destroy', [$this->organisation, $feed->id]))->assertRedirect(route('organisations.feeds.index', $this->organisation));

    expect($feed->refresh()->deleted_at)->not->toBeNull();

    post(route('organisations.feeds.restore', [$this->organisation, $feed->id]))->assertRedirect();

    expect($feed->refresh()->deleted_at)->toBeNull();
});

test('editors attach, detach and reorder feed posts without duplicate publications', function () {
    $feed = Feed::factory()->for($this->organisation)->create(['name' => ['de' => 'Stadtmeldungen']]);
    $posts = Post::factory()->count(3)->for($this->organisation)->create();
    actingAs($this->editor);

    put(route('organisations.feeds.update', [$this->organisation, $feed->id]), [
        'name' => 'Stadtmeldungen',
        'posts' => [
            ['id' => $posts[0]->id, 'order' => 2],
            ['id' => $posts[1]->id, 'order' => 0],
            ['id' => $posts[1]->id, 'order' => 1],
        ],
    ])->assertSessionHasNoErrors();

    expect(Publication::query()->where('feed_id', $feed->id)->count())->toBe(2)
        ->and(Publication::query()->where('feed_id', $feed->id)->where('post_id', $posts[0]->id)->value('order'))->toBe(2)
        ->and(Publication::query()->where('feed_id', $feed->id)->where('post_id', $posts[1]->id)->value('order'))->toBe(0);

    put(route('organisations.feeds.update', [$this->organisation, $feed->id]), [
        'name' => 'Stadtmeldungen',
        'posts' => [
            ['id' => $posts[1]->id, 'order' => 4],
            ['id' => $posts[2]->id, 'order' => 1],
        ],
    ])->assertSessionHasNoErrors();

    expect(Publication::query()->where('feed_id', $feed->id)->pluck('order', 'post_id')->all())
        ->toEqualCanonicalizing([$posts[1]->id => 4, $posts[2]->id => 1]);
});

test('a feed takes only the organisation\'s posts, but keeps the posts of others it has', function () {
    $feed = Feed::factory()->for($this->organisation)->create();
    $foreignInFeed = Post::factory()->create();
    $feed->posts()->attach($foreignInFeed->id, ['order' => 0]);
    $foreign = Post::factory()->create();
    actingAs($this->editor);

    put(route('organisations.feeds.update', [$this->organisation, $feed->id]), [
        'name' => 'Feed',
        'posts' => [['id' => $foreign->id, 'order' => 0]],
    ])->assertSessionHasErrors('posts.0.id');

    put(route('organisations.feeds.update', [$this->organisation, $feed->id]), [
        'name' => 'Feed',
        'posts' => [['id' => $foreignInFeed->id, 'order' => 0]],
    ])->assertSessionHasNoErrors();

    expect($feed->posts()->withNotPublished()->pluck('posts.id')->all())->toBe([$foreignInFeed->id]);
});

test('the feeds of another organisation are not found', function () {
    $foreign = Feed::factory()->create(['name' => ['de' => 'Fremd']]);
    actingAs($this->editor);

    get(route('organisations.feeds.edit', [$this->organisation, $foreign->id]))->assertNotFound();
    put(route('organisations.feeds.update', [$this->organisation, $foreign->id]), ['name' => 'Gekapert'])->assertNotFound();
    delete(route('organisations.feeds.destroy', [$this->organisation, $foreign->id]))->assertNotFound();

    expect($foreign->refresh()->name)->toBe('Fremd')
        ->and($foreign->deleted_at)->toBeNull();
});
