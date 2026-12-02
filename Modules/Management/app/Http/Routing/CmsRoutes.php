<?php

namespace Modules\Management\Http\Routing;

use Closure;
use Illuminate\Support\Facades\Route;
use Modules\Management\Http\Middleware\ShareCmsContext;

/**
 * The route group of one organisation in the CMS, /cms/{organisation}/…, named cms.…: signed in
 * with a verified email, a member of the organisation, with the CMS context shared. Every
 * module registers its CMS pages through it, so they all sit behind the same checks.
 */
final class CmsRoutes
{
    public static function forOrganisation(Closure $routes): void
    {
        Route::middleware(['auth', 'verified', ShareCmsContext::class, 'can:view,organisation'])
            ->prefix('cms/{organisation:slug}')
            ->name('cms.')
            ->group($routes);
    }
}
