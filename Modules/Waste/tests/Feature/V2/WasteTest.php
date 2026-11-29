<?php

namespace Feature;

use Modules\Waste\Models\RubbishStreet;

use function Pest\Laravel\getJson;

test('street list current streets', function () {
    RubbishStreet::factory(10)
        ->create();

    getJson('/api/v2/rubbish/streets')
        ->assertStatus(200)
        ->assertJsonCount(10);
});

test('street list old and new streets', function () {
    $currentStreets = RubbishStreet::factory(8)->create();
    RubbishStreet::factory(10)->old()->create();

    getJson('/api/v2/rubbish/streets')
        ->assertStatus(200)
        ->assertJsonCount(8);
});

test('street list finds ascii umlaut variants', function () {
    RubbishStreet::factory()->create(['name' => 'Goethestraße']);

    getJson('/api/v2/rubbish/streets?q=Goethestrasse')
        ->assertStatus(200)
        ->assertJsonCount(1)
        ->assertJsonFragment(['name' => 'Goethestraße']);
});
