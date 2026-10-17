<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DemoUserSeeder extends Seeder
{
    /**
     * Seed the two local demo accounts from passwords in the local environment.
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        /**
         * @var array<int, array{name: string, email: string, role: string, password_env: string}> $demoUsers
         */
        $demoUsers = [
            [
                'name' => 'Lee WQ',
                'email' => 'leewq-wm23@student.tarc.edu.my',
                'role' => 'admin',
                'password_env' => 'CAREPULSE_DEMO_ADMIN_PASSWORD',
            ],
            [
                'name' => 'Madelyn Yap',
                'email' => 'madelynyap22@gmail.com',
                'role' => 'user',
                'password_env' => 'CAREPULSE_DEMO_USER_PASSWORD',
            ],
        ];

        /** @var array<string, string> $passwords */
        $passwords = [];

        foreach ($demoUsers as $demoUser) {
            $password = getenv($demoUser['password_env']) ?: null;

            if (! is_string($password) || $password === '') {
                throw new RuntimeException(
                    "The {$demoUser['password_env']} environment variable must be set before running the local demo-user seeder."
                );
            }

            if (strlen($password) < 8) {
                throw new RuntimeException(
                    "The {$demoUser['password_env']} environment variable must contain at least 8 characters."
                );
            }

            $passwords[$demoUser['email']] = $password;
        }

        foreach ($demoUsers as $demoUser) {
            $user = User::query()->firstOrNew(['email' => $demoUser['email']]);
            $user->forceFill([
                'name' => $demoUser['name'],
                'email' => $demoUser['email'],
                'role' => $demoUser['role'],
                'password' => Hash::make($passwords[$demoUser['email']]),
                'email_verified_at' => now(),
            ])->save();
        }
    }
}
