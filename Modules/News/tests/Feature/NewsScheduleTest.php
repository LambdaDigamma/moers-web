<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Modules\News\Providers\NewsServiceProvider;

it('schedules the external post import once at its configured cadence', function (): void {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event): bool => str_ends_with($event->command ?? '', ' posts:import-external'));

    expect($events)->toHaveCount(1)
        ->and($events->sole()->expression)->toBe(config('news.rss_import_cron'));
});

it('uses a custom external post import cadence when the module boots', function (): void {
    config()->set('news.rss_import_cron', '25 */2 * * *');
    app()->instance(Schedule::class, new Schedule);

    (new NewsServiceProvider(app()))->boot();

    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event): bool => str_ends_with($event->command ?? '', ' posts:import-external'));

    expect($events)->toHaveCount(1)
        ->and($events->sole()->expression)->toBe('25 */2 * * *');
});
