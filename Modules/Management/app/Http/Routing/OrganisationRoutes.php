<?php

namespace Modules\Management\Http\Routing;

use Closure;
use Illuminate\Support\Facades\Route;
use Modules\Management\Http\Middleware\OrganisationPage;

/**
 * The pages of one organisation, /organisations/{organisation}/…, named organisations.…. Every
 * module registers its organisation pages here, so they share the same header, tabs and checks.
 * Public pages are open to everyone; pages for members need a verified email and membership.
 */
final class OrganisationRoutes
{
    public static function public(Closure $routes): void
    {
        Route::middleware([OrganisationPage::class])
            ->prefix('organisations/{organisation:slug}')
            ->name('organisations.')
            ->group($routes);
    }

    public static function forMembers(Closure $routes): void
    {
        Route::middleware(['auth', 'verified', OrganisationPage::class, 'can:view,organisation'])
            ->prefix('organisations/{organisation:slug}')
            ->name('organisations.')
            ->group($routes);
    }
}
