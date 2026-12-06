<?php

use Illuminate\Validation\ValidationException;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Exceptions\StaleEntry;
use Modules\Content\Globals\GlobalVariables;
use Modules\Content\Models\GlobalSetVariables;
use Modules\Content\Tests\Support\ContentFixtures;
use Modules\Management\Models\Organisation;

it('stores the page used for a fixed screen and reads it in every site', function () {
    $organisation = Organisation::factory()->create();
    $page = app(EntryRepository::class)->create($organisation, 'pages', ['title' => 'News']);
    $globals = app(GlobalVariables::class);

    expect($globals->values($organisation, 'app_screens'))->toBe([])
        ->and($globals->version($organisation, 'app_screens', 'de'))->toBe(0);

    $variables = $globals->save($organisation, 'app_screens', 'de', ['news' => [$page->id]], 0);

    expect($variables->version)->toBe(1)
        ->and($variables->data)->toBe(['news' => $page->id])
        ->and($globals->values($organisation, 'app_screens', 'de'))->toBe(['news' => $page->id])
        ->and($globals->values($organisation, 'app_screens', 'en'))->toBe(['news' => $page->id])
        ->and($globals->values(Organisation::factory()->create(), 'app_screens'))->toBe([]);

    $globals->save($organisation, 'app_screens', 'de', [], 1);

    expect($globals->values($organisation, 'app_screens', 'en'))->toBe([])
        ->and($globals->version($organisation, 'app_screens', 'de'))->toBe(2);
});

it('only accepts pages of the organisation', function () {
    $organisation = Organisation::factory()->create();
    $foreignPage = app(EntryRepository::class)->create(Organisation::factory()->create(), 'pages', ['title' => 'Fremd']);
    $localization = app(EntryRepository::class)->localization(app(EntryRepository::class)->create($organisation, 'pages', ['title' => 'Eigen']), 'en');

    foreach ([$foreignPage->id, $localization->id, 'not-a-uuid'] as $id) {
        expect(fn () => app(GlobalVariables::class)->save($organisation, 'app_screens', 'de', ['news' => $id], 0))
            ->toThrow(ValidationException::class);
    }

    expect(fn () => app(GlobalVariables::class)->save($organisation, 'app_screens', 'de', ['tickets' => 'x'], 0))
        ->toThrow(ValidationException::class);
});

it('keeps shared fields read-only in other sites', function () {
    $organisation = Organisation::factory()->create();
    $page = app(EntryRepository::class)->create($organisation, 'pages', ['title' => 'News']);
    $other = app(EntryRepository::class)->create($organisation, 'pages', ['title' => 'Andere', 'slug' => 'andere']);
    $globals = app(GlobalVariables::class);
    $globals->save($organisation, 'app_screens', 'de', ['news' => $page->id], 0);

    expect(fn () => $globals->save($organisation, 'app_screens', 'en', ['news' => $other->id], 0))
        ->toThrow(ValidationException::class);

    $english = $globals->save($organisation, 'app_screens', 'en', ['news' => [$page->id]], 0);

    expect($english->data)->toBe([])
        ->and($globals->save($organisation, 'app_screens', 'en', ['news' => $page->id], 1)->data)->toBe([])
        ->and(fn () => $globals->save($organisation, 'app_screens', 'en', ['news' => [$other->id]], 2))->toThrow(ValidationException::class);
});

it('refuses a save against an older version', function () {
    $organisation = Organisation::factory()->create();
    $page = app(EntryRepository::class)->create($organisation, 'pages', ['title' => 'News']);
    $globals = app(GlobalVariables::class);
    $globals->save($organisation, 'app_screens', 'de', ['news' => $page->id], 0);

    expect(fn () => $globals->save($organisation, 'app_screens', 'de', [], 0))->toThrow(StaleEntry::class)
        ->and(fn () => $globals->save($organisation, 'app_screens', 'de', [], 5))->toThrow(StaleEntry::class)
        ->and($globals->values($organisation, 'app_screens'))->toBe(['news' => $page->id]);
});

it('refuses sites and sets that do not exist', function () {
    $organisation = Organisation::factory()->create();

    expect(fn () => app(GlobalVariables::class)->save($organisation, 'app_screens', 'fr', [], 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(GlobalVariables::class)->values($organisation, 'navigation'))->toThrow(InvalidArgumentException::class);
});

it('reads values written by the factory and their version', function () {
    $variables = GlobalSetVariables::factory()->create(['data' => ['news' => 'a'], 'version' => 4]);
    $globals = app(GlobalVariables::class);

    expect($globals->values($variables->organisation, 'app_screens', 'en'))->toBe(['news' => 'a'])
        ->and($globals->version($variables->organisation, 'app_screens', 'de'))->toBe(4)
        ->and($globals->version($variables->organisation, 'app_screens', 'en'))->toBe(0);
});

it('lets another site empty a localizable value and inherit it again', function () {
    ContentFixtures::useFixtureDefinitions();
    $organisation = Organisation::factory()->create();
    $globals = app(GlobalVariables::class);
    $globals->save($organisation, 'labels', 'de', ['tagline' => 'Willkommen in Moers'], 0);

    $english = $globals->save($organisation, 'labels', 'en', ['tagline' => ''], 0);

    expect($english->data)->toBe(['tagline' => null])
        ->and($globals->values($organisation, 'labels', 'en'))->toBe(['tagline' => null]);

    $globals->save($organisation, 'labels', 'en', [], 1);

    expect($globals->values($organisation, 'labels', 'en'))->toBe(['tagline' => 'Willkommen in Moers']);
});
