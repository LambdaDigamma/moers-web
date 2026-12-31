<?php

namespace Modules\Fuel\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Fuel\Console\Commands\ImportFuelArchive;
use Modules\Fuel\Console\Commands\RefreshFuelPrices;

class FuelServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Fuel', 'database/migrations'));
        $this->commands([RefreshFuelPrices::class, ImportFuelArchive::class]);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(module_path('Fuel', 'routes/web.php'));
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(module_path('Fuel', 'routes/api.php'));
        }
    }
}
