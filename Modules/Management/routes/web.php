<?php

use Illuminate\Support\Facades\Route;
use Modules\Events\Http\Controllers\OrganisationEventsController;
use Modules\Management\Http\Controllers\Cms\CmsController;
use Modules\Management\Http\Controllers\Cms\CmsMembersController;
use Modules\Management\Http\Controllers\Cms\CmsSettingsController;
use Modules\Management\Http\Controllers\Cms\InvitationAcceptanceController;
use Modules\Management\Http\Controllers\OrganisationController;
use Modules\Management\Http\Middleware\ShareCmsContext;
use Modules\Management\Models\Organisation;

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

Route::middleware(['auth', 'can:create,'.Organisation::class])->group(function () {
    Route::get('organisations/create', [OrganisationController::class, 'create'])->name('organisations.create');
    Route::post('organisations', [OrganisationController::class, 'store'])->name('organisations.store');
});
Route::get('organisations/{organisation:slug}', [OrganisationController::class, 'show'])->name('organisations.show');
Route::get('organisations/{organisation:slug}/edit', [OrganisationController::class, 'edit'])->name('organisations.edit');
Route::get('organisations/{organisation:slug}/events', [OrganisationEventsController::class, 'index'])->name('organisations.events.index');
Route::get('organisations', [OrganisationController::class, 'index'])->name('organisations.index');

/*
|--------------------------------------------------------------------------
| CMS
|--------------------------------------------------------------------------
|
| The whole CMS, including accepting an invitation, needs a verified email.
| The organisation is always explicit in the URL (/cms/{organisation}/…);
| nothing about the current organisation is kept in the session. Every
| route authorizes through OrganisationPolicy. Later sections (posts,
| events, pages, …) add their routes inside the organisation group.
|
*/

Route::get('cms/invitations/{token}', [InvitationAcceptanceController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{64}')
    ->name('cms.invitations.show');

Route::middleware(['auth', 'verified'])->prefix('cms')->name('cms.')->group(function () {
    Route::get('/', [CmsController::class, 'index'])->name('index');

    Route::post('invitations/{token}', [InvitationAcceptanceController::class, 'accept'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->name('invitations.accept');

    Route::prefix('{organisation:slug}')
        ->middleware([ShareCmsContext::class, 'can:view,organisation'])
        ->group(function () {
            Route::get('/', [CmsController::class, 'dashboard'])->name('dashboard');

            Route::middleware('can:manageMembers,organisation')
                ->prefix('members')
                ->name('members.')
                ->controller(CmsMembersController::class)
                ->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->name('store');
                    Route::patch('{member}', 'update')->whereNumber('member')->name('update');
                    Route::delete('{member}', 'destroy')->whereNumber('member')->name('destroy');
                    Route::post('invitations/{invitation}/resend', 'resendInvitation')->scopeBindings()->name('invitations.resend');
                    Route::delete('invitations/{invitation}', 'cancelInvitation')->scopeBindings()->name('invitations.destroy');
                });

            Route::middleware('can:update,organisation')
                ->prefix('settings')
                ->name('settings.')
                ->controller(CmsSettingsController::class)
                ->group(function () {
                    Route::get('/', 'edit')->name('edit');
                    Route::put('/', 'update')->name('update');
                });
        });
});
