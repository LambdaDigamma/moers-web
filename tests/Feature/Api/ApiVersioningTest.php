<?php

use App\Api\ApiVersion;
use App\Api\VersionChange;
use Illuminate\Http\Request;

use function Pest\Laravel\getJson;

class RenameForceUpdateFlag extends VersionChange
{
    public function description(): string
    {
        return 'The iOS app update flag `force_update` is now called `must_update`.';
    }

    public function appliesTo(Request $request): bool
    {
        return $request->routeIs('festival.v1.update.app.ios');
    }

    public function downgrade(array $payload, Request $request): array
    {
        $payload['data']['force_update'] = $payload['data']['must_update'];
        unset($payload['data']['must_update']);

        return $payload;
    }
}

/**
 * Pretends the controller already builds the shape introduced by 2027-03-01.
 */
function pretendForceUpdateFlagWasRenamed(): void
{
    config([
        'api.versions' => [
            '2026-12-01' => [],
            '2027-03-01' => [RenameForceUpdateFlag::class],
        ],
        'festival.ios_app_update.force_update' => true,
    ]);

    app('router')->getRoutes()->getByName('festival.v1.update.app.ios')->uses(
        fn () => response()->json(['data' => ['must_update' => true, 'enable_closing' => false]])
    );
}

test('requests without a version header get the oldest version', function () {
    $response = getJson('/api/v1/festival/update/app/ios')
        ->assertOk()
        ->assertHeader('Moers-Version', ApiVersion::oldest()->value);

    expect($response->headers->get('Vary'))->toContain('Moers-Version');
});

test('a known version header is echoed back', function () {
    config(['api.versions' => ['2026-12-01' => [], '2027-03-01' => []]]);

    getJson('/api/v1/festival/update/app/ios', ['Moers-Version' => '2027-03-01'])
        ->assertOk()
        ->assertHeader('Moers-Version', '2027-03-01');
});

test('an unknown version header is rejected', function () {
    getJson('/api/v1/festival/update/app/ios', ['Moers-Version' => '1999-01-01'])
        ->assertStatus(400)
        ->assertJsonPath('supported_versions', ApiVersion::supported())
        ->assertJsonPath('message', 'Unknown API version [1999-01-01].');
});

test('responses are downgraded for clients pinned to an older version', function () {
    pretendForceUpdateFlagWasRenamed();

    getJson('/api/v1/festival/update/app/ios', ['Moers-Version' => '2026-12-01'])
        ->assertOk()
        ->assertExactJson(['data' => ['force_update' => true, 'enable_closing' => false]]);

    getJson('/api/v1/festival/update/app/ios')
        ->assertOk()
        ->assertExactJson(['data' => ['force_update' => true, 'enable_closing' => false]]);

    getJson('/api/v1/festival/update/app/ios', ['Moers-Version' => '2027-03-01'])
        ->assertOk()
        ->assertExactJson(['data' => ['must_update' => true, 'enable_closing' => false]]);
});

test('etags are computed from the downgraded payload', function () {
    pretendForceUpdateFlagWasRenamed();

    $old = getJson('/api/v1/festival/update/app/ios', ['Moers-Version' => '2026-12-01']);
    $latest = getJson('/api/v1/festival/update/app/ios', ['Moers-Version' => '2027-03-01']);

    expect($old->headers->get('ETag'))->not->toBeNull()
        ->and($old->headers->get('ETag'))->not->toBe($latest->headers->get('ETag'));

    getJson('/api/v1/festival/update/app/ios', [
        'Moers-Version' => '2026-12-01',
        'If-None-Match' => $old->headers->get('ETag'),
    ])->assertStatus(304);
});

test('api version gates compare dated versions', function () {
    config(['api.versions' => ['2026-12-01' => [], '2027-03-01' => []]]);

    $version = new ApiVersion('2026-12-01');

    expect($version->isBefore('2027-03-01'))->toBeTrue()
        ->and($version->isAtLeast('2026-12-01'))->toBeTrue()
        ->and(ApiVersion::latest()->value)->toBe('2027-03-01')
        ->and(fn () => new ApiVersion('2020-01-01'))->toThrow(InvalidArgumentException::class);
});
