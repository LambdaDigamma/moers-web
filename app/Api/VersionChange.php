<?php

namespace App\Api;

use Illuminate\Http\Request;

/**
 * A breaking change introduced by an API version.
 *
 * Controllers always build the latest response shape. A version change knows how to turn a
 * response of the version that introduced it back into the shape of the previous version.
 */
abstract class VersionChange
{
    /**
     * A one-line, client-facing description of the change for the changelog.
     */
    abstract public function description(): string;

    /**
     * The names of the routes whose responses the change affects; wildcards are allowed. The
     * spec lists the change on the matching operations.
     *
     * @return list<string>
     */
    abstract public function routes(): array;

    /**
     * Turn the payload from the new shape into the shape of the previous version.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    abstract public function downgrade(array $payload, Request $request): array;

    /**
     * Whether the change affects the response of the given request.
     */
    public function appliesTo(Request $request): bool
    {
        return $request->routeIs(...$this->routes());
    }

    /**
     * Whether the change affects the operation of the given route name.
     */
    public function affectsRoute(string $routeName): bool
    {
        foreach ($this->routes() as $pattern) {
            if (fnmatch($pattern, $routeName)) {
                return true;
            }
        }

        return false;
    }
}
