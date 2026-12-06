<?php

use Illuminate\Support\Facades\Route;
use Modules\Content\Http\Controllers\OrganisationAssetController;
use Modules\Management\Http\Routing\OrganisationRoutes;

OrganisationRoutes::forMembers(function () {
    Route::prefix('assets/{container}')
        ->name('assets.')
        ->controller(OrganisationAssetController::class)
        ->where(['container' => '[a-z][a-z0-9_]*', 'asset' => '[0-9]+'])
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('{asset}/replace', 'replace')->name('replace');
            Route::put('{asset}', 'update')->name('update');
            Route::delete('{asset}', 'destroy')->middleware('can:deleteContent,organisation')->name('destroy');
        });
});
