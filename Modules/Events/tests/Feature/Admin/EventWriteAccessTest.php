<?php

use Database\Factories\UserFactory;
use Modules\Events\Models\Event;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\json;

dataset('event write routes', [
    'edit page' => ['GET', '/events/{id}/edit'],
    'venue edit page' => ['GET', '/events/{id}/venue/edit'],
    'update' => ['PUT', '/events/{id}'],
    'update place' => ['PUT', '/events/{id}/place'],
    'store' => ['POST', '/events'],
    'archive' => ['POST', '/events/{id}/archive'],
    'unarchive' => ['POST', '/events/{id}/unarchive'],
    'publish' => ['POST', '/events/{id}/publish'],
    'unpublish' => ['POST', '/events/{id}/unpublish'],
]);

test('a signed-in user without admin access cannot change events', function (string $method, string $uri) {
    $event = Event::factory()->create(['name' => ['de' => 'Original']]);
    actingAs(UserFactory::new()->create());

    json($method, str_replace('{id}', (string) $event->id, $uri), ['name' => 'Changed'])->assertForbidden();

    $event->refresh();
    expect($event->getTranslation('name', 'de'))->toBe('Original')
        ->and($event->published_at)->toBeNull()
        ->and($event->archived_at)->toBeNull()
        ->and(Event::query()->withNotPublished()->withArchived()->count())->toBe(1);
})->with('event write routes');

test('a guest is sent to the login page', function () {
    $event = Event::factory()->create();

    get("/events/{$event->id}/edit")->assertRedirect(route('login'));
});
