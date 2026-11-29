<?php

use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Event as EventDispatcher;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Modules\Events\Models\Event;
use Modules\Events\Providers\EventsServiceProvider;
use Modules\Locations\Providers\LocationsServiceProvider;
use Modules\Management\Providers\ManagementServiceProvider;
use Modules\Multimedia\Providers\MultimediaServiceProvider;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;
use Modules\News\Providers\NewsServiceProvider;
use Modules\Parking\Providers\ParkingServiceProvider;
use Modules\Waste\Providers\WasteServiceProvider;

it('loads module configuration and makes its views available for use and publication', function (
    string $module,
    string $provider,
    string $configKey,
    mixed $configValue,
) {
    $namespace = strtolower($module);
    $sourceViews = module_path($module, 'resources/views');

    expect(app()->getProvider($provider))->not->toBeNull()
        ->and(config($configKey))->toBe($configValue)
        ->and(View::exists($namespace.'::index'))->toBeTrue()
        ->and(ServiceProvider::pathsToPublish(provider: $provider, group: $namespace.'-module-views'))
        ->toHaveKey($sourceViews, resource_path('views/modules/'.$namespace));
})->with([
    'events' => ['Events', EventsServiceProvider::class, 'events.event_default_duration', 30],
    'locations' => ['Locations', LocationsServiceProvider::class, 'locations.name', 'Locations'],
    'management' => ['Management', ManagementServiceProvider::class, 'management.name', 'Management'],
    'multimedia' => ['Multimedia', MultimediaServiceProvider::class, 'multimedia.name', 'Multimedia'],
    'news' => ['News', NewsServiceProvider::class, 'news.post_model', Post::class],
    'parking' => ['Parking', ParkingServiceProvider::class, 'parking.name', 'Parking'],
    'waste' => ['Waste', WasteServiceProvider::class, 'waste.name', 'Waste'],
]);

it('keeps hidden records accessible through inclusive management route bindings', function (string $binding, string $model) {
    $factory = $model::factory();

    if ($model !== Feed::class) {
        $factory = $factory->notPublished()->archived();
    }

    $record = $factory->create();
    $record->delete();

    expect($model::query()->find($record->id))->toBeNull();

    $resolve = Route::getBindingCallback($binding);

    expect($resolve($record->id)->is($record))->toBeTrue()
        ->and(fn () => $resolve(-1))->toThrow(ModelNotFoundException::class);
})->with([
    'events' => ['anyevent', Event::class],
    'posts' => ['anypost', Post::class],
    'feeds' => ['anyfeed', Feed::class],
]);

it('registers the email verification listener once across all modules', function () {
    $listeners = collect(EventDispatcher::getRawListeners()[Registered::class] ?? [])
        ->filter(fn ($listener): bool => $listener === SendEmailVerificationNotification::class);

    expect($listeners)->toHaveCount(1);
});
