<?php

use App\Api\ApiVersion;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use L5Swagger\GeneratorFactory;
use Symfony\Component\Yaml\Yaml;

/**
 * @return array<string, mixed>
 */
function committedOpenApiSpec(): array
{
    return Yaml::parseFile(base_path('openapi.yml'));
}

test('the committed spec matches the attributes in the code', function () {
    $directory = storage_path('framework/testing/openapi-'.Str::random(8));
    config(['l5-swagger.documentations.default.paths.docs' => $directory]);

    try {
        app(GeneratorFactory::class)->make('default')->generateDocs();

        expect(File::get($directory.'/openapi.yml'))->toBe(
            File::get(base_path('openapi.yml')),
            'openapi.yml is out of date. Run `composer api:spec` and commit the result.'
        );
    } finally {
        File::deleteDirectory($directory);
    }
});

test('every festival api route is documented', function () {
    $operationIds = collect(committedOpenApiSpec()['paths'])
        ->flatMap(fn (array $operations): array => array_column($operations, 'operationId'))
        ->all();

    $routeNames = collect(app('router')->getRoutes()->getRoutes())
        ->map(fn (Route $route): ?string => $route->getName())
        ->filter(fn (?string $name): bool => $name !== null && str_starts_with($name, 'festival.v1.'))
        ->values()
        ->all();

    expect($routeNames)->not->toBeEmpty()
        ->and(array_diff($routeNames, $operationIds))->toBe([]);
});

test('every named api route of the app and its modules is documented', function () {
    $operationIds = collect(committedOpenApiSpec()['paths'])
        ->flatMap(fn (array $operations): array => array_column($operations, 'operationId'))
        ->all();

    $routeNames = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/'))
        ->filter(fn (Route $route): bool => str_starts_with($route->getActionName(), 'App\\')
            || (str_starts_with($route->getActionName(), 'Modules\\') && ! str_starts_with($route->getActionName(), 'Modules\\Management\\')))
        ->map(fn (Route $route): ?string => $route->getName())
        ->filter()
        ->values()
        ->all();

    expect($routeNames)->toContain('api.v1.events.index', 'api.locations.show', 'v2.tracker.index')
        ->and(array_values(array_diff($routeNames, $operationIds)))->toBe([]);
});

test('every documented operation belongs to a route', function () {
    $routeNames = collect(app('router')->getRoutes()->getRoutes())
        ->map(fn (Route $route): ?string => $route->getName())
        ->filter()
        ->all();

    $operationIds = collect(committedOpenApiSpec()['paths'])
        ->flatMap(fn (array $operations): array => array_column($operations, 'operationId'))
        ->all();

    expect(array_values(array_diff($operationIds, $routeNames)))->toBe([]);
});

test('the documented versions match the released versions', function () {
    $spec = committedOpenApiSpec();

    expect($spec['components']['parameters']['MoersVersion']['schema']['enum'])->toBe(ApiVersion::supported())
        ->and($spec['info']['version'])->toBe(ApiVersion::latest()->value);
});
