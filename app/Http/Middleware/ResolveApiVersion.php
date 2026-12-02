<?php

namespace App\Http\Middleware;

use App\Api\ApiVersion;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pins the request to the dated API version from the version header (the oldest version when
 * absent) and downgrades successful latest-shape JSON responses to that version. Error bodies
 * have one shape in every version and are never downgraded. Responses vary by the
 * version and by the requested language, so caches keep one copy per combination.
 *
 * Runs inside SetCacheHeaders (see the middleware priority in bootstrap/app.php), so ETags are
 * computed from the downgraded payload.
 */
class ResolveApiVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) config('api.header');
        $requested = $request->header($header);

        if ($requested !== null && ! ApiVersion::isKnown($requested)) {
            return response()->json([
                'message' => "Unknown API version [{$requested}].",
                'supported_versions' => ApiVersion::supported(),
            ], 400, [$header => (string) ApiVersion::oldest()])->setVary($header, false);
        }

        $version = $requested === null ? ApiVersion::oldest() : new ApiVersion($requested);

        $response = $next($request);

        if ($response instanceof JsonResponse && $response->isSuccessful()) {
            $this->downgrade($response, $request, $version);
        }

        $response->headers->set($header, (string) $version);
        $response->setVary([$header, 'Accept-Language'], false);

        return $response;
    }

    private function downgrade(JsonResponse $response, Request $request, ApiVersion $version): void
    {
        $changes = array_filter(
            $version->changesToDowngrade(),
            fn ($change): bool => $change->appliesTo($request),
        );

        if ($changes === []) {
            return;
        }

        $payload = $response->getData(true);

        if (! is_array($payload)) {
            return;
        }

        foreach ($changes as $change) {
            $payload = $change->downgrade($payload, $request);
        }

        $response->setData($payload);
    }
}
