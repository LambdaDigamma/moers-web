<?php

use App\Api\OpenApi\ApplyApiVersions;
use App\Api\VersionChange;
use Illuminate\Http\Request;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

test('api errors are json even when the client does not ask for it', function () {
    get('/api/v1/festival/events/not-a-number')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonStructure(['message']);

    get('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});

test('non-numeric ids are not found instead of failing', function (string $uri) {
    getJson($uri)->assertNotFound();
})->with([
    '/api/v1/festival/events/abc',
    '/api/v1/festival/events/abc/page',
    '/api/v1/festival/locations/abc',
    '/api/v1/festival/map/venues/abc',
    '/api/v1/festival/pages/abc',
    '/api/v1/festival/posts/abc',
    '/api/v1/festival/news/abc',
    '/api/v1/events/abc',
    '/api/v1/feeds/abc',
    '/api/v1/feeds/abc/posts',
    '/api/v1/posts/abc',
]);

test('clients cannot request more feed posts than the maximum page size', function () {
    config(['festival.pagination.max_page_size' => 2]);

    $feed = Feed::factory()->create();
    $feed->posts()->attach(Post::factory()->published()->count(3)->create()->pluck('id'));

    getJson("/api/v1/festival/feeds/{$feed->id}/posts?page[size]=50")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.per_page', 2);
});

test('browsers can read the version header of cross-origin responses', function () {
    $response = getJson('/api/v1/festival/update/app/ios', ['Origin' => 'https://example.test'])
        ->assertOk();

    expect($response->headers->get('Access-Control-Expose-Headers'))
        ->toContain('Moers-Version');
});

test('the changelog lists the changes of every version, newest first', function () {
    app()->bind('test.version-change', fn () => new class extends VersionChange
    {
        public function description(): string
        {
            return 'Sections have a `subtitle`.';
        }

        public function routes(): array
        {
            return ['festival.v2.news.*'];
        }

        public function downgrade(array $payload, Request $request): array
        {
            return $payload;
        }
    });

    config(['api.versions' => [
        '2026-12-01' => [],
        '2027-01-15' => [],
        '2027-03-01' => ['test.version-change'],
    ]]);

    expect((new ApplyApiVersions)->changelog())->toBe(implode("\n", [
        '- `2027-03-01`:',
        '  - Sections have a `subtitle`.',
        '- `2027-01-15`: No breaking changes.',
        '- `2026-12-01`: Baseline.',
    ]));
});
