<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class DemoUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_seeder_is_idempotent_and_only_updates_the_two_demo_users(): void
    {
        $this->app['env'] = 'local';

        $adminPassword = 'admin-'.Str::random(24);
        $userPassword = 'user-'.Str::random(24);
        $updatedAdminPassword = 'updated-admin-'.Str::random(24);
        $unrelatedUser = User::factory()->create([
            'name' => 'Unrelated User',
            'email' => 'unrelated@example.test',
            'role' => 'user',
        ]);
        $unrelatedPasswordHash = $unrelatedUser->fresh()->getRawOriginal('password');

        putenv('CAREPULSE_DEMO_ADMIN_PASSWORD='.$adminPassword);
        putenv('CAREPULSE_DEMO_USER_PASSWORD='.$userPassword);

        try {
            $this->app->make(DemoUserSeeder::class)->run();

            $this->assertDatabaseHas('users', [
                'email' => 'leewq-wm23@student.tarc.edu.my',
                'name' => 'Lee WQ',
                'role' => 'admin',
            ]);
            $this->assertDatabaseHas('users', [
                'email' => 'madelynyap22@gmail.com',
                'name' => 'Madelyn Yap',
                'role' => 'user',
            ]);
            $this->assertSame(3, User::query()->count());
            $this->assertTrue(Hash::check(
                $adminPassword,
                User::query()->where('email', 'leewq-wm23@student.tarc.edu.my')->value('password')
            ));
            $this->assertTrue(Hash::check(
                $userPassword,
                User::query()->where('email', 'madelynyap22@gmail.com')->value('password')
            ));

            putenv('CAREPULSE_DEMO_ADMIN_PASSWORD='.$updatedAdminPassword);
            $this->app->make(DemoUserSeeder::class)->run();

            $this->assertSame(3, User::query()->count());
            $this->assertTrue(Hash::check(
                $updatedAdminPassword,
                User::query()->where('email', 'leewq-wm23@student.tarc.edu.my')->value('password')
            ));
            $this->assertSame(
                $unrelatedPasswordHash,
                $unrelatedUser->fresh()->getRawOriginal('password')
            );
            $this->assertSame('user', $unrelatedUser->fresh()->role);
        } finally {
            putenv('CAREPULSE_DEMO_ADMIN_PASSWORD');
            putenv('CAREPULSE_DEMO_USER_PASSWORD');
        }
    }

    public function test_seeder_is_disabled_outside_the_local_environment(): void
    {
        $this->app['env'] = 'production';

        $existingUser = User::factory()->create(['email' => 'existing@example.test']);

        $this->app->make(DemoUserSeeder::class)->run();

        $this->assertSame(1, User::query()->count());
        $this->assertDatabaseHas('users', ['id' => $existingUser->id]);
        $this->assertDatabaseMissing('users', [
            'email' => 'leewq-wm23@student.tarc.edu.my',
        ]);
        $this->assertDatabaseMissing('users', [
            'email' => 'madelynyap22@gmail.com',
        ]);
    }
}
