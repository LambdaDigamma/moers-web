<?php

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Enums\RevisionAction;
use Modules\Content\Exceptions\StaleEntry;
use Modules\Content\Models\Entry;
use Modules\Content\Models\Revision;
use Modules\Content\Revisions\EntryRevisions;
use Modules\Content\Tests\Support\ContentFixtures;
use Modules\Management\Models\Organisation;

/**
 * @return array<string, mixed>
 */
function revisionPageValues(string $title, string $slug = 'programm'): array
{
    return ['title' => $title, 'slug' => $slug];
}

function revisionPage(bool $published): Entry
{
    return app(EntryRepository::class)->create(Organisation::factory()->create(), 'pages', revisionPageValues('Programm'), $published);
}

it('saves a published entry into its working copy only', function () {
    $revisions = app(EntryRevisions::class);
    $user = User::factory()->create();
    $entry = revisionPage(published: true);

    $entry = $revisions->save($entry, revisionPageValues('Neues Programm', 'neues-programm'), 1, $user);
    $entry = $revisions->save($entry, revisionPageValues('Neuestes Programm', 'neues-programm'), 2, $user);

    $workingCopy = $revisions->workingCopy($entry);

    expect($entry)
        ->version->toBe(3)
        ->slug->toBe('programm')
        ->data->toBe(['title' => 'Programm'])
        ->and(Revision::query()->where('key', 'like', "%/{$entry->id}")->count())->toBe(1)
        ->and($workingCopy->user)->toBe($user->id)
        ->and($workingCopy->attributes)->toEqual([
            'id' => $entry->id,
            'slug' => 'neues-programm',
            'published' => true,
            'data' => ['title' => 'Neuestes Programm'],
        ])
        ->and($revisions->editable($entry))->toEqual(['data' => ['title' => 'Neuestes Programm'], 'slug' => 'neues-programm', 'workingCopy' => true])
        ->and($revisions->history($entry))->toBeEmpty()
        ->and(app(EntryRepository::class)->find($entry->organisation, 'pages', 'programm', 'de', publishedOnly: true)->data)->toBe(['title' => 'Programm']);
});

it('saves an unpublished entry directly', function () {
    $revisions = app(EntryRevisions::class);
    $entry = $revisions->save(revisionPage(published: false), revisionPageValues('Entwurf'), 1);

    expect($entry->data)->toBe(['title' => 'Entwurf'])
        ->and($entry->version)->toBe(2)
        ->and($revisions->workingCopy($entry))->toBeNull()
        ->and(Revision::query()->where('key', 'like', "%/{$entry->id}")->count())->toBe(0);
});

it('publishes the working copy and records the publish', function () {
    $revisions = app(EntryRevisions::class);
    $user = User::factory()->create();
    $entry = revisionPage(published: true);
    $entry = $revisions->save($entry, revisionPageValues('Neu', 'neu'), 1);

    $entry = $revisions->publish($entry, 2, 'Fertig', $user);

    expect($entry)
        ->published->toBeTrue()
        ->version->toBe(3)
        ->slug->toBe('neu')
        ->data->toBe(['title' => 'Neu'])
        ->and($revisions->workingCopy($entry))->toBeNull()
        ->and($revisions->history($entry)->sole())
        ->action->toBe(RevisionAction::Publish)
        ->message->toBe('Fertig')
        ->user->toBe($user->id)
        ->attributes->toEqual(['id' => $entry->id, 'slug' => 'neu', 'published' => true, 'data' => ['title' => 'Neu']]);
});

it('publishes an unpublished entry and unpublishes it again', function () {
    $revisions = app(EntryRevisions::class);
    $entry = revisionPage(published: false);

    $entry = $revisions->publish($entry, 1);
    $entry = $revisions->save($entry, revisionPageValues('Geändert'), 2);
    $entry = $revisions->unpublish($entry, 3, 'Zurückgezogen');

    expect($entry)
        ->published->toBeFalse()
        ->data->toBe(['title' => 'Geändert'])
        ->and($revisions->workingCopy($entry))->toBeNull()
        ->and($revisions->history($entry)->pluck('action')->all())->toBe([RevisionAction::Unpublish, RevisionAction::Publish])
        ->and($revisions->history($entry)->first()->attributes['published'])->toBeFalse();
});

it('creates revisions from the working copy or the entry without changing either', function () {
    $revisions = app(EntryRevisions::class);
    $entry = revisionPage(published: true);

    $fromEntry = $revisions->createRevision($entry, 1, 'Stand vor Umbau');
    $entry = $revisions->save($entry, revisionPageValues('Umbau'), 1);
    $fromWorkingCopy = $revisions->createRevision($entry, 2, 'Halbfertig');

    expect($fromEntry->attributes['data'])->toBe(['title' => 'Programm'])
        ->and($fromWorkingCopy->attributes['data'])->toBe(['title' => 'Umbau'])
        ->and($fromWorkingCopy->action)->toBe(RevisionAction::Revision)
        ->and($entry->refresh()->version)->toBe(2)
        ->and($revisions->workingCopy($entry)->attributes['data'])->toBe(['title' => 'Umbau'])
        ->and(fn () => $revisions->createRevision($entry, 1))->toThrow(StaleEntry::class);
});

it('restores a revision into the working copy of a published entry', function () {
    $revisions = app(EntryRevisions::class);
    $entry = revisionPage(published: true);
    $revision = $revisions->createRevision($entry, 1, 'Original');
    $entry = $revisions->publish($revisions->save($entry, revisionPageValues('Zweite Fassung'), 1), 2);

    $entry = $revisions->restore($entry, $revision, 3);

    expect($entry->data)->toBe(['title' => 'Zweite Fassung'])
        ->and($entry->version)->toBe(4)
        ->and($revisions->workingCopy($entry)->attributes['data'])->toBe(['title' => 'Programm']);
});

it('restores a revision into an unpublished entry', function () {
    $revisions = app(EntryRevisions::class);
    $entry = revisionPage(published: false);
    $revision = $revisions->createRevision($entry, 1, 'Original');
    $entry = $revisions->save($entry, revisionPageValues('Zweite Fassung'), 1);

    $entry = $revisions->restore($entry, $revision, 2);

    expect($entry->data)->toBe(['title' => 'Programm'])
        ->and($entry->published)->toBeFalse()
        ->and($revisions->workingCopy($entry))->toBeNull();
});

it('refuses to restore a revision of another entry or site', function () {
    $revisions = app(EntryRevisions::class);
    $entry = revisionPage(published: false);
    $english = app(EntryRepository::class)->localization($entry, 'en');
    $revision = $revisions->createRevision($english, 1);

    expect(fn () => $revisions->restore($entry, $revision, 1))->toThrow(InvalidArgumentException::class);
});

it('keeps a separate working copy and history per site', function () {
    $revisions = app(EntryRevisions::class);
    $entry = revisionPage(published: true);
    $english = app(EntryRepository::class)->localization($entry, 'en');

    $english = $revisions->save($english, ['title' => 'Programme'], 1);
    $english = $revisions->publish($english, 2, 'English');
    $entry = $revisions->save($entry, revisionPageValues('Programm 2026'), 1);

    expect($revisions->key($english))->toBe("collections/pages/en/{$english->id}")
        ->and($revisions->key($entry))->toBe("collections/pages/de/{$entry->id}")
        ->and($revisions->history($english)->sole()->message)->toBe('English')
        ->and($revisions->history($entry))->toBeEmpty()
        ->and($revisions->workingCopy($english))->toBeNull()
        ->and($revisions->workingCopy($entry)->attributes['data'])->toBe(['title' => 'Programm 2026'])
        ->and($english->data)->toBe(['title' => 'Programme']);
});

it('takes the published localizations offline with their origin', function () {
    $revisions = app(EntryRevisions::class);
    $user = User::factory()->create();
    $entry = revisionPage(published: true);
    $english = app(EntryRepository::class)->localization($entry, 'en');
    $english = $revisions->save($english, ['title' => 'Programme'], $english->version);

    $entry = $revisions->unpublish($entry, $entry->version, 'Festival vorbei', $user);
    $english->refresh();
    $offline = $revisions->history($english)->sole();

    expect($entry->published)->toBeFalse()
        ->and($english->published)->toBeFalse()
        ->and($english->data)->toBe(['title' => 'Programme'])
        ->and($revisions->workingCopy($english))->toBeNull()
        ->and($offline->action)->toBe(RevisionAction::Unpublish)
        ->and($offline->message)->toBe('Festival vorbei')
        ->and($offline->user)->toBe($user->id);
});

it('leaves the localizations offline when their origin is published again', function () {
    $revisions = app(EntryRevisions::class);
    $entry = revisionPage(published: true);
    $english = app(EntryRepository::class)->localization($entry, 'en');

    $entry = $revisions->unpublish($entry, $entry->version);
    $entry = $revisions->publish($entry, $entry->version);

    expect($entry->published)->toBeTrue()
        ->and($english->refresh()->published)->toBeFalse()
        ->and($revisions->history($english))->toHaveCount(1);
});

it('leaves the origin online when a localization goes offline', function () {
    $revisions = app(EntryRevisions::class);
    $entry = revisionPage(published: true);
    $english = app(EntryRepository::class)->localization($entry, 'en');

    $revisions->unpublish($english, $english->version);

    expect($english->refresh()->published)->toBeFalse()
        ->and($entry->refresh()->published)->toBeTrue()
        ->and($revisions->history($entry))->toBeEmpty();
});

it('publishes a localization only while its origin is online', function () {
    $revisions = app(EntryRevisions::class);
    $entry = revisionPage(published: false);
    $english = app(EntryRepository::class)->localization($entry, 'en');

    expect(fn () => $revisions->publish($english, $english->version))
        ->toThrow(ValidationException::class, 'Veröffentliche zuerst die Seite in Deutsch.');

    $revisions->publish($entry, $entry->version);
    $english = $revisions->publish($english->refresh(), $english->version);

    expect($english->published)->toBeTrue();
});

it('discards the working copy', function () {
    $revisions = app(EntryRevisions::class);
    $entry = $revisions->save(revisionPage(published: true), revisionPageValues('Verworfen'), 1);

    $entry = $revisions->discardWorkingCopy($entry, 2);

    expect($revisions->workingCopy($entry))->toBeNull()
        ->and($entry->version)->toBe(3)
        ->and($revisions->editable($entry)['data'])->toBe(['title' => 'Programm']);
});

it('refuses every write against an older version', function (Closure $write) {
    $revisions = app(EntryRevisions::class);
    $entry = revisionPage(published: true);
    $revision = $revisions->createRevision($entry, 1);
    $entry = $revisions->save($entry, revisionPageValues('Aktuell'), 1);

    expect(fn () => $write($revisions, $entry, $revision))->toThrow(StaleEntry::class)
        ->and($entry->refresh()->version)->toBe(2)
        ->and($revisions->workingCopy($entry)->attributes['data'])->toBe(['title' => 'Aktuell']);
})->with([
    'save' => fn (EntryRevisions $revisions, Entry $entry) => $revisions->save($entry, revisionPageValues('Alt'), 1),
    'publish' => fn (EntryRevisions $revisions, Entry $entry) => $revisions->publish($entry, 1),
    'unpublish' => fn (EntryRevisions $revisions, Entry $entry) => $revisions->unpublish($entry, 1),
    'restore' => fn (EntryRevisions $revisions, Entry $entry, Revision $revision) => $revisions->restore($entry, $revision, 1),
    'discard' => fn (EntryRevisions $revisions, Entry $entry) => $revisions->discardWorkingCopy($entry, 1),
]);

it('validates the working copy like the entry', function () {
    $revisions = app(EntryRevisions::class);
    $entry = revisionPage(published: true);

    expect(fn () => $revisions->save($entry, ['title' => '', 'slug' => 'programm'], 1))->toThrow(ValidationException::class)
        ->and($revisions->workingCopy($entry))->toBeNull()
        ->and($entry->refresh()->version)->toBe(1);
});

it('writes entries directly and only switches published in collections without revisions', function () {
    ContentFixtures::useFixtureDefinitions();
    $revisions = app(EntryRevisions::class);
    $entry = app(EntryRepository::class)->create(Organisation::factory()->create(), 'articles', ['title' => 'Bericht'], true);

    $entry = $revisions->save($entry, ['title' => 'Bericht 2'], 1);
    $entry = $revisions->unpublish($entry, 2);

    expect($entry->data)->toBe(['title' => 'Bericht 2'])
        ->and($entry->published)->toBeFalse()
        ->and(Revision::query()->where('key', 'like', "%/{$entry->id}")->count())->toBe(0)
        ->and(fn () => $revisions->createRevision($entry, 3))->toThrow(LogicException::class);
});

it('takes an entry offline without validating it again, but publishes only valid content', function () {
    ContentFixtures::useFixtureDefinitions();
    $entries = app(EntryRepository::class);
    $revisions = app(EntryRevisions::class);
    $organisation = Organisation::factory()->create();
    $article = $entries->create($organisation, 'articles', ['title' => 'Bericht', 'slug' => 'bericht']);
    $feature = $entries->create($organisation, 'features', ['title' => 'Programm', 'link' => "entry::{$article->id}"], published: true);
    $feature = $revisions->save($feature, ['title' => 'Programm 2026', 'link' => "entry::{$article->id}"], $feature->version);
    $entries->delete($article, $article->version);

    $feature = $revisions->unpublish($feature, $feature->version, 'Offline');

    expect($feature)
        ->published->toBeFalse()
        ->data->toEqual(['title' => 'Programm 2026', 'link' => "entry::{$article->id}"])
        ->and($revisions->workingCopy($feature))->toBeNull()
        ->and($revisions->history($feature)->first())
        ->action->toBe(RevisionAction::Unpublish)
        ->message->toBe('Offline');

    expect(fn () => $revisions->publish($feature, $feature->version))
        ->toThrow(ValidationException::class, 'Wähle eine Seite dieser Organisation.')
        ->and($feature->refresh()->published)->toBeFalse();
});

it('reads revisions and working copies written by the factory', function () {
    $entry = revisionPage(published: true);
    $revisions = app(EntryRevisions::class);
    Revision::factory()->of($entry, ['title' => 'Alt'])->create();
    Revision::factory()->of($entry, ['title' => 'In Arbeit'])->workingCopy()->create();
    Revision::factory()->create();

    expect($revisions->history($entry)->sole()->attributes['data'])->toBe(['title' => 'Alt'])
        ->and($revisions->editable($entry))->toMatchArray(['data' => ['title' => 'In Arbeit'], 'workingCopy' => true]);
});

it('keeps its own slug when going offline if another entry took the working copy slug', function () {
    $revisions = app(EntryRevisions::class);
    $entry = revisionPage(published: true);
    $entry = $revisions->save($entry, revisionPageValues('Neu', 'neu'), $entry->version);
    app(EntryRepository::class)->create($entry->organisation, 'pages', revisionPageValues('Andere', 'neu'));

    $entry = $revisions->unpublish($entry, $entry->version);

    expect($entry)
        ->published->toBeFalse()
        ->slug->toBe('programm')
        ->data->toBe(['title' => 'Neu']);
});
