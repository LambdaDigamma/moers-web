<?php

use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Facades\Cache;
use Modules\Events\Models\Event;
use Modules\Locations\Models\Location;
use Modules\Management\Models\Organisation;

beforeEach(function (): void {
    config(['cache.stores.array.serialize' => true]);
    Cache::purge('array');
});

it('caches each organisation event page separately', function (array $pages): void {
    $organisation = Organisation::factory()->create();
    $events = Event::factory()->count(501)->published()
        ->sequence(fn (Sequence $sequence): array => [
            'start_date' => now()->addMinutes($sequence->index),
        ])
        ->create(['organisation_id' => $organisation->id]);
    $path = url("/api/v1/organisations/{$organisation->slug}/events");

    foreach ($pages as $page) {
        $response = $this->getJson("{$path}?page={$page}")
            ->assertSuccessful()
            ->assertJsonCount($page === 1 ? 500 : 1, 'data')
            ->assertJsonPath('links', [
                'first' => "{$path}?page=1",
                'last' => "{$path}?page=2",
                'prev' => $page === 2 ? "{$path}?page=1" : null,
                'next' => $page === 1 ? "{$path}?page=2" : null,
            ])
            ->assertJsonPath('meta', [
                'current_page' => $page,
                'from' => $page === 1 ? 1 : 501,
                'last_page' => 2,
                'links' => [
                    ['url' => $page === 2 ? "{$path}?page=1" : null, 'label' => __('pagination.previous'), 'page' => $page === 2 ? 1 : null, 'active' => false],
                    ['url' => "{$path}?page=1", 'label' => '1', 'page' => 1, 'active' => $page === 1],
                    ['url' => "{$path}?page=2", 'label' => '2', 'page' => 2, 'active' => $page === 2],
                    ['url' => $page === 1 ? "{$path}?page=2" : null, 'label' => __('pagination.next'), 'page' => $page === 1 ? 2 : null, 'active' => false],
                ],
                'path' => $path,
                'per_page' => 500,
                'to' => $page === 1 ? 500 : 501,
                'total' => 501,
            ]);

        expect(array_keys($response->json()))->toBe(['data', 'links', 'meta'])
            ->and(collect($response->json('data'))->pluck('id')->all())
            ->toBe($events->forPage($page, 500)->pluck('id')->all());
    }
})->with([
    'first page then second page' => [[1, 2, 1, 2]],
    'second page then first page' => [[2, 1, 2, 1]],
]);

it('serializes cached event translations in the requested language', function (array $locales): void {
    $organisation = Organisation::factory()->create();
    $names = ['de' => 'Jazznacht', 'en' => 'Jazz night'];
    $event = Event::factory()->published()->create([
        'organisation_id' => $organisation->id,
        'name' => $names,
        'description' => ['de' => 'Musik in Moers', 'en' => 'Music in Moers'],
        'category' => ['de' => 'Konzert', 'en' => 'Concert'],
    ]);
    $path = "/api/v1/organisations/{$organisation->slug}/events";

    foreach ($locales as $locale) {
        $this->getJson($path, ['Accept-Language' => $locale])
            ->assertSuccessful()
            ->assertHeader('Content-Language', $locale)
            ->assertJsonPath('data.0.name', $names[$locale])
            ->assertJsonPath('data.0.description', $locale === 'de' ? 'Musik in Moers' : 'Music in Moers')
            ->assertJsonPath('data.0.category', $locale === 'de' ? 'Konzert' : 'Concert');

        Event::query()->whereKey($event->id)->update([
            'name' => json_encode(['de' => 'Geändert', 'en' => 'Changed']),
        ]);
    }
})->with([
    'German then English' => [['de', 'en', 'de']],
    'English then German' => [['en', 'de', 'en']],
]);

it('keeps the organisation event response envelope, scopes, and place data', function (): void {
    $organisation = Organisation::factory()->create();
    $place = Location::factory()->create([
        'name' => ['de' => 'Festivalhalle', 'en' => 'Festival hall'],
        'lat' => 51.444,
        'lng' => 6.640,
    ]);
    $event = Event::factory()->published()->create([
        'organisation_id' => $organisation->id,
        'place_id' => $place->id,
        'name' => ['de' => 'Jazznacht', 'en' => 'Jazz night'],
        'start_date' => now()->addDay(),
    ]);
    Event::factory()->published()->create(['organisation_id' => Organisation::factory()->create()->id]);
    Event::factory()->notPublished()->create(['organisation_id' => $organisation->id]);
    Event::factory()->published()->archived()->create(['organisation_id' => $organisation->id]);
    Event::factory()->published()->create(['organisation_id' => $organisation->id, 'deleted_at' => now()]);
    Event::factory()->published()->create(['organisation_id' => $organisation->id, 'parent_event_id' => $event->id]);
    $path = url("/api/v1/organisations/{$organisation->slug}/events");
    $expectedEvent = $event->fresh(['place'])->toArray();

    $this->getJson($path, ['Accept-Language' => 'de'])
        ->assertSuccessful()
        ->assertExactJson([
            'data' => [$expectedEvent],
            'links' => [
                'first' => "{$path}?page=1",
                'last' => "{$path}?page=1",
                'prev' => null,
                'next' => null,
            ],
            'meta' => [
                'current_page' => 1,
                'from' => 1,
                'last_page' => 1,
                'links' => [
                    ['url' => null, 'label' => __('pagination.previous'), 'page' => null, 'active' => false],
                    ['url' => "{$path}?page=1", 'label' => '1', 'page' => 1, 'active' => true],
                    ['url' => null, 'label' => __('pagination.next'), 'page' => null, 'active' => false],
                ],
                'path' => $path,
                'per_page' => 500,
                'to' => 1,
                'total' => 1,
            ],
        ])
        ->assertJsonPath('data.0.place.id', $place->id)
        ->assertJsonPath('data.0.place.name', 'Festivalhalle');
});
