<?php

namespace Modules\Waste\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnniAttribution
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($response->isSuccessful()) {
            $response->headers->set('Link', '<https://abfallkalender.enni.de/>; rel="author"; title="ENNI, abfallkalender.enni.de (adapted for Mein Moers)", '.
                '<https://www.govdata.de/dl-de/by-2-0>; rel="license"; title="dl-de/by-2-0"', false);
        }

        return $response;
    }
}
