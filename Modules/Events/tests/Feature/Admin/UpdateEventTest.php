<?php

use Database\Factories\UserFactory;
use Modules\Events\Models\Event;

test('authenticated users can update an event', function () {
    $this->assertCount(0, Event::all());

    $admin = UserFactory::new()->admin()->create();
    $event = Event::factory()->create(['name' => 'Initial name']);

    $this->assertEquals($event->name, 'Initial name');
    $this->assertNull($event->extras->get('collection'));

    $response = $this->actingAs($admin)->put(route('events.update', $event), [
        'name' => 'New Name',
        'collection' => 'Some collection',
    ]);

    tap(Event::withNotPublished()->first(), function ($updatedEvent) use ($response) {
        $this->assertEquals('New Name', $updatedEvent->name);
        $this->assertEquals('Some collection', $updatedEvent->extras?->get('collection'));
        $response->assertRedirect();
    });
});

test('authenticated users can update an event remove collection', function () {

    $this->assertCount(0, Event::all());

    $admin = UserFactory::new()->admin()->create();
    $event = Event::factory()->create([
        'name' => 'Some name',
        'extras' => ['collection' => 'Festival'],
    ]);

    $this->assertEquals('Some name', $event->name);
    $this->assertEquals('Festival', $event->extras->get('collection'));

    $response = $this->actingAs($admin)->put(route('events.update', $event), [
        'name' => 'New Name',
        'collection' => null,
    ]);

    tap(Event::withNotPublished()->first(), function ($updatedEvent) use ($response) {
        $this->assertEquals('New Name', $updatedEvent->name);
        $this->assertNull($updatedEvent->extras?->get('collection'));
        $response->assertRedirect();
    });

});

test('the edit form saves the moments it sends, with their time zone', function () {
    $admin = UserFactory::new()->admin()->create();
    $event = Event::factory()->create(['name' => 'Lichterzauber']);

    $this->actingAs($admin)->put(route('events.update', $event), [
        'name' => 'Lichterzauber',
        'description' => null,
        'start_date' => '2026-12-08T15:00:00.000Z',
        'end_date' => '2026-12-08T20:00:00.000Z',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $event = Event::withNotPublished()->findOrFail($event->id);

    expect($event->start_date->utc()->toIso8601ZuluString())->toBe('2026-12-08T15:00:00Z')
        ->and($event->end_date->utc()->toIso8601ZuluString())->toBe('2026-12-08T20:00:00Z');
});
