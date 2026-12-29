<?php

use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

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
