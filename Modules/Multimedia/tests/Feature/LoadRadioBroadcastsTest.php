<?php

use Modules\Management\Models\Organisation;
use Modules\Multimedia\Models\RadioBroadcast;

test('load radio entries', function () {

    $this->artisan('radio-broadcasts:load')
        ->expectsOutput('Loading radio broadcasts...')
        ->expectsOutput('Created or updated broadcasts.')
        ->assertExitCode(0);

    expect(RadioBroadcast::query()->ownedBy(Organisation::city())->count())->toBe(RadioBroadcast::query()->count());

});
