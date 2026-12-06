<?php

use App\Models\User;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Screens\FixedScreens;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;
use Modules\News\Models\NewsSection;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

beforeEach(function () {
    $this->editor = User::factory()->create();
    $this->organisation = Organisation::factory()->withMember($this->editor, OrganisationRole::Editor)->create();
    $this->feed = Feed::factory()->for($this->organisation)->create(['name' => ['de' => 'Neuigkeiten', 'en' => 'News']]);
});

function newsSectionInput(array $overrides = []): array
{
    return [
        'key' => 'neuigkeiten',
        'title' => 'Aus dem Verein',
        'show_title' => true,
        'layout' => 'list',
        'item_limit' => 8,
        'manual_order' => false,
        'link_title' => null,
        'link_url' => null,
        'is_active' => true,
        'feed_ids' => [],
        ...$overrides,
    ];
}

it('leads from the news tab to the pages when no page is the News screen', function () {
    NewsSection::factory()->for($this->organisation)->showing($this->feed)->create(['key' => 'latest']);
    actingAs($this->editor);

    get(route('organisations.news-tab.index', $this->organisation))
        ->assertRedirect(route('organisations.pages.index', $this->organisation));
});

it('leads from the news tab to the editor of the page the News screen shows', function () {
    $page = app(EntryRepository::class)->create($this->organisation, 'pages', ['title' => 'News'], published: true);
    app(FixedScreens::class)->assign($this->organisation, 'news', $page->id);
    actingAs($this->editor);

    get(route('organisations.news-tab.index', $this->organisation))
        ->assertRedirect(route('organisations.pages.edit', [$this->organisation, $page->id]));
});

it('creates a section at the end of the tab with its feeds', function () {
    NewsSection::factory()->for($this->organisation)->create(['position' => 4]);
    $second = Feed::factory()->for($this->organisation)->create();
    actingAs($this->editor);

    post(route('organisations.news-tab.store', $this->organisation), newsSectionInput(['feed_ids' => [$second->id, $this->feed->id]]))
        ->assertRedirect(route('organisations.news-tab.index', $this->organisation))
        ->assertSessionHasNoErrors();

    $section = NewsSection::query()->where('key', 'neuigkeiten')->sole();
    expect($section->organisation->is($this->organisation))->toBeTrue()
        ->and($section->position)->toBe(5)
        ->and($section->getTranslation('title', 'de'))->toBe('Aus dem Verein')
        ->and($section->feeds->modelKeys())->toBe([$second->id, $this->feed->id]);
});

it('changes a section and clears its title', function () {
    $section = NewsSection::factory()->for($this->organisation)->showing($this->feed)->create(['key' => 'latest', 'title' => ['de' => 'Alt', 'en' => 'Old']]);
    actingAs($this->editor);

    put(route('organisations.news-tab.update', [$this->organisation, $section->id]), newsSectionInput([
        'key' => 'latest',
        'title' => '',
        'layout' => 'grid',
        'item_limit' => 12,
        'is_active' => false,
        'link_title' => 'Mehr',
        'link_url' => 'https://example.com/mehr',
        'feed_ids' => [$this->feed->id],
    ]))->assertSessionHasNoErrors();

    $section->refresh();
    expect($section->getTranslations('title'))->toBe([])
        ->and($section->layout->value)->toBe('grid')
        ->and($section->item_limit)->toBe(12)
        ->and($section->is_active)->toBeFalse()
        ->and($section->link())->toBe(['title' => 'Mehr', 'url' => 'https://example.com/mehr']);
});

it('rejects feeds of another organisation, a manual order over several feeds and a taken key', function () {
    NewsSection::factory()->for($this->organisation)->create(['key' => 'taken']);
    $foreign = Feed::factory()->create();
    $second = Feed::factory()->for($this->organisation)->create();
    actingAs($this->editor);

    post(route('organisations.news-tab.store', $this->organisation), newsSectionInput(['feed_ids' => [$foreign->id]]))
        ->assertSessionHasErrors('feed_ids.0');
    post(route('organisations.news-tab.store', $this->organisation), newsSectionInput(['manual_order' => true, 'feed_ids' => [$this->feed->id, $second->id]]))
        ->assertSessionHasErrors('manual_order');
    post(route('organisations.news-tab.store', $this->organisation), newsSectionInput(['key' => 'taken', 'feed_ids' => [$this->feed->id]]))
        ->assertSessionHasErrors('key');
    post(route('organisations.news-tab.store', $this->organisation), newsSectionInput(['item_limit' => NewsSection::MAX_ITEMS + 1, 'feed_ids' => [$this->feed->id]]))
        ->assertSessionHasErrors('item_limit');

    expect(NewsSection::query()->ownedBy($this->organisation)->count())->toBe(1);
});

it('reorders the sections of the tab', function () {
    [$first, $second, $third] = collect(range(0, 2))->map(fn (int $position) => NewsSection::factory()->for($this->organisation)->create(['position' => $position]));
    actingAs($this->editor);

    put(route('organisations.news-tab.reorder', $this->organisation), ['section_ids' => [$third->id, $first->id, $second->id]])
        ->assertSessionHasNoErrors();

    expect(NewsSection::query()->ownedBy($this->organisation)->inTabOrder()->pluck('id')->all())->toBe([$third->id, $first->id, $second->id]);
});

it('only reorders with the complete list of the organisation\'s sections', function () {
    $own = NewsSection::factory()->for($this->organisation)->create();
    $foreign = NewsSection::factory()->create(['position' => 7]);
    actingAs($this->editor);

    put(route('organisations.news-tab.reorder', $this->organisation), ['section_ids' => [$foreign->id, $own->id]])
        ->assertSessionHasErrors('section_ids');

    expect($foreign->refresh()->position)->toBe(7);
});

it('removes a section', function () {
    $section = NewsSection::factory()->for($this->organisation)->showing($this->feed)->create();
    actingAs($this->editor);

    delete(route('organisations.news-tab.destroy', [$this->organisation, $section->id]))->assertRedirect();

    expect(NewsSection::query()->ownedBy($this->organisation)->exists())->toBeFalse()
        ->and($this->feed->fresh())->not->toBeNull();
});

it('does not find the sections of another organisation', function () {
    $foreign = NewsSection::factory()->showing(Feed::factory()->create())->create();
    actingAs($this->editor);

    put(route('organisations.news-tab.update', [$this->organisation, $foreign->id]), newsSectionInput(['feed_ids' => [$this->feed->id]]))->assertNotFound();
    delete(route('organisations.news-tab.destroy', [$this->organisation, $foreign->id]))->assertNotFound();

    expect($foreign->fresh())->not->toBeNull();
});

it('lets viewers and authors open the tab but not change its sections', function (OrganisationRole $role) {
    $member = User::factory()->create();
    $this->organisation->users()->attach($member, ['role' => $role->value]);
    $section = NewsSection::factory()->for($this->organisation)->showing($this->feed)->create();
    actingAs($member);

    get(route('organisations.news-tab.index', $this->organisation))->assertRedirect(route('organisations.pages.index', $this->organisation));
    post(route('organisations.news-tab.store', $this->organisation), newsSectionInput(['feed_ids' => [$this->feed->id]]))->assertForbidden();
    put(route('organisations.news-tab.update', [$this->organisation, $section->id]), newsSectionInput(['feed_ids' => [$this->feed->id]]))->assertForbidden();
    put(route('organisations.news-tab.reorder', $this->organisation), ['section_ids' => [$section->id]])->assertForbidden();
    delete(route('organisations.news-tab.destroy', [$this->organisation, $section->id]))->assertForbidden();
})->with([OrganisationRole::Viewer, OrganisationRole::Author]);

it('keeps people outside the organisation out', function () {
    actingAs(User::factory()->create());

    get(route('organisations.news-tab.index', $this->organisation))->assertForbidden();
});
