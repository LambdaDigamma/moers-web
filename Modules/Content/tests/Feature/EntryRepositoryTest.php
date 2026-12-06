<?php

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Content\Collections\Collections;
use Modules\Content\Entries\EntryInheritance;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Exceptions\StaleEntry;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Models\Entry;
use Modules\Content\Tests\Support\ContentFixtures;
use Modules\Management\Models\Organisation;

/**
 * @return list<array<string, mixed>>
 */
function contentTextBlock(string $id, string $text): array
{
    return [['id' => $id, 'type' => 'text', 'enabled' => true, 'body' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]]];
}

/**
 * @param  array<string, mixed>  $values
 */
function createContentPage(Organisation $organisation, array $values = [], bool $published = false): Entry
{
    return app(EntryRepository::class)->create($organisation, 'pages', [
        'title' => 'Neuigkeiten',
        'slug' => 'neuigkeiten',
        'blocks' => contentTextBlock('intro', 'Hallo'),
        ...$values,
    ], $published);
}

/**
 * @return array<string, mixed>
 */
function storedValidationErrors(callable $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

it('creates the origin in the default site and propagates empty localizations', function () {
    $organisation = Organisation::factory()->create();
    $origin = createContentPage($organisation, published: true);

    $localization = $origin->localizations()->sole();

    expect($origin)
        ->site->toBe('de')
        ->origin_id->toBeNull()
        ->slug->toBe('neuigkeiten')
        ->published->toBeTrue()
        ->version->toBe(1)
        ->blueprint->toBe('page')
        ->and($origin->data)->toEqual(['title' => 'Neuigkeiten', 'blocks' => contentTextBlock('intro', 'Hallo')])
        ->and($localization)
        ->site->toBe('en')
        ->slug->toBe('neuigkeiten')
        ->published->toBeTrue()
        ->data->toBe([])
        ->and(app(EntryRepository::class)->values($localization))->toEqual([
            'title' => 'Neuigkeiten',
            'blocks' => contentTextBlock('intro', 'Hallo'),
            'slug' => 'neuigkeiten',
        ]);
});

it('validates new entries', function () {
    $organisation = Organisation::factory()->create();
    $errors = storedValidationErrors(fn () => app(EntryRepository::class)->create($organisation, 'pages', [
        'title' => '',
        'blocks' => [['id' => 'x', 'type' => 'gallery']],
        'colour' => 'red',
    ]));

    expect(array_keys($errors))->toEqualCanonicalizing(['title', 'blocks.0.type', 'colour'])
        ->and(Entry::query()->ownedBy($organisation)->count())->toBe(0);
});

it('lets a localization inherit until it overrides a field, and inherit again once it drops it', function () {
    $repository = app(EntryRepository::class);
    $origin = createContentPage(Organisation::factory()->create());
    $english = $repository->localization($origin, 'en');

    $english = $repository->save($english, ['title' => 'News'], $english->version);

    expect($english->data)->toBe(['title' => 'News'])
        ->and($repository->values($english))->toEqual(['title' => 'News', 'blocks' => contentTextBlock('intro', 'Hallo'), 'slug' => 'neuigkeiten']);

    $origin = $repository->save($origin, ['title' => 'Neuigkeiten', 'slug' => 'neuigkeiten', 'blocks' => [...contentTextBlock('intro', 'Hallo'), ...contentTextBlock('more', 'Mehr')]], $origin->version);

    expect($repository->values($english->refresh())['blocks'])->toEqual([...contentTextBlock('intro', 'Hallo'), ...contentTextBlock('more', 'Mehr')]);

    $english = $repository->save($english, ['title' => 'News', 'blocks' => contentTextBlock('intro', 'Hello')], $english->version);
    $repository->save($origin, ['title' => 'Neuigkeiten', 'slug' => 'neuigkeiten', 'blocks' => contentTextBlock('other', 'Anders')], $origin->version);

    expect($repository->values($english->refresh())['blocks'])->toEqual(contentTextBlock('intro', 'Hello'));

    $english = $repository->save($english, [], $english->version);

    expect($english->data)->toBe([])
        ->and($repository->values($english)['title'])->toBe('Neuigkeiten');
});

it('checks required fields of a localization against what it inherits', function () {
    $repository = app(EntryRepository::class);
    $english = $repository->localization(createContentPage(Organisation::factory()->create()), 'en');

    expect(storedValidationErrors(fn () => $repository->save($english, ['blocks' => contentTextBlock('intro', 'Hello')], $english->version)))->toBe([])
        ->and(storedValidationErrors(fn () => $repository->save($english->refresh(), ['title' => ''], $english->version)))->toHaveKey('title');
});

it('keeps fields that are not localizable read-only in a localization', function () {
    ContentFixtures::useFixtureDefinitions();
    $repository = app(EntryRepository::class);
    $origin = $repository->create(Organisation::factory()->create(), 'articles', ['title' => 'Bericht', 'category' => 'news', 'slug' => 'bericht']);

    expect($origin->site)->toBe('de')
        ->and($origin->localizations()->count())->toBe(0);

    $english = $repository->localize($origin, 'en', ['title' => 'Report']);

    expect($english->slug)->toBe('bericht')
        ->and($english->data)->toBe(['title' => 'Report']);

    expect(storedValidationErrors(fn () => $repository->save($english, ['title' => 'Report', 'category' => 'events'], $english->version)))
        ->toBe(['category' => ['Dieses Feld gilt für alle Sprachen. Bearbeite es in der Ausgangssprache.']])
        ->and(storedValidationErrors(fn () => $repository->save($english, ['title' => 'Report', 'slug' => 'report'], $english->version)))
        ->toHaveKey('slug');

    $english = $repository->save($english, ['title' => 'Report', 'category' => 'news', 'slug' => 'bericht'], $english->version);

    expect($english->data)->toBe(['title' => 'Report']);

    $origin = $repository->save($origin, [
        'title' => 'Bericht',
        'category' => 'news',
        'slug' => 'bericht',
        'facts' => [['id' => 'q1', 'type' => 'quote', 'text' => 'Zitat']],
    ], $origin->version);
    $preparedFacts = [['id' => 'q1', 'type' => 'quote', 'enabled' => true, 'text' => 'Zitat', 'author' => null]];

    expect(storedValidationErrors(fn () => $repository->save($english, ['title' => 'Report', 'facts' => $preparedFacts], $english->version)))->toBe([])
        ->and(storedValidationErrors(fn () => $repository->save($english->refresh(), ['title' => 'Report', 'facts' => [['id' => 'q1', 'type' => 'quote', 'text' => 'Quote']]], $english->version)))
        ->toHaveKey('facts');

    $repository->save($origin, ['title' => 'Bericht', 'category' => 'events', 'slug' => 'bericht'], $origin->version);

    expect($repository->values($english->refresh()))->toMatchArray(['title' => 'Report', 'category' => 'events']);
});

it('lets a localization empty a field its origin fills and inherit it again', function (mixed $empty) {
    ContentFixtures::useFixtureDefinitions();
    $repository = app(EntryRepository::class);
    $pipeline = app(FieldPipeline::class);
    $note = [['id' => 'n1', 'type' => 'note', 'enabled' => true, 'text' => 'Hallo']];
    $origin = $repository->create(Organisation::factory()->create(), 'articles', ['title' => 'Bericht', 'summary' => 'Kurz', 'link' => 'https://moers.de', 'blocks' => $note, 'slug' => 'bericht']);

    $english = $repository->localize($origin, 'en', ['title' => 'Report', 'summary' => $empty, 'blocks' => $empty, 'link' => $empty]);
    $values = $repository->values($english);
    $fields = $repository->blueprint($english)->fields;
    $context = ContentFixtures::context($origin->organisation, 'en');

    expect($english->data)->toBe(['title' => 'Report', 'summary' => null, 'link' => null, 'blocks' => null])
        ->and($values)->toMatchArray(['title' => 'Report', 'summary' => null, 'link' => null, 'blocks' => null])
        ->and(app(EntryInheritance::class)->overridden($english->data, $repository->blueprint($english), true))->toBe(['blocks', 'link', 'summary', 'title'])
        ->and($pipeline->prepare($values, $fields, $context))->toMatchArray(['summary' => null, 'link' => null, 'blocks' => []])
        ->and($pipeline->metadata($values, $fields, $context)['blocks']['meta'])->toBeArray()
        ->and($pipeline->deliver($values, $fields, $context))->not->toHaveKeys(['summary', 'link', 'blocks']);

    $english = $repository->save($english, ['title' => 'Report'], $english->version);

    expect($english->data)->toBe(['title' => 'Report'])
        ->and($repository->values($english))->toMatchArray(['summary' => 'Kurz', 'link' => 'https://moers.de', 'blocks' => $note]);
})->with([
    'empty list' => [[]],
    'empty string' => [''],
    'null' => [null],
]);

it('does not let a localization empty a required field', function () {
    ContentFixtures::useFixtureDefinitions();
    $repository = app(EntryRepository::class);
    $origin = $repository->create(Organisation::factory()->create(), 'articles', ['title' => 'Bericht', 'slug' => 'bericht']);

    expect(storedValidationErrors(fn () => $repository->localize($origin, 'en', ['title' => ''])))
        ->toBe(['title' => ['Dieses Feld ist ein Pflichtfeld.']]);
});

it('refuses a save against an older version and leaves the entry unchanged', function () {
    $repository = app(EntryRepository::class);
    $origin = createContentPage(Organisation::factory()->create());
    $repository->save($origin, ['title' => 'Erste', 'slug' => 'neuigkeiten'], 1);

    expect(fn () => $repository->save(Entry::query()->find($origin->id), ['title' => 'Zweite', 'slug' => 'neuigkeiten'], 1))
        ->toThrow(StaleEntry::class);

    expect(Entry::query()->find($origin->id))
        ->version->toBe(2)
        ->data->toBe(['title' => 'Erste']);
});

it('answers a stale save with 409 stale_entry to JSON requests', function () {
    $exception = StaleEntry::for('abc', 3);
    $request = request()->duplicate();
    $request->headers->set('Accept', 'application/json');

    $response = $exception->render($request);

    expect($exception->getStatusCode())->toBe(409)
        ->and($response->getStatusCode())->toBe(409)
        ->and($response->getData(true)['code'])->toBe('stale_entry');
});

it('keeps slugs unique per organisation, collection and site, ignoring deleted entries', function () {
    $repository = app(EntryRepository::class);
    $organisation = Organisation::factory()->create();
    $first = createContentPage($organisation);

    expect(storedValidationErrors(fn () => createContentPage($organisation)))->toHaveKey('slug')
        ->and(fn () => DB::transaction(fn () => Entry::factory()->create(['organisation_id' => $organisation->id, 'slug' => 'neuigkeiten'])))
        ->toThrow(UniqueConstraintViolationException::class);

    expect(createContentPage(Organisation::factory()->create())->slug)->toBe('neuigkeiten');

    $repository->delete($first, $first->version);

    expect($first->localizations()->count())->toBe(0)
        ->and(Entry::onlyTrashed()->count())->toBe(2)
        ->and(createContentPage($organisation)->slug)->toBe('neuigkeiten');
});

it('finds entries by slug and falls back to the origin', function () {
    $repository = app(EntryRepository::class);
    $organisation = Organisation::factory()->create();
    $origin = createContentPage($organisation, published: true);
    $english = $repository->localization($origin, 'en');
    $english = $repository->save($english, ['title' => 'News', 'slug' => 'news'], $english->version);

    expect($repository->find($organisation, 'pages', 'news', 'en')?->is($english))->toBeTrue()
        ->and($repository->find($organisation, 'pages', 'neuigkeiten', 'en')?->is($english))->toBeTrue()
        ->and($repository->find($organisation, 'pages', 'neuigkeiten', 'de')?->is($origin))->toBeTrue()
        ->and($repository->find(Organisation::factory()->create(), 'pages', 'neuigkeiten', 'de'))->toBeNull();

    $repository->write($english, $english->version, ['published' => false]);

    expect($repository->find($organisation, 'pages', 'news', 'en', publishedOnly: true)?->is($origin))->toBeTrue()
        ->and($repository->forSite($origin, 'en', publishedOnly: true)?->is($origin))->toBeTrue()
        ->and($repository->forSite($origin, 'en')?->is($english))->toBeTrue();

    $repository->write($origin, $origin->version, ['published' => false]);

    expect($repository->find($organisation, 'pages', 'news', 'en', publishedOnly: true))->toBeNull();
});

it('delivers no site of a page whose origin is offline', function () {
    $repository = app(EntryRepository::class);
    $organisation = Organisation::factory()->create();
    $origin = createContentPage($organisation, published: true);
    $repository->write($origin, $origin->version, ['published' => false]);
    $english = $repository->localization($origin, 'en');

    expect($english->published)->toBeTrue()
        ->and($repository->forSite($origin->refresh(), 'en', publishedOnly: true))->toBeNull()
        ->and($repository->manyForSite($organisation, Collections::PAGES, [$origin->id], 'en', publishedOnly: true))->toBe([])
        ->and($repository->manyForSite($organisation, Collections::PAGES, [$origin->id], 'en')[$origin->id]['entry']->is($english))->toBeTrue();
});

it('finds an origin only in its organisation and collection', function () {
    $repository = app(EntryRepository::class);
    $organisation = Organisation::factory()->create();
    $origin = createContentPage($organisation);
    $english = $repository->localization($origin, 'en');

    expect($repository->findOrigin($organisation, Collections::PAGES, $origin->getKey())?->is($origin))->toBeTrue()
        ->and($repository->findOrigin($organisation, Collections::PAGES, $origin->getKey())->relationLoaded('organisation'))->toBeTrue()
        ->and($repository->findOrigin($organisation, Collections::PAGES, $english->getKey()))->toBeNull()
        ->and($repository->findOrigin($organisation, 'posts', $origin->getKey()))->toBeNull()
        ->and($repository->findOrigin(Organisation::factory()->create(), Collections::PAGES, $origin->getKey()))->toBeNull()
        ->and($repository->findOrigin($organisation, Collections::PAGES, 'not-a-uuid'))->toBeNull()
        ->and($repository->manyForSite($organisation, 'posts', [$origin->getKey()], 'de'))->toBe([]);
});

it('refuses to localize twice, into foreign sites or from a localization', function () {
    $repository = app(EntryRepository::class);
    $origin = createContentPage(Organisation::factory()->create());

    expect(fn () => $repository->localize($origin, 'en'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $repository->localize($origin, 'fr'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $repository->localize($repository->localization($origin, 'en'), 'de'))->toThrow(InvalidArgumentException::class);
});

it('does not save deleted entries', function () {
    $repository = app(EntryRepository::class);
    $origin = createContentPage(Organisation::factory()->create());
    $repository->delete($origin, 1);

    expect(fn () => $repository->save($origin, ['title' => 'X'], 2))->toThrow(ModelNotFoundException::class);
});

it('scopes the pages catalog to the organisation and to origins', function () {
    $organisation = Organisation::factory()->create();
    $origin = createContentPage($organisation);
    $english = app(EntryRepository::class)->localization($origin, 'en');
    $foreign = createContentPage(Organisation::factory()->create());

    expect(app(EntryRepository::class)->context($organisation, 'de')->catalog('pages')->owned($organisation, [$origin->id, $english->id, $foreign->id, 'not-a-uuid']))
        ->toBe([$origin->id]);
});
