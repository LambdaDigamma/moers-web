<?php

use Illuminate\Support\Facades\Route;
use Modules\Events\Http\Controllers\OrganisationEventsController;
use Modules\Management\Http\Controllers\Cms\CmsController;
use Modules\Management\Http\Controllers\OrganisationController;
use Modules\Management\Http\Middleware\ShareCmsContext;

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

Route::get('organisations/create', [OrganisationController::class, 'create'])->name('organisations.create');
Route::post('organisations', [OrganisationController::class, 'store'])->name('organisations.store');
Route::get('organisations/{organisation:slug}', [OrganisationController::class, 'show'])->name('organisations.show');
Route::get('organisations/{organisation:slug}/edit', [OrganisationController::class, 'edit'])->name('organisations.edit');
Route::get('organisations/{organisation:slug}/events', [OrganisationEventsController::class, 'index'])->name('organisations.events.index');
Route::get('organisations', [OrganisationController::class, 'index'])->name('organisations.index');

/*
|--------------------------------------------------------------------------
| CMS
|--------------------------------------------------------------------------
|
| The organisation is always explicit in the URL (/cms/{organisation}/…);
| nothing about the current organisation is kept in the session. Every
| route authorizes through OrganisationPolicy. Later sections (posts,
| events, pages, …) add their routes inside the organisation group.
|
*/

Route::middleware('auth')->prefix('cms')->name('cms.')->group(function () {
    Route::get('/', [CmsController::class, 'index'])->name('index');

    Route::prefix('{organisation:slug}')
        ->middleware([ShareCmsContext::class, 'can:view,organisation'])
        ->group(function () {
            Route::get('/', [CmsController::class, 'dashboard'])->name('dashboard');
        });
});
