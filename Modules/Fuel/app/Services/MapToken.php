<?php

namespace Modules\Fuel\Services;

use Firebase\JWT\JWT;
use Throwable;

class MapToken
{
    public function forWeb(): ?string
    {
        $token = config('services.apple.maps_web_token');
        if (filled($token)) {
            return $token;
        }

        $origin = parse_url(config('app.url'), PHP_URL_HOST);
        $key = config('services.apple.maps_key');
        $team = config('services.apple.team');
        $keyId = config('services.apple.maps_key_id');
        if (! $origin || ! $key || ! $team || ! $keyId) {
            return null;
        }

        try {
            return JWT::encode([
                'iss' => $team,
                'iat' => now()->timestamp,
                'exp' => now()->addMinutes(30)->timestamp,
                'scope' => 'mapkit_js',
                'origin' => $origin,
            ], $key, 'ES256', $keyId);
        } catch (Throwable) {
            return null;
        }
    }
}
