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
 * The committed documents by l5-swagger documentation name.
 */
const OPEN_API_DOCUMENTS = ['default' => 'openapi.yml', 'festival' => 'openapi-festival.yml'];

/**
 * @return array<string, mixed>
 */
function committedOpenApiSpec(string $documentation = 'default'): array
{
    return Yaml::parseFile(base_path(OPEN_API_DOCUMENTS[$documentation]));
}

/**
 * @return list<string>
 */
function documentedOperationIds(): array
{
    return collect(array_keys(OPEN_API_DOCUMENTS))
        ->flatMap(fn (string $documentation): array => collect(committedOpenApiSpec($documentation)['paths'])
            ->flatMap(fn (array $operations): array => array_column($operations, 'operationId'))
            ->all())
        ->values()
        ->all();
}

/**
 * Generates a document from the code into a temporary directory and returns its YAML.
 */
function generateOpenApiSpec(string $documentation = 'default'): string
{
    $directory = storage_path('framework/testing/openapi-'.Str::random(8));
    config(["l5-swagger.documentations.{$documentation}.paths.docs" => $directory]);

    try {
        app(GeneratorFactory::class)->make($documentation)->generateDocs();

        return File::get($directory.'/'.OPEN_API_DOCUMENTS[$documentation]);
    } finally {
        File::deleteDirectory($directory);
    }
}

test('the committed documents match the attributes in the code', function (string $documentation) {
    expect(generateOpenApiSpec($documentation))->toBe(
        File::get(base_path(OPEN_API_DOCUMENTS[$documentation])),
        OPEN_API_DOCUMENTS[$documentation].' is out of date. Run `composer api:spec` and commit the result.'
    );
})->with(array_keys(OPEN_API_DOCUMENTS));

test('the festival document holds exactly the v2 festival routes', function () {
    $operationIds = collect(committedOpenApiSpec('festival')['paths'])
        ->flatMap(fn (array $operations): array => array_column($operations, 'operationId'))
        ->sort()
        ->values()
        ->all();

    $routeNames = collect(app('router')->getRoutes()->getRoutes())
        ->map(fn (Route $route): ?string => $route->getName())
        ->filter(fn (?string $name): bool => $name !== null && str_starts_with($name, 'festival.v2.'))
        ->sort()
        ->values()
        ->all();

    expect($routeNames)->not->toBeEmpty()
        ->and($operationIds)->toBe($routeNames);
});

test('every documented path is the URI of its route', function (string $documentation) {
    $routes = app('router')->getRoutes();

    foreach (committedOpenApiSpec($documentation)['paths'] as $path => $operations) {
        foreach ($operations as $operation) {
            expect('api'.$path)->toBe($routes->getByName($operation['operationId'])?->uri(), "Path of {$operation['operationId']}");
        }
    }
})->with(array_keys(OPEN_API_DOCUMENTS));

test('the v1 festival operations are deprecated', function () {
    $operations = collect(committedOpenApiSpec()['paths'])
        ->flatMap(fn (array $operations): array => array_values($operations))
        ->filter(fn (array $operation): bool => str_starts_with($operation['operationId'], 'festival.v1.'));

    expect($operations)->not->toBeEmpty()
        ->and($operations->pluck('deprecated')->unique()->all())->toBe([true]);
});

test('every named api route of the app and its modules is documented', function () {
    $operationIds = documentedOperationIds();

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

    expect(array_values(array_diff(documentedOperationIds(), $routeNames)))->toBe([]);
});

test('the documented versions match the released versions', function (string $documentation) {
    $spec = committedOpenApiSpec($documentation);

    expect($spec['components']['parameters']['MoersVersion']['schema']['enum'])->toBe(ApiVersion::supported())
        ->and($spec['info']['version'])->toBe(ApiVersion::latest()->value);
})->with(array_keys(OPEN_API_DOCUMENTS));

test('operations list the version changes that affect them', function () {
    app()->bind('test.sections-subtitle', fn () => new class extends VersionChange
    {
        public function description(): string
        {
            return 'Sections have a `subtitle`.';
        }

        public function routes(): array
        {
            return ['festival.v2.news.feed'];
        }

        public function downgrade(array $payload, Request $request): array
        {
            return $payload;
        }
    });

    config(['api.versions' => ['2026-12-01' => [], '2027-03-01' => ['test.sections-subtitle']]]);

    $paths = Yaml::parse(generateOpenApiSpec('festival'))['paths'];

    expect($paths['/v2/festival/news/feed']['get']['x-moers-version-changes'])->toBe([
        ['version' => '2027-03-01', 'description' => 'Sections have a `subtitle`.'],
    ])
        ->and($paths['/v2/festival/news/feed']['get']['description'])->toContain('- `2027-03-01`: Sections have a `subtitle`.')
        ->and($paths['/v2/festival/news/{post}']['get'])->not->toHaveKey('x-moers-version-changes');
});

test('operations document the caching of their routes', function () {
    $cached = committedOpenApiSpec('festival')['paths']['/v2/festival/news/feed']['get'];

    expect($cached['x-moers-cache'])->toBe(['max_age' => 300, 'public' => true, 'etag' => true])
        ->and($cached['responses'])->toHaveKey(304)
        ->and($cached['responses'][200]['headers'])->toHaveKeys(['ETag', 'Cache-Control'])
        ->and(array_column($cached['parameters'], '$ref'))->toContain('#/components/parameters/IfNoneMatch');

    $uncached = committedOpenApiSpec()['paths']['/v1/events']['get'];

    expect($uncached)->not->toHaveKey('x-moers-cache')
        ->and($uncached['responses'])->not->toHaveKey(304);
});

test('a 304 for a still current etag matches the spec', function () {
    $etag = getJson('/api/v1/festival/update/app/ios')->assertOk()->headers->get('ETag');

    getJson('/api/v1/festival/update/app/ios', ['If-None-Match' => $etag])->assertStatus(304);
});
