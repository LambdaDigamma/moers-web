<?php

use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Support\Facades\Hash;

it('creates a verified super admin with a password nobody knows', function () {
    config(['app.super_admin_email' => 'owner@example.test']);

    $this->artisan('db:seed', ['--class' => SuperAdminSeeder::class])->assertSuccessful();

    $user = User::query()->where('email', 'owner@example.test')->sole();
    expect($user->isA('superadmin'))->toBeTrue()
        ->and($user->isAdmin())->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('password', $user->password))->toBeFalse()
        ->and(Hash::check('', $user->password))->toBeFalse();
});

it('asks for the e-mail address when none is configured', function () {
    config(['app.super_admin_email' => null]);

    $this->artisan('db:seed', ['--class' => SuperAdminSeeder::class])
        ->expectsQuestion('E-mail address of the super admin', 'asked@example.test')
        ->assertSuccessful();

    expect(User::query()->where('email', 'asked@example.test')->sole()->isA('superadmin'))->toBeTrue();
});

it('promotes an existing account and keeps its name and password', function () {
    $user = User::factory()->unverified()->create(['email' => 'existing@example.test', 'name' => 'Existing']);
    config(['app.super_admin_email' => 'existing@example.test']);

    $this->artisan('db:seed', ['--class' => SuperAdminSeeder::class])->assertSuccessful();
    $this->artisan('db:seed', ['--class' => SuperAdminSeeder::class])->assertSuccessful();

    $user->refresh();
    expect(User::query()->where('email', 'existing@example.test')->count())->toBe(1)
        ->and($user->name)->toBe('Existing')
        ->and(Hash::check('password', $user->password))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->isA('superadmin'))->toBeTrue();
});

it('refuses something that is not an e-mail address', function () {
    config(['app.super_admin_email' => 'not-an-email']);

    expect(fn () => $this->artisan('db:seed', ['--class' => SuperAdminSeeder::class])->run())
        ->toThrow(InvalidArgumentException::class);

    expect(User::query()->count())->toBe(0);
});
