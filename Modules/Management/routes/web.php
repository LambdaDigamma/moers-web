<?php

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Events\Http\Controllers\OrganisationEventsController;
use Modules\Management\Http\Controllers\InvitationAcceptanceController;
use Modules\Management\Http\Controllers\OrganisationController;
use Modules\Management\Http\Controllers\OrganisationMembersController;
use Modules\Management\Http\Controllers\OrganisationSettingsController;
use Modules\Management\Http\Routing\OrganisationRoutes;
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
Route::get('organisations', [OrganisationController::class, 'index'])->name('organisations.index');

/*
|--------------------------------------------------------------------------
| Organisation pages
|--------------------------------------------------------------------------
|
| One page per organisation with tabs. Everyone sees the public tabs; members
| see the tabs and actions their role allows. The organisation is always in
| the URL; nothing about a current organisation is kept in the session.
| Every module adds its tabs through OrganisationRoutes.
|
*/

OrganisationRoutes::public(function () {
    Route::get('/', [OrganisationController::class, 'show'])->name('show');
    Route::get('events', [OrganisationEventsController::class, 'index'])->name('events.index');
});

OrganisationRoutes::forMembers(function () {
    Route::get('edit', [OrganisationController::class, 'edit'])->name('edit');

    Route::middleware('can:manageMembers,organisation')
        ->prefix('members')
        ->name('members.')
        ->controller(OrganisationMembersController::class)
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
        ->controller(OrganisationSettingsController::class)
        ->group(function () {
            Route::get('/', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
        });
});

/*
|--------------------------------------------------------------------------
| Invitations
|--------------------------------------------------------------------------
|
| Accepting an invitation needs a verified email.
|
*/

Route::get('invitations/{token}', [InvitationAcceptanceController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{64}')
    ->name('invitations.show');

Route::post('invitations/{token}', [InvitationAcceptanceController::class, 'accept'])
    ->middleware(['auth', 'verified'])
    ->where('token', '[A-Za-z0-9]{64}')
    ->name('invitations.accept');

/*
|--------------------------------------------------------------------------
| Old CMS links
|--------------------------------------------------------------------------
|
| The CMS was a separate section until December 2026; its links in emails and
| bookmarks lead to the same pages under /organisations.
|
*/

Route::get('cms/invitations/{token}', fn (string $token): RedirectResponse => redirect()->route('invitations.show', $token))
    ->where('token', '[A-Za-z0-9]{64}');
Route::get('cms/{path?}', fn (Request $request, ?string $path = null): RedirectResponse => redirect(
    '/organisations'.($path === null ? '' : '/'.$path).($request->getQueryString() === null ? '' : '?'.$request->getQueryString()),
))->where('path', '.*');
