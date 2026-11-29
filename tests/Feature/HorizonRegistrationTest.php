<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('registers the existing Horizon access rule when the application boots', function (string $email, bool $allowed) {
    $user = User::factory()->create(['email' => $email]);

    expect(Gate::has('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($user)->allows('viewHorizon'))->toBe($allowed);
})->with([
    'allowed account' => ['lennart@fischernet.info', true],
    'other account' => ['other@example.test', false],
]);
