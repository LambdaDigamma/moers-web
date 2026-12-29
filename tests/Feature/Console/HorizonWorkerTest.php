<?php

use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\ProvisioningPlan;

it('processes a pending job with the Horizon worker', function (): void {
    $queue = Queue::connection('database');
    $queue->push(CallQueuedClosure::create(static function (): void {
        Cache::put('horizon-worker-ran', true);
    }), queue: 'worker-test');

    $this->artisan('horizon:work', [
        'connection' => 'database',
        '--queue' => 'worker-test',
        '--once' => true,
        '--sleep' => 0,
    ])->assertSuccessful();

    expect(Cache::get('horizon-worker-ran'))->toBeTrue()
        ->and($queue->size('worker-test'))->toBe(0);
});

it('leaves the next queued job for a fresh production worker', function (): void {
    $queue = Queue::connection('database');
    foreach (['worker-first', 'worker-second'] as $name) {
        $queue->push(CallQueuedClosure::create(static function () use ($name): void {
            Cache::put($name, true);
        }), queue: 'worker-memory');
    }

    $options = [
        'connection' => 'database',
        '--queue' => 'worker-memory',
        '--max-jobs' => ProvisioningPlan::get('test')->optionsFor('production', 'supervisor-1')->maxJobs,
        '--memory' => 0,
        '--stop-when-empty' => true,
        '--sleep' => 0,
    ];

    $this->artisan('horizon:work', $options)->assertSuccessful();

    expect(Cache::get('worker-first'))->toBeTrue()
        ->and(Cache::has('worker-second'))->toBeFalse()
        ->and($queue->size('worker-memory'))->toBe(1);

    $this->artisan('horizon:work', $options)->assertSuccessful();

    expect(Cache::get('worker-second'))->toBeTrue()
        ->and($queue->size('worker-memory'))->toBe(0);
});
