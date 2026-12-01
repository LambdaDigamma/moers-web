<?php

use App\Http\Middleware\EnsureAdminAccess;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveApiVersion;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Lambdadigamma\LaravelApiLanguage\Http\Middleware\AcceptLanguageMiddleware;
use Lambdadigamma\LaravelApiLanguage\Http\Middleware\ContentLanguageMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->encryptCookies(except: ['appearance']);
        $middleware->alias([
            'admin.access' => EnsureAdminAccess::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->api(append: [
            AcceptLanguageMiddleware::class,
            ContentLanguageMiddleware::class,
            ResolveApiVersion::class,
        ]);

        $middleware->appendToPriorityList(SubstituteBindings::class, SetCacheHeaders::class);
        $middleware->appendToPriorityList(SetCacheHeaders::class, ResolveApiVersion::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson()
        );
        $exceptions->render(fn (NotFoundHttpException $exception, Request $request) => $request->is('api/v2/*')
            ? response()->json(['message' => 'Not Found'], 404)
            : null);
    })->create();
