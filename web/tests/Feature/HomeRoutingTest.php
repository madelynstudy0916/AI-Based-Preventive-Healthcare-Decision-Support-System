<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class HomeRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_open_landing_page_and_logo_points_to_public_root(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('class="site-brand" href="'.url('/').'"', false)
            ->assertSee('Interface illustration');
    }

    #[TestWith(['user', 'home'])]
    #[TestWith(['admin', 'admin.dashboard'])]
    public function test_signed_in_users_can_stay_on_landing_page_with_role_appropriate_logo(string $role, string $destination): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->get('/')
            ->assertOk()
            ->assertSee('class="site-brand" href="'.route($destination).'"', false);
    }

    public function test_guest_home_request_keeps_intended_destination_and_redirects_to_login(): void
    {
        $this->get(route('home'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('url.intended', route('home'));
    }

    public function test_unverified_account_can_still_open_public_landing_page(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get('/')
            ->assertOk()
            ->assertSee('class="site-brand" href="'.route('home').'"', false);
    }

    public function test_unverified_user_cannot_open_home(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('home'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_admin_cannot_open_regular_user_home(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('home'))
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_verified_login_honours_intended_destination(): void
    {
        $user = User::factory()->create();
        $this->get(route('health-reports.index'))->assertRedirect(route('login'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('health-reports.index'));
    }

    public function test_unverified_login_keeps_intended_destination_until_email_is_verified(): void
    {
        $user = User::factory()->unverified()->create();
        $this->get(route('education.index'))->assertRedirect(route('login'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('url.intended', route('education.index'));

        $verificationUrl = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->get($verificationUrl)->assertRedirect(route('education.index'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    #[TestWith(['user', 'home'])]
    #[TestWith(['admin', 'admin.dashboard'])]
    public function test_guest_only_pages_redirect_verified_accounts_to_their_own_home(string $role, string $destination): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->get(route('login'))
            ->assertRedirect(route($destination));
    }

    public function test_guest_only_pages_keep_unverified_accounts_in_verification_flow(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('login'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_admin_dashboard_uses_requested_path_and_preserves_legacy_entry(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Admin Dashboard')
            ->assertSee('class="cp-brand" href="'.route('admin.dashboard').'"', false);
        $this->get('/admin')->assertRedirect(route('admin.dashboard'));
    }

    public function test_admin_login_honours_an_intended_admin_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->get(route('admin.articles.index'))->assertRedirect(route('login'));

        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('admin.articles.index'));
    }
}
