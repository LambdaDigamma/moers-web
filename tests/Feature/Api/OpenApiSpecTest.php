<?php

use App\Api\ApiVersion;
use App\Api\VersionChange;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use L5Swagger\GeneratorFactory;
use Symfony\Component\Yaml\Yaml;

use function Pest\Laravel\getJson;

/**
 * @return array<string, mixed>
 */
function committedOpenApiSpec(): array
{
    return Yaml::parseFile(base_path('openapi.yml'));
}

/**
 * Generates the spec from the code into a temporary directory and returns its YAML.
 */
function generateOpenApiSpec(): string
{
    $directory = storage_path('framework/testing/openapi-'.Str::random(8));
    config(['l5-swagger.documentations.default.paths.docs' => $directory]);

    try {
        app(GeneratorFactory::class)->make('default')->generateDocs();

        return File::get($directory.'/openapi.yml');
    } finally {
        File::deleteDirectory($directory);
    }
}

test('the committed spec matches the attributes in the code', function () {
    expect(generateOpenApiSpec())->toBe(
        File::get(base_path('openapi.yml')),
        'openapi.yml is out of date. Run `composer api:spec` and commit the result.'
    );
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

test('operations list the version changes that affect them', function () {
    app()->bind('test.sections-subtitle', fn () => new class extends VersionChange
    {
        public function description(): string
        {
            return 'Sections have a `subtitle`.';
        }

        public function routes(): array
        {
            return ['festival.v1.news.feed'];
        }

        public function downgrade(array $payload, Request $request): array
        {
            return $payload;
        }
    });

    config(['api.versions' => ['2026-12-01' => [], '2027-03-01' => ['test.sections-subtitle']]]);

    $paths = Yaml::parse(generateOpenApiSpec())['paths'];

    expect($paths['/v1/festival/news/feed']['get']['x-moers-version-changes'])->toBe([
        ['version' => '2027-03-01', 'description' => 'Sections have a `subtitle`.'],
    ])
        ->and($paths['/v1/festival/news/feed']['get']['description'])->toContain('- `2027-03-01`: Sections have a `subtitle`.')
        ->and($paths['/v1/festival/news/{post}']['get'])->not->toHaveKey('x-moers-version-changes');
});

test('operations document the caching of their routes', function () {
    $paths = committedOpenApiSpec()['paths'];

    $cached = $paths['/v1/festival/news/feed']['get'];

    expect($cached['x-moers-cache'])->toBe(['max_age' => 300, 'public' => true, 'etag' => true])
        ->and($cached['responses'])->toHaveKey(304)
        ->and($cached['responses'][200]['headers'])->toHaveKeys(['ETag', 'Cache-Control'])
        ->and(array_column($cached['parameters'], '$ref'))->toContain('#/components/parameters/IfNoneMatch');

    $uncached = $paths['/v1/events']['get'];

    expect($uncached)->not->toHaveKey('x-moers-cache')
        ->and($uncached['responses'])->not->toHaveKey(304);
});

test('a 304 for a still current etag matches the spec', function () {
    $etag = getJson('/api/v1/festival/update/app/ios')->assertOk()->headers->get('ETag');

    getJson('/api/v1/festival/update/app/ios', ['If-None-Match' => $etag])->assertStatus(304);
});
