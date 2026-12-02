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

it('lists the festival organisation publicly but not the city organisation', function () {
    expect(Organisation::city()->is_listed)->toBeFalse()
        ->and(Organisation::festival()->is_listed)->toBeTrue()
        ->and(Organisation::query()->listed()->pluck('slug')->all())->not->toContain(config('cms.city_organisation'));
});

it('leaves unlisted organisations out of the organisation directory', function () {
    $this->get(route('organisations.index'))
        ->assertInertia(fn ($page) => $page->where('organisations.data', fn ($organisations) => collect($organisations)->pluck('slug')->doesntContain(config('cms.city_organisation'))));
});

it('shows no organiser in the public event JSON for events the city owns', function () {
    $cityEvent = \Modules\Events\Models\Event::factory()->for(Organisation::city())->create();
    $festivalEvent = \Modules\Events\Models\Event::factory()->for(Organisation::festival())->create();

    expect($cityEvent->toArray()['organisation_id'])->toBeNull()
        ->and($cityEvent->organiser())->toBeNull()
        ->and($festivalEvent->toArray()['organisation_id'])->toBe(Organisation::festival()->id)
        ->and($festivalEvent->organiser()?->is(Organisation::festival()))->toBeTrue();
});

it('gives the festival importer the configured festival organisation', function () {
    expect((new CreateMoersFestivalOrganisationIfNeeded)->execute()->is(Organisation::festival()))->toBeTrue();
});

it('never matches an imported organiser to the city organisation', function () {
    $resolved = app(ResolveImportedOrganisation::class)->handle(name: 'Mein Moers', externalSource: 'moers:media.company', externalId: 'company-1');

    expect($resolved->is(Organisation::city()))->toBeFalse()
        ->and(Organisation::city()->external_id)->toBeNull();
});

it('never links an extracted organiser to the city organisation', function () {
    $event = \Modules\Events\Models\Event::factory()->published()->for(Organisation::festival())->create(['extras' => ['organizer' => 'Mein Moers.']]);

    $this->artisan('management:extract-organisers')->assertExitCode(0);

    expect($event->refresh()->organisation_id)->not->toBe(Organisation::city()->id);
});
