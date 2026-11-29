<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Waste\Models\RubbishStreet;

it('preserves spelling variants and current-year isolation in every street search', function (string $endpoint, string $storedName, string $search): void {
    $street = RubbishStreet::factory()->create(['name' => $storedName]);
    RubbishStreet::factory()->old()->create(['name' => $storedName]);
    RubbishStreet::factory()->create(['name' => 'Unrelated Road']);

    $response = $this->get($endpoint.'?'.http_build_query(['q' => $search]));
    $response->assertSuccessful();

    if ($endpoint === '/abfallkalender') {
        $response->assertInertia(fn (Assert $page) => $page
            ->component('rubbish/index')
            ->where('filters.q', trim($search))
            ->has('streets.data', 1)
            ->where('streets.data.0.id', $street->id)
            ->where('streets.data.0.name', $storedName));
    } else {
        $streets = $endpoint === '/api/v1/rubbish/streets' ? $response->json('data') : $response->json();

        expect(array_column($streets, 'id'))->toBe([$street->id])
            ->and(array_column($streets, 'name'))->toBe([$storedName]);
    }
})->with([
    'public web' => '/abfallkalender',
    'V1 envelope' => '/api/v1/rubbish/streets',
    'V2 list' => '/api/v2/rubbish/streets',
])->with([
    'sharp s' => ['Goethestraße', 'Goethestrasse'],
    'reverse sharp s' => ['Goethestrasse', 'Goethestraße'],
    'case insensitive' => ['Goethestraße', 'GOETHESTRASSE'],
    'combined replacements' => ['Grüne Straße', 'Gruene Strasse'],
    'reverse replacements' => ['Gruene Strasse', 'Grüne Straße'],
    'trimmed query' => ['Goethestraße', '  Goethestrasse  '],
]);

it('keeps all as a presence flag in the versioned street APIs', function (string $endpoint, string $allValue): void {
    $current = RubbishStreet::factory()->create(['name' => 'Ackerweg']);
    $old = RubbishStreet::factory()->old()->create(['name' => 'Ziegelweg']);

    $response = $this->getJson($endpoint.'?'.http_build_query(['all' => $allValue, 'q' => 'weg']));
    $response->assertSuccessful();
    $streets = $endpoint === '/api/v1/rubbish/streets' ? $response->json('data') : $response->json();

    expect(array_column($streets, 'id'))->toBe([$current->id, $old->id]);
})->with(['/api/v1/rubbish/streets', '/api/v2/rubbish/streets'])
    ->with(['empty' => '', 'false' => 'false', 'one' => '1']);

it('keeps empty and unmatched street search results in each API envelope', function (string $endpoint): void {
    $last = RubbishStreet::factory()->create(['name' => 'Ziegelweg']);
    $first = RubbishStreet::factory()->create(['name' => 'Ackerweg']);
    RubbishStreet::factory()->old()->create(['name' => 'Alter Weg']);

    $response = $this->getJson($endpoint.'?q=%20%20')->assertSuccessful();
    $streets = $endpoint === '/api/v1/rubbish/streets' ? $response->json('data') : $response->json();
    expect(array_column($streets, 'id'))->toBe([$first->id, $last->id]);

    $response = $this->getJson($endpoint.'?q=missing')->assertSuccessful();
    $streets = $endpoint === '/api/v1/rubbish/streets' ? $response->json('data') : $response->json();
    expect($streets)->toBe([]);
})->with(['/api/v1/rubbish/streets', '/api/v2/rubbish/streets']);

it('keeps public street search paginated and ignores the API all flag', function (): void {
    RubbishStreet::factory()->count(51)->sequence(fn ($sequence) => [
        'name' => sprintf('Testweg %02d', $sequence->index),
    ])->create();
    RubbishStreet::factory()->old()->create(['name' => 'Testweg alt']);

    $this->get('/abfallkalender?q=Testweg&all=1&page=2')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('rubbish/index')
            ->has('streets.data', 1)
            ->where('streets.data.0.name', 'Testweg 50')
            ->where('streets.total', 51)
            ->where('streets.per_page', 50)
            ->where('streets.current_page', 2)
            ->where('streets.prev_page_url', fn (string $url): bool => str_contains($url, 'q=Testweg')));
});
