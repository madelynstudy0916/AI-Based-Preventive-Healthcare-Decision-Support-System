<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_admin_can_open_admin_dashboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Admin Dashboard')
            ->assertSee('Monitor user activity, educational content and platform performance.')
            ->assertSee($admin->email);

        $this->get(route('admin.model-evaluation'))
            ->assertOk()
            ->assertSee('Model evaluation');
        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('admin.articles.index'))->assertOk();
    }

    public function test_admin_login_redirects_to_admin_dashboard(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.test',
            'role' => 'admin',
        ]);

        $this->post(route('login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_regular_user_login_redirects_to_personal_home(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.test',
            'role' => 'user',
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_is_redirected_from_user_only_pages_with_a_message_but_can_log_out(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $userOnlyUrls = [
            route('dashboard'),
            route('prediction.create'),
            route('health-records.index'),
            route('health-reports.index'),
            route('health-reports.pdf', 999999),
            route('profile.preferences.edit'),
            route('profile.settings.edit'),
            route('recommendations.index'),
            route('education.index'),
        ];

        foreach ($userOnlyUrls as $url) {
            $this->get($url)
                ->assertRedirect(route('admin.dashboard'))
                ->assertSessionHas('status', 'That page is available to regular user accounts only.');
        }

        $this->post(route('prediction.store'))->assertRedirect(route('admin.dashboard'));
        $this->put(route('profile.preferences.update'), [])->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('That page is available to regular user accounts only.');
        $this->get(route('admin.model-evaluation'))->assertOk();
        $this->get(route('admin.articles.index'))->assertOk();

        $this->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_regular_user_can_access_user_pages_but_not_admin_pages(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk();

        $this->get(route('prediction.create'))
            ->assertOk();

        $this->get(route('profile.preferences.edit'))
            ->assertOk();

        $this->get(route('profile.settings.edit'))
            ->assertOk();

        $this->get(route('education.index'))
            ->assertOk();

        $this->get(route('admin.dashboard'))
            ->assertForbidden();

        $this->get(route('admin.model-evaluation'))
            ->assertForbidden();

        $this->get(route('admin.articles.index'))
            ->assertForbidden();
        $this->get(route('admin.users.index'))
            ->assertForbidden();
    }

    public function test_inactive_regular_user_cannot_access_user_pages(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER, 'is_active' => false]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertForbidden();
    }

    public function test_inactive_admin_cannot_access_user_pages_or_admin_pages(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => false]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertForbidden();

        $this->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_existing_login_for_admin_dashboard(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('login'));

        $this->get(route('admin.model-evaluation'))
            ->assertRedirect(route('login'));
    }
}
