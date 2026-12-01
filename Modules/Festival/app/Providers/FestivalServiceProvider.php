<?php

namespace Modules\Festival\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class FestivalServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware('api')
            ->prefix('api/v2/festival')
            ->name('festival.v2.')
            ->group(module_path('Festival', '/routes/api.php'));
    }
}
