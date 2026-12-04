<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Creates the platform's super admin, or promotes an existing account to one.
 *
 * The e-mail address comes from `app.super_admin_email`, or is asked for on the console. A new
 * account gets a random password that nobody knows; its owner sets their own through
 * "Forgot password?". An existing account keeps its name and password.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('app.super_admin_email') ?: $this->command->ask('E-mail address of the super admin');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException("[{$email}] is not an e-mail address.");
        }

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            ['name' => 'Super Admin', 'password' => Str::password(32)],
        );

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $user->assign('superadmin');

        $this->command->info($user->wasRecentlyCreated
            ? "Created super admin {$email}. Set its password through \"Forgot password?\"."
            : "{$email} is now a super admin.");
    }
}
