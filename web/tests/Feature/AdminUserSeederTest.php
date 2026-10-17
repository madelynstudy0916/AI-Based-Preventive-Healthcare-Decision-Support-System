<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_admin_seeder_creates_the_configured_admin_without_changing_a_regular_user(): void
    {
        $this->app['env'] = 'local';

        $adminEmail = Str::lower(Str::random(16)).'@example.test';
        $adminPassword = 'admin-'.Str::random(24);
        $regularUser = User::factory()->create([
            'email' => 'regular@example.test',
            'role' => 'user',
        ]);
        $regularPasswordHash = $regularUser->fresh()->getRawOriginal('password');

        putenv('CAREPULSE_DEMO_ADMIN_EMAIL='.$adminEmail);
        putenv('CAREPULSE_DEMO_ADMIN_PASSWORD='.$adminPassword);

        try {
            $this->app->make(AdminUserSeeder::class)->run();

            $admin = User::query()->where('email', $adminEmail)->firstOrFail();

            $this->assertSame('admin', $admin->role);
            $this->assertTrue(Hash::check($adminPassword, $admin->getRawOriginal('password')));
            $this->assertSame('user', $regularUser->fresh()->role);
            $this->assertSame(
                $regularPasswordHash,
                $regularUser->fresh()->getRawOriginal('password')
            );
            $this->assertSame(2, User::query()->count());
        } finally {
            putenv('CAREPULSE_DEMO_ADMIN_EMAIL');
            putenv('CAREPULSE_DEMO_ADMIN_PASSWORD');
        }
    }

    public function test_admin_seeder_is_disabled_outside_the_local_environment(): void
    {
        $this->app['env'] = 'production';

        $this->app->make(AdminUserSeeder::class)->run();

        $this->assertSame(0, User::query()->count());
    }
}
