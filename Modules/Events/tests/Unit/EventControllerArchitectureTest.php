<?php

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller;

arch('event controllers do not reimplement the application controller foundation')
    ->expect('Modules\\Events\\Http\\Controllers')
    ->not->toUse([
        Controller::class,
        AuthorizesRequests::class,
        DispatchesJobs::class,
        ValidatesRequests::class,
    ]);
