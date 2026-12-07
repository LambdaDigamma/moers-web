<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Content\Assets\AssetRepository;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Models\Entry;
use Modules\Content\Models\Revision;
use Modules\Content\Revisions\EntryRevisions;
use Modules\Content\Screens\FixedScreens;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

/**
 * @return array{0: User, 1: Organisation}
 */
function pageMember(OrganisationRole $role): array
{
    $user = User::factory()->create();

    return [$user, Organisation::factory()->withMember($user, $role)->create()];
}

/**
 * @param  array<string, mixed>  $values
 */
function storedPage(Organisation $organisation, array $values = [], bool $published = true, ?User $author = null): Entry
{
    return app(EntryRepository::class)->create($organisation, 'pages', ['title' => 'Programm', ...$values], $published, createdBy: $author?->id);
}

/**
 * Sends the request of one page route, with valid input, as the current user.
 */
function sendPageRequest(string $route, Organisation $organisation, Entry $page): TestResponse
{
    $page->refresh();
    $version = ['version' => $page->version];

    return match ($route) {
        'index' => get(route('organisations.pages.index', $organisation)),
        'create' => get(route('organisations.pages.create', $organisation)),
        'store' => post(route('organisations.pages.store', $organisation), ['title' => 'Neue Seite']),
        'edit' => get(route('organisations.pages.edit', [$organisation, $page->id])),
        'update' => put(route('organisations.pages.update', [$organisation, $page->id]), [...$version, 'values' => ['title' => 'Anders', 'blocks' => []]]),
        'publish' => post(route('organisations.pages.publish', [$organisation, $page->id]), $version),
        'unpublish' => post(route('organisations.pages.unpublish', [$organisation, $page->id]), $version),
        'revisions.store' => post(route('organisations.pages.revisions.store', [$organisation, $page->id]), [...$version, 'message' => 'Stand']),
        'revisions.show' => getJson(route('organisations.pages.revisions.show', [$organisation, $page->id, Revision::query()->where('key', "collections/pages/de/{$page->id}")->latest('id')->value('id')])),
        'restore' => post(route('organisations.pages.restore', [$organisation, $page->id, Revision::query()->where('key', "collections/pages/de/{$page->id}")->latest('id')->value('id')]), $version),
        'discard' => post(route('organisations.pages.discard', [$organisation, $page->id]), $version),
        'destroy' => delete(route('organisations.pages.destroy', [$organisation, $page->id]), $version),
        'screens.update' => put(route('organisations.pages.screens.update', $organisation), ['screen' => 'news', 'page' => $page->id, 'version' => app(FixedScreens::class)->version($organisation, 'news')]),
        'posts.search' => getJson(route('organisations.pages.posts.search', [$organisation, 'q' => 'x'])),
    };
}

dataset('page routes', [
    'index' => ['index', OrganisationRole::Viewer],
    'create' => ['create', OrganisationRole::Author],
    'store' => ['store', OrganisationRole::Author],
    'edit' => ['edit', OrganisationRole::Viewer],
    'update' => ['update', OrganisationRole::Editor],
    'publish' => ['publish', OrganisationRole::Editor],
    'unpublish' => ['unpublish', OrganisationRole::Editor],
    'revisions.store' => ['revisions.store', OrganisationRole::Editor],
    'revisions.show' => ['revisions.show', OrganisationRole::Viewer],
    'restore' => ['restore', OrganisationRole::Editor],
    'discard' => ['discard', OrganisationRole::Editor],
    'destroy' => ['destroy', OrganisationRole::Editor],
    'screens.update' => ['screens.update', OrganisationRole::Editor],
    'posts.search' => ['posts.search', OrganisationRole::Viewer],
]);

it('allows each page route from the lowest role that may use it', function (string $route, OrganisationRole $lowest, OrganisationRole $role) {
    [$user, $organisation] = pageMember($role);
    $page = storedPage($organisation);
    app(EntryRevisions::class)->createRevision($page, $page->version, 'Ausgangsstand');
    actingAs($user);

    $response = sendPageRequest($route, $organisation, $page);

    if ($role->rank() >= $lowest->rank()) {
        expect($response->status())->toBeIn([200, 302])
            ->and(session('errors')?->getBag('default')->all() ?? [])->toBe([]);
    } else {
        $response->assertForbidden();
    }
})->with('page routes')->with([OrganisationRole::Viewer, OrganisationRole::Author, OrganisationRole::Editor, OrganisationRole::Owner]);

it('allows platform admins every page route and keeps outsiders out of all of them', function (string $route) {
    $organisation = Organisation::factory()->create();
    $page = storedPage($organisation);
    app(EntryRevisions::class)->createRevision($page, $page->version);

    actingAs(User::factory()->create());
    sendPageRequest($route, $organisation, $page)->assertForbidden();

    actingAs(User::factory()->admin()->create());
    expect(sendPageRequest($route, $organisation, $page)->status())->toBeIn([200, 302]);
})->with(['index', 'create', 'store', 'edit', 'update', 'publish', 'unpublish', 'revisions.store', 'revisions.show', 'restore', 'discard', 'destroy', 'screens.update', 'posts.search']);

it('lets authors save their own pages, published or not, but not pages by others', function () {
    [$author, $organisation] = pageMember(OrganisationRole::Author);
    $own = storedPage($organisation, published: false, author: $author);
    $others = storedPage($organisation, ['slug' => 'andere'], published: false);
    actingAs($author);

    foreach (['update', 'revisions.store', 'discard'] as $route) {
        expect(sendPageRequest($route, $organisation, $own)->status())->toBe(302)
            ->and(sendPageRequest($route, $organisation, $others)->status())->toBe(403);
    }

    $revisions = app(EntryRevisions::class);
    $own = $revisions->publish($own->refresh(), $own->version);
    $live = $own->data;

    expect(sendPageRequest('update', $organisation, $own)->status())->toBe(302)
        ->and($own->refresh()->data)->toBe($live)
        ->and($revisions->workingCopy($own))->not->toBeNull();
    sendPageRequest('publish', $organisation, $own)->assertForbidden();
});

it('lists the pages with their state in each site and the screens that show them', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Viewer);
    $news = storedPage($organisation, ['title' => 'Neuigkeiten', 'slug' => 'news']);
    $draft = storedPage($organisation, ['title' => 'Entwurf', 'slug' => 'entwurf'], published: false);
    app(EntryRevisions::class)->save($news, ['title' => 'Neuigkeiten!', 'slug' => 'news'], $news->version);
    app(FixedScreens::class)->assign($organisation, 'news', $news->id);
    storedPage(Organisation::factory()->create(), ['title' => 'Fremd']);
    actingAs($user);

    get(route('organisations.pages.index', $organisation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organisations/pages/index')
            ->has('pages', 2)
            ->where('pages.0.id', $news->id)
            ->where('pages.0.title', 'Neuigkeiten')
            ->where('pages.0.sites.0', ['handle' => 'de', 'name' => 'Deutsch', 'status' => 'changed'])
            ->where('pages.0.sites.1.status', 'published')
            ->where('pages.0.screens', ['News-Tab'])
            ->where('pages.1.id', $draft->id)
            ->where('pages.1.sites.0.status', 'draft')
            ->where('screens', [['handle' => 'news', 'label' => 'News-Tab', 'pageId' => $news->id, 'version' => app(FixedScreens::class)->version($organisation, 'news')]])
            ->where('can', ['create' => false, 'assignScreens' => false]));
});

it('tells the list each page\'s version and who may delete it', function (OrganisationRole $role, bool $mayDelete) {
    [$user, $organisation] = pageMember($role);
    $page = storedPage($organisation, ['title' => 'Programm', 'slug' => 'programm']);
    actingAs($user);

    get(route('organisations.pages.index', $organisation))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('pages.0.version', $page->refresh()->version)
            ->where('pages.0.can', ['delete' => $mayDelete]));
})->with([
    'viewers may not' => [OrganisationRole::Viewer, false],
    'authors may not' => [OrganisationRole::Author, false],
    'editors may' => [OrganisationRole::Editor, true],
]);

it('creates a page as a draft of its author and opens its editor', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Author);
    actingAs($user);

    $response = post(route('organisations.pages.store', $organisation), ['title' => 'Anfahrt', 'slug' => 'anfahrt']);

    $page = Entry::query()->ownedBy($organisation)->whereNull('origin_id')->sole();
    $response->assertRedirect(route('organisations.pages.edit', [$organisation, $page->id]));

    expect($page)
        ->published->toBeFalse()
        ->slug->toBe('anfahrt')
        ->created_by->toBe($user->id)
        ->and($page->data)->toBe(['title' => 'Anfahrt'])
        ->and($page->localizations()->sole()->created_by)->toBe($user->id);

    post(route('organisations.pages.store', $organisation), ['title' => '', 'slug' => 'Nicht gültig'])
        ->assertSessionHasErrors(['title']);
});

it('opens the editor in a site with abilities, history and the feeds to pick from', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Editor);
    $page = storedPage($organisation);
    app(EntryRevisions::class)->createRevision($page, $page->version, 'Erster Stand', $user);
    $feed = Feed::factory()->for($organisation)->create(['name' => ['de' => 'Aktuelles', 'en' => 'Latest']]);
    Feed::factory()->create();
    actingAs($user);

    get(route('organisations.pages.edit', [$organisation, $page->id, 'site' => 'en']))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('organisations/pages/edit')
            ->where('entry.site', 'en')
            ->where('entry.originId', $page->id)
            ->where('entry.abilities', ['save' => true, 'publish' => true, 'delete' => true])
            ->where('options.feeds', [['id' => (string) $feed->id, 'title' => 'Latest']])
            ->where('options.pages.0.id', $page->id)
            ->has('history', 0));

    get(route('organisations.pages.edit', [$organisation, $page->id]))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('entry.site', 'de')
            ->where('history.0.message', 'Erster Stand')
            ->where('history.0.author', $user->name));

    get(route('organisations.pages.edit', [$organisation, $page->id, 'site' => 'fr']))->assertNotFound();
    get(route('organisations.pages.edit', [Organisation::factory()->withMember($user, OrganisationRole::Editor)->create(), $page->id]))->assertNotFound();
});

it('saves a published page as a working copy and reports errors by path', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Editor);
    $page = storedPage($organisation);
    $feed = Feed::factory()->for($organisation)->create();
    actingAs($user);

    put(route('organisations.pages.update', [$organisation, $page->id]), [
        'version' => $page->version,
        'values' => ['title' => 'Programm', 'blocks' => [['id' => 'feed', 'type' => 'feed_section', 'enabled' => true, 'layout' => 'list', 'limit' => 0, 'feeds' => [(string) $feed->id]]]],
    ])->assertSessionHasErrors(['blocks.0.limit' => 'Gib eine Zahl von 1 bis 50 ein.']);

    put(route('organisations.pages.update', [$organisation, $page->id]), [
        'version' => $page->version,
        'values' => ['title' => 'Programm 2026', 'blocks' => [['id' => 'feed', 'type' => 'feed_section', 'enabled' => true, 'layout' => 'list', 'limit' => 5, 'feeds' => [(string) $feed->id]]]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($page->refresh()->data['title'])->toBe('Programm')
        ->and(app(EntryRevisions::class)->editable($page)['data']['title'])->toBe('Programm 2026');
});

it('saves the English page as the fields it overrides', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Editor);
    $page = storedPage($organisation, published: false);
    $english = app(EntryRepository::class)->localization($page, 'en');
    actingAs($user);

    put(route('organisations.pages.update', [$organisation, $page->id]), ['version' => $english->version, 'site' => 'en', 'values' => ['title' => 'Programme']])
        ->assertSessionHasNoErrors();

    expect($english->refresh()->data)->toBe(['title' => 'Programme'])
        ->and($page->refresh()->data['title'])->toBe('Programm');
});

it('refuses a save against an older version with the stale banner and keeps the page', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Editor);
    $page = storedPage($organisation, published: false);
    $revision = app(EntryRevisions::class)->createRevision($page, $page->version);
    app(EntryRepository::class)->save($page, ['title' => 'Von anderswo'], $page->version);
    actingAs($user);

    put(route('organisations.pages.update', [$organisation, $page->id]), ['version' => 1, 'values' => ['title' => 'Meins']])
        ->assertRedirect()
        ->assertSessionHasErrors(['stale_entry' => 'Diese Seite wurde inzwischen geändert – bitte neu laden.']);

    post(route('organisations.pages.publish', [$organisation, $page->id]), ['version' => 1])
        ->assertSessionHasErrors(['stale_entry']);

    post(route('organisations.pages.restore', [$organisation, $page->id, $revision->id]), ['version' => 1])
        ->assertSessionHasErrors(['stale_entry'])
        ->assertInertiaFlashMissing('_inertiaui_modal_close');

    expect($page->refresh()->data['title'])->toBe('Von anderswo')
        ->and($page->published)->toBeFalse();
});

it('returns historical field validation errors without closing the revision modal', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Editor);
    $page = storedPage($organisation, ['title' => 'Vorher', 'slug' => 'alt'], published: false);
    $revision = app(EntryRevisions::class)->createRevision($page, $page->version);
    $page = app(EntryRepository::class)->save($page, ['title' => 'Nachher', 'slug' => 'aktuell'], $page->version);
    storedPage($organisation, ['slug' => 'alt'], published: false);
    $version = $page->version;
    $editorUrl = route('organisations.pages.edit', [$organisation, $page->id]);
    actingAs($user)->from($editorUrl);

    post(route('organisations.pages.restore', [$organisation, $page->id, $revision->id]), ['version' => $version])
        ->assertRedirect($editorUrl)
        ->assertSessionHasErrors(['slug' => 'Ein anderer Eintrag in dieser Sprache hat schon diese URL.'])
        ->assertInertiaFlashMissing('_inertiaui_modal_close');

    get($editorUrl)->assertInertia(fn (Assert $editor) => $editor
        ->where('errors.slug', 'Ein anderer Eintrag in dieser Sprache hat schon diese URL.')
        ->where('entry.values.title', 'Nachher')
        ->where('entry.values.slug', 'aktuell')
        ->where('entry.version', $version));
});

it('shows a revision read-only without touching the working copy', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Editor);
    $revisions = app(EntryRevisions::class);
    $page = storedPage($organisation, ['title' => 'Vorher']);
    $stored = $revisions->createRevision($page, $page->version, 'Ausgangsstand');
    $page = $revisions->save($page->refresh(), ['title' => 'Nachher'], $page->version);
    $other = storedPage($organisation, ['slug' => 'andere']);
    actingAs($user);

    getJson(route('organisations.pages.revisions.show', [$organisation, $page->id, $stored->id]))
        ->assertOk()
        ->assertJsonPath('data.values.title', 'Vorher')
        ->assertJsonPath('data.hasWorkingCopy', false)
        ->assertJsonPath('data.abilities', ['save' => false, 'publish' => false, 'delete' => false]);

    get(route('organisations.pages.revisions.show', [$organisation, $page->id, $stored->id]))
        ->assertSuccessful()
        ->assertModal('organisations/pages/revision', route('organisations.pages.edit', [$organisation, $page->id], false))
        ->assertInertia(fn (Assert $modal) => $modal
            ->where('entry.values.title', 'Vorher')
            ->where('entry.abilities.save', false)
            ->where('revision.id', $stored->id)
            ->where('revision.message', 'Ausgangsstand')
            ->where('organisation', $organisation->slug)
            ->where('canRestore', true)
            ->has('options'));

    expect($revisions->editable($page->refresh())['data']['title'])->toBe('Nachher');
    getJson(route('organisations.pages.revisions.show', [$organisation, $other->id, $stored->id]))->assertNotFound();
    getJson(route('organisations.pages.revisions.show', [$organisation, $page->id, $stored->id, 'site' => 'en']))->assertNotFound();
});

it('opens a localized revision for a viewer without offering restore', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Viewer);
    $page = storedPage($organisation);
    $english = app(EntryRepository::class)->localization($page, 'en');
    $revision = app(EntryRevisions::class)->createRevision($english, $english->version, 'English');
    actingAs($user);

    get(route('organisations.pages.revisions.show', [$organisation, $page->id, $revision->id, 'site' => 'en']))
        ->assertSuccessful()
        ->assertModal('organisations/pages/revision', route('organisations.pages.edit', [$organisation, $page->id, 'site' => 'en'], false))
        ->assertInertia(fn (Assert $modal) => $modal
            ->where('entry.site', 'en')
            ->where('entry.originId', $page->id)
            ->where('canRestore', false));
});

it('publishes with a message, takes a page offline, restores a revision and discards changes', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Editor);
    $page = storedPage($organisation, published: false);
    actingAs($user);

    post(route('organisations.pages.publish', [$organisation, $page->id]), ['version' => $page->version, 'message' => 'Erste Fassung'])->assertSessionHasNoErrors();
    $publish = Revision::query()->where('key', "collections/pages/de/{$page->id}")->sole();

    expect($page->refresh()->published)->toBeTrue()
        ->and($publish->message)->toBe('Erste Fassung')
        ->and($publish->user)->toBe($user->id);

    put(route('organisations.pages.update', [$organisation, $page->id]), ['version' => $page->version, 'values' => ['title' => 'Zweite Fassung']])->assertSessionHasNoErrors();
    post(route('organisations.pages.discard', [$organisation, $page->id]), ['version' => $page->refresh()->version])->assertSessionHasNoErrors();

    expect(app(EntryRevisions::class)->workingCopy($page))->toBeNull();

    post(route('organisations.pages.restore', [$organisation, $page->id, $publish->id]), ['version' => $page->refresh()->version])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('_inertiaui_modal_close', 'all');
    post(route('organisations.pages.unpublish', [$organisation, $page->id]), ['version' => $page->refresh()->version])->assertSessionHasNoErrors();

    expect($page->refresh()->published)->toBeFalse()
        ->and(Revision::query()->where('key', "collections/pages/de/{$page->id}")->pluck('action')->map->value->all())->toBe(['publish', 'unpublish']);

    post(route('organisations.pages.restore', [$organisation, storedPage($organisation, ['slug' => 'x'])->id, $publish->id]), ['version' => 1])->assertNotFound();
});

it('tells the editor which sites have saved changes that are not published yet', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Editor);
    $page = storedPage($organisation);
    app(EntryRevisions::class)->save($page, ['title' => 'Programm!'], $page->version);
    actingAs($user);

    get(route('organisations.pages.edit', [$organisation, $page->id, 'site' => 'en']))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('entry.sites.0.handle', 'de')
            ->where('entry.sites.0.hasWorkingCopy', true)
            ->where('entry.sites.1.handle', 'en')
            ->where('entry.sites.1.hasWorkingCopy', false));
});

it('takes every site of a page offline with the original and publishes a translation only after it', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Editor);
    $page = storedPage($organisation);
    $english = app(EntryRepository::class)->localization($page, 'en');
    actingAs($user);

    post(route('organisations.pages.unpublish', [$organisation, $page->id]), ['version' => $page->version])->assertSessionHasNoErrors();

    expect($english->refresh()->published)->toBeFalse();

    post(route('organisations.pages.publish', [$organisation, $page->id]), ['version' => $english->version, 'site' => 'en'])
        ->assertSessionHasErrors(['page' => 'Veröffentliche zuerst die Seite in Deutsch.']);

    get(route('organisations.pages.edit', [$organisation, $page->id, 'site' => 'en']))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('entry.sites.0.isOrigin', true)
            ->where('entry.sites.0.published', false));

    expect($english->refresh()->published)->toBeFalse();
});

it('refuses to delete a page while a screen or another page points to it', function () {
    config(['media-library.disk_name' => 'media']);
    Storage::fake('media');
    [$user, $organisation] = pageMember(OrganisationRole::Editor);
    $page = storedPage($organisation, ['slug' => 'ziel']);
    app(FixedScreens::class)->assign($organisation, 'news', $page->id);
    actingAs($user);

    delete(route('organisations.pages.destroy', [$organisation, $page->id]), ['version' => $page->version])->assertSessionHasErrors(['page']);

    app(FixedScreens::class)->assign($organisation, 'news', null);
    $image = app(AssetRepository::class)->upload($organisation, 'pages', UploadedFile::fake()->image('banner.jpg'));
    $linking = storedPage($organisation, ['slug' => 'quelle', 'blocks' => [['id' => 'b', 'type' => 'banner', 'enabled' => true, 'image' => $image->path, 'title' => 'Hin', 'link' => "entry::{$page->id}"]]]);

    delete(route('organisations.pages.destroy', [$organisation, $page->id]), ['version' => $page->version])->assertSessionHasErrors(['page']);

    app(EntryRepository::class)->save($linking, ['title' => 'Programm', 'slug' => 'quelle', 'blocks' => []], $linking->version);

    delete(route('organisations.pages.destroy', [$organisation, $page->id]), ['version' => $page->version])
        ->assertRedirect(route('organisations.pages.index', $organisation))
        ->assertSessionHasNoErrors();

    expect(Entry::withTrashed()->find($page->id)->trashed())->toBeTrue()
        ->and(Entry::query()->where('origin_id', $page->id)->exists())->toBeFalse();
});

it('assigns a page to the News screen and clears it again', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Editor);
    $page = storedPage($organisation);
    $foreign = storedPage(Organisation::factory()->create());
    $screens = app(FixedScreens::class);
    $assign = fn (array $data) => put(route('organisations.pages.screens.update', $organisation), [...$data, 'version' => $screens->version($organisation, 'news')]);
    actingAs($user);

    $assign(['screen' => 'news', 'page' => $page->id])->assertSessionHasNoErrors();

    expect($screens->assignedId($organisation, 'news'))->toBe($page->id)
        ->and($screens->page($organisation, 'news', 'en')->origin_id)->toBe($page->id);

    $assign(['screen' => 'news', 'page' => $foreign->id])->assertSessionHasErrors(['page']);
    $assign(['screen' => 'home', 'page' => $page->id])->assertSessionHasErrors(['screen']);
    $assign(['screen' => 'news', 'page' => null])->assertSessionHasNoErrors();

    expect($screens->assignedId($organisation, 'news'))->toBeNull();
});

it('refuses an assignment made against an older version of it', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Editor);
    $page = storedPage($organisation);
    $other = storedPage($organisation, ['slug' => 'andere']);
    $screens = app(FixedScreens::class);
    $seen = $screens->version($organisation, 'news');
    $screens->assign($organisation, 'news', $other->id);
    actingAs($user);

    put(route('organisations.pages.screens.update', $organisation), ['screen' => 'news', 'page' => $page->id, 'version' => $seen])
        ->assertSessionHasErrors(['stale_entry' => 'Die Zuordnung wurde inzwischen geändert – bitte neu laden.']);
    put(route('organisations.pages.screens.update', $organisation), ['screen' => 'news', 'page' => $page->id])
        ->assertSessionHasErrors(['version']);

    expect($screens->assignedId($organisation, 'news'))->toBe($other->id);
});

it('searches the posts of the organisation\'s feeds', function () {
    [$user, $organisation] = pageMember(OrganisationRole::Viewer);
    $feed = Feed::factory()->for($organisation)->create();
    $post = festivalPost($feed, ['title' => ['de' => 'Sommerfest im Park']]);
    festivalPost(Feed::factory()->create(), ['title' => ['de' => 'Sommerfest anderswo']]);
    actingAs($user);

    getJson(route('organisations.pages.posts.search', [$organisation, 'q' => 'sommer']))
        ->assertOk()
        ->assertExactJson(['data' => [['id' => (string) $post->id, 'title' => 'Sommerfest im Park', 'published' => true]]]);
});
