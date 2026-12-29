<?php

use App\Api\ApiVersion;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\Fluent\AssertableJson;
use Modules\Events\Actions\CreateMoersFestivalCollectionEvent;
use Modules\Events\Models\Event;
use Modules\Management\Models\Organisation;

use function Pest\Laravel\getJson;

beforeEach(function (): void {
    config(['cache.stores.array.serialize' => true]);
    Cache::purge('array');
});

it('returns organisation events', function (): void {

    (new CreateMoersFestivalCollectionEvent)->execute(2023);

    $moersFestival = Organisation::query()->where('slug', 'moers-festival')->sole();

    getJson("/api/v1/organisations/$moersFestival->slug/events")
        ->assertStatus(200)
        ->assertJson(fn (AssertableJson $json) => $json
            ->has('data', 1)
            ->has('links')
            ->has('meta')
        );

});

it('caches each page of an organisation independently', function (array $pages): void {
    $organisation = Organisation::factory()->create();
    $events = Event::factory()->count(501)->published()
        ->sequence(fn (Sequence $sequence): array => ['start_date' => now()->addMinutes($sequence->index)])
        ->create(['organisation_id' => $organisation->id]);

    $url = url("/api/v1/organisations/{$organisation->slug}/events");
    foreach ($pages as $page) {
        $response = getJson("{$url}?page={$page}", ['Moers-Version' => ApiVersion::latest()->value])
            ->assertSuccessful()
            ->assertHeader('Moers-Version', ApiVersion::latest()->value)
            ->assertJsonPath('meta.current_page', $page)
            ->assertJsonPath('meta.total', 501)
            ->assertJsonPath('meta.per_page', 500)
            ->assertJsonPath('links.prev', $page === 2 ? "{$url}?page=1" : null)
            ->assertJsonPath('links.next', $page === 1 ? "{$url}?page=2" : null);

        expect(array_column($response->json('data'), 'id'))->toBe($events->forPage($page, 500)->values()->modelKeys());
    }
})->with([
    'first page first' => [[1, 2, 1]],
    'last page first' => [[2, 1, 2]],
]);

it('renders cached first-page events in the requested language', function (): void {
    $organisation = Organisation::factory()->create();
    $event = Event::factory()->published()->create([
        'organisation_id' => $organisation->id,
        'name' => ['de' => 'Jazznacht', 'en' => 'Jazz night'],
    ]);
    $url = "/api/v1/organisations/{$organisation->slug}/events";

    getJson($url, ['Accept-Language' => 'de'])
        ->assertSuccessful()
        ->assertJsonPath('data.0.name', 'Jazznacht');

    $event->setTranslation('name', 'en', 'Updated title')->save();

    getJson("{$url}?page=1", ['Accept-Language' => 'en'])
        ->assertSuccessful()
        ->assertHeader('Content-Language', 'en')
        ->assertJsonPath('data.0.name', 'Jazz night');
});
