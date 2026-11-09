<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    /**
     * Create or update the local administrator account from environment values.
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $adminEmail = getenv('CAREPULSE_DEMO_ADMIN_EMAIL') ?: null;
        $adminPassword = getenv('CAREPULSE_DEMO_ADMIN_PASSWORD') ?: null;

        if (! is_string($adminEmail) || $adminEmail === '') {
            throw new RuntimeException(
                'The CAREPULSE_DEMO_ADMIN_EMAIL environment variable must be set before running the local admin seeder.'
            );
        }

        if (filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException(
                'The CAREPULSE_DEMO_ADMIN_EMAIL environment variable must contain a valid email address.'
            );
        }

        if (! is_string($adminPassword) || $adminPassword === '') {
            throw new RuntimeException(
                'The CAREPULSE_DEMO_ADMIN_PASSWORD environment variable must be set before running the local admin seeder.'
            );
        }

        if (strlen($adminPassword) < 8) {
            throw new RuntimeException(
                'The CAREPULSE_DEMO_ADMIN_PASSWORD environment variable must contain at least 8 characters.'
            );
        }

        $admin = User::query()->firstOrNew(['email' => $adminEmail]);
        $attributes = [
            'email' => $adminEmail,
            'role' => $admin->role === User::ROLE_SUPER_ADMIN ? User::ROLE_SUPER_ADMIN : User::ROLE_ADMIN,
            'password' => Hash::make($adminPassword),
            'email_verified_at' => now(),
        ];

        if (! $admin->exists) {
            $attributes['name'] = 'Local Administrator';
        }

        $admin->forceFill($attributes)->save();
    }
}
