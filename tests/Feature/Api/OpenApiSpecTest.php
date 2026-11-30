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

test('the documented versions match the released versions', function () {
    $spec = committedOpenApiSpec();

    expect($spec['components']['parameters']['MoersVersion']['schema']['enum'])->toBe(ApiVersion::supported())
        ->and($spec['info']['version'])->toBe(ApiVersion::latest()->value);
});
