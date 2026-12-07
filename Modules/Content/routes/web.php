<?php

use Illuminate\Support\Facades\Route;
use Modules\Content\Http\Controllers\OrganisationAssetController;
use Modules\Content\Http\Controllers\OrganisationPageController;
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
            Route::get('{asset}/edit', 'edit')->name('edit');
            Route::put('{asset}', 'update')->name('update');
            Route::delete('{asset}', 'destroy')->middleware('can:deleteContent,organisation')->name('destroy');
        });

    Route::prefix('pages')
        ->name('pages.')
        ->controller(OrganisationPageController::class)
        ->where(['page' => '[0-9a-fA-F-]{36}', 'revision' => '[0-9]+'])
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('screens', 'assignScreen')->name('screens.update');
            Route::get('posts', 'searchPosts')->name('posts.search');
            Route::get('{page}/edit', 'edit')->name('edit');
            Route::put('{page}', 'update')->name('update');
            Route::post('{page}/publish', 'publish')->name('publish');
            Route::post('{page}/unpublish', 'unpublish')->name('unpublish');
            Route::post('{page}/revisions', 'storeRevision')->name('revisions.store');
            Route::get('{page}/revisions/{revision}', 'showRevision')->name('revisions.show');
            Route::post('{page}/revisions/{revision}/restore', 'restore')->name('restore');
            Route::post('{page}/discard', 'discard')->name('discard');
            Route::delete('{page}', 'destroy')->name('destroy');
        });
});
