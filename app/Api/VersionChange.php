<?php

namespace App\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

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
     * The names of the routes whose responses the change affects; `*` matches any characters.
     * The spec lists the change on the matching operations.
     *
     * @return list<string>
     */
    abstract public function routes(): array;

    /**
     * Turn the payload from the new shape into the shape of the previous version.
     *
     * Only successful (2xx) responses are downgraded. Error bodies (404, 422, …) have the same
     * shape in every version and never reach this method.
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
        $routeName = $request->route()?->getName();

        return is_string($routeName) && $this->affectsRoute($routeName);
    }

    /**
     * Whether the change affects the route of the given name, which is also the operationId of
     * its operation in the spec.
     */
    public function affectsRoute(string $routeName): bool
    {
        return Str::is($this->routes(), $routeName);
    }
}
