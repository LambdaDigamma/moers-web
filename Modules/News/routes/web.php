<?php

use Illuminate\Support\Facades\Route;
use Modules\Management\Http\Routing\OrganisationRoutes;
use Modules\News\Http\Controllers\OrganisationFeedController;
use Modules\News\Http\Controllers\OrganisationNewsTabController;
use Modules\News\Http\Controllers\OrganisationPostController;
use Modules\News\Http\Controllers\PostController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/news', [PostController::class, 'index'])->name('news.index');
Route::get('/news/{anypost}', [PostController::class, 'show'])->name('news.show');

Route::redirect('/posts/{path?}', '/organisations')->where('path', '.*');
Route::redirect('/feeds/{path?}', '/organisations')->where('path', '.*');

OrganisationRoutes::public(function () {
    Route::get('posts', [OrganisationPostController::class, 'index'])->name('posts.index');
});

OrganisationRoutes::forMembers(function () {
    Route::prefix('posts')->name('posts.')->controller(OrganisationPostController::class)->group(function () {
        Route::get('create', 'create')->middleware('can:createContent,organisation')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('{post}/edit', 'edit')->whereNumber('post')->name('edit');
        Route::put('{post}', 'update')->whereNumber('post')->name('update');
        Route::post('{post}/content-images', 'storeContentImage')->whereNumber('post')->name('content-images.store');
        Route::post('{post}/publish', 'publish')->whereNumber('post')->name('publish');
        Route::post('{post}/unpublish', 'unpublish')->whereNumber('post')->name('unpublish');
        Route::post('{post}/archive', 'archive')->whereNumber('post')->name('archive');
        Route::post('{post}/unarchive', 'unarchive')->whereNumber('post')->name('unarchive');
    });

    Route::prefix('feeds')->name('feeds.')->controller(OrganisationFeedController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('can:arrangeNews,organisation')->group(function () {
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{feed}/edit', 'edit')->whereNumber('feed')->name('edit');
            Route::put('{feed}', 'update')->whereNumber('feed')->name('update');
            Route::delete('{feed}', 'destroy')->whereNumber('feed')->name('destroy');
            Route::post('{feed}/restore', 'restore')->whereNumber('feed')->name('restore');
        });
    });

    Route::prefix('news-tab')->name('news-tab.')->controller(OrganisationNewsTabController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('order', 'reorder')->name('reorder');
        Route::put('{section}', 'update')->whereNumber('section')->name('update');
        Route::delete('{section}', 'destroy')->whereNumber('section')->middleware('can:arrangeNews,organisation')->name('destroy');
    });
});
