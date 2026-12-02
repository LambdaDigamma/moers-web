<?php

use Illuminate\Support\Facades\Route;
use Modules\Management\Http\Routing\CmsRoutes;
use Modules\News\Http\Controllers\Cms\CmsFeedController;
use Modules\News\Http\Controllers\Cms\CmsNewsTabController;
use Modules\News\Http\Controllers\Cms\CmsPostController;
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

Route::redirect('/posts/{path?}', '/cms')->where('path', '.*');
Route::redirect('/feeds/{path?}', '/cms')->where('path', '.*');

CmsRoutes::forOrganisation(function () {
    Route::prefix('posts')->name('posts.')->controller(CmsPostController::class)->group(function () {
        Route::get('/', 'index')->name('index');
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

    Route::prefix('feeds')->name('feeds.')->controller(CmsFeedController::class)->group(function () {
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

    Route::prefix('news-tab')->name('news-tab.')->controller(CmsNewsTabController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('order', 'reorder')->name('reorder');
        Route::put('{section}', 'update')->whereNumber('section')->name('update');
        Route::delete('{section}', 'destroy')->whereNumber('section')->middleware('can:arrangeNews,organisation')->name('destroy');
    });
});
