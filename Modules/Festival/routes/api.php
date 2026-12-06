<?php

use Illuminate\Support\Facades\Route;
use Modules\Festival\Http\Controllers\AppConfigController;
use Modules\Festival\Http\Controllers\EventController;
use Modules\Festival\Http\Controllers\MapLayerController;
use Modules\Festival\Http\Controllers\NewsController;
use Modules\Festival\Http\Controllers\PageController;
use Modules\Festival\Http\Controllers\StreamController;
use Modules\Festival\Http\Controllers\VenueController;

Route::middleware('cache.headers:public;max_age=300;etag')->group(function (): void {
    Route::get('events', [EventController::class, 'index'])->name('events.index');
    Route::get('events/{event}', [EventController::class, 'show'])->whereNumber('event')->name('events.show');
    Route::get('venues', [VenueController::class, 'index'])->name('venues.index');
    Route::get('venues/{venue}', [VenueController::class, 'show'])->whereNumber('venue')->name('venues.show');
    Route::get('news/feed', [NewsController::class, 'feed'])->name('news.feed');
    Route::get('news/{post}', [NewsController::class, 'show'])->whereNumber('post')->name('news.show');
    Route::get('screens/news', [PageController::class, 'news'])->name('screens.news');
    Route::get('pages/{page}', [PageController::class, 'show'])->whereUuid('page')->name('pages.show');
    Route::get('map/layers', [MapLayerController::class, 'index'])->name('map.layers.index');
});

Route::get('stream', [StreamController::class, 'show'])
    ->middleware('cache.headers:public;max_age=60;etag')
    ->name('stream.show');

Route::get('app-config', [AppConfigController::class, 'show'])
    ->middleware('cache.headers:public;max_age=0;must_revalidate;etag')
    ->name('app-config.show');
