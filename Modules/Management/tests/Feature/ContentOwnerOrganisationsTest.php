<?php

use Modules\Events\Actions\CreateMoersFestivalOrganisationIfNeeded;
use Modules\Management\Actions\ResolveImportedOrganisation;
use Modules\Management\Exceptions\MissingContentOwner;
use Modules\Management\Models\Organisation;

function runContentOwnerOrganisationsMigration(): void
{
    (require database_path('migrations/2026_12_02_122750_create_festival_and_city_organisations.php'))->up();
}

it('has the festival and city organisations after migrating', function () {
    expect(Organisation::festival())
        ->slug->toBe('moers-festival')
        ->name->toBe('moers festival')
        ->and(Organisation::city())
        ->slug->toBe('mein-moers')
        ->name->toBe('Mein Moers');
});

it('reads the slugs of the content owners from the cms config', function () {
    $other = Organisation::factory()->create(['slug' => 'other-festival']);
    config(['cms.festival_organisation' => 'other-festival']);

    expect(Organisation::festival()->is($other))->toBeTrue();
});

it('fails loudly when a content owner is missing', function () {
    config(['cms.city_organisation' => 'missing-city']);

    Organisation::city();
})->throws(MissingContentOwner::class, "'missing-city' (config 'cms.city_organisation')");

it('does not treat a soft deleted organisation as the content owner', function () {
    Organisation::city()->delete();

    Organisation::city();
})->throws(MissingContentOwner::class);

it('creates the content owners only once and restores a soft deleted one', function () {
    $festival = Organisation::festival();
    $festival->update(['name' => 'moers festival (curated)']);
    Organisation::city()->delete();
    $count = Organisation::withTrashed()->count();

    runContentOwnerOrganisationsMigration();
    runContentOwnerOrganisationsMigration();

    expect(Organisation::withTrashed()->count())->toBe($count)
        ->and(Organisation::festival()->name)->toBe('moers festival (curated)')
        ->and(Organisation::city()->trashed())->toBeFalse();
});

it('creates missing content owners', function () {
    Organisation::city()->forceDelete();

    runContentOwnerOrganisationsMigration();

    expect(Organisation::city()->description)->not->toBeEmpty();
});

it('knows the city organisation', function () {
    expect(Organisation::city()->isCity())->toBeTrue()
        ->and(Organisation::festival()->isCity())->toBeFalse();
});

it('gives the festival importer the configured festival organisation', function () {
    expect((new CreateMoersFestivalOrganisationIfNeeded)->execute()->is(Organisation::festival()))->toBeTrue();
});

it('never matches an imported organiser to the city organisation', function () {
    $resolved = app(ResolveImportedOrganisation::class)->handle(name: 'Mein Moers', externalSource: 'moers:media.company', externalId: 'company-1');

    expect($resolved->isCity())->toBeFalse()
        ->and(Organisation::city()->external_id)->toBeNull();
});
