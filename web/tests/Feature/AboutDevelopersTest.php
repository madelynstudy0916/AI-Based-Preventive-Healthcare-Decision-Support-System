<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class AboutDevelopersTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    public function test_verified_administrators_can_view_both_profiles_on_one_page_without_service_calls(): void
    {
        Http::preventStrayRequests();

        foreach ([User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN] as $role) {
            $response = $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('admin.about-developers'))->assertOk()
                ->assertViewIs('admin.about-developers')
                ->assertSee('About Developers')
                ->assertSee('Yap Ern Tong')->assertSee('Lee Wei Quan')
                ->assertSee('Health Risk Prediction and Monitoring System')
                ->assertSee('Personalized Health Recommendation and Education System')
                ->assertSee('How our contributions connect')
                ->assertSee('a recommendation-rule editor has not been verified')
                ->assertSee('do not provide a medical diagnosis');

            $dom = new DOMDocument;
            $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($dom);

            $this->assertSame(2, $xpath->query('//*[@role="tab"]')->length);
            $this->assertSame(2, $xpath->query('//*[@role="tabpanel"]')->length);
            $this->assertSame('true', $xpath->query('//*[@id="developer-yap-tab"]')->item(0)->getAttribute('aria-selected'));
            $this->assertFalse($xpath->query('//*[@id="developer-yap-panel"]')->item(0)->hasAttribute('hidden'));
            $this->assertSame('false', $xpath->query('//*[@id="developer-lee-tab"]')->item(0)->getAttribute('aria-selected'));
            $lee = $xpath->query('//*[@id="developer-lee-panel"]')->item(0);
            $this->assertTrue($lee->hasAttribute('hidden'));
            $this->assertTrue($lee->hasAttribute('inert'));
            $this->assertSame(1, $xpath->query('//*[@data-carepulse-navigation]')->length);
            $this->assertSame(1, $xpath->query('//footer')->length);
        }

        Http::assertNothingSent();
        $this->assertDatabaseCount('health_records', 0);
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_guests_follow_the_existing_login_redirect(): void
    {
        $this->get(route('admin.about-developers'))->assertRedirect(route('login'));
    }

    public function test_regular_users_cannot_access_the_route_directly(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_USER]))
            ->get(route('admin.about-developers'))->assertForbidden();
    }

    public function test_unverified_admins_must_verify_their_email_first(): void
    {
        $this->actingAs(User::factory()->unverified()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('admin.about-developers'))->assertRedirect(route('verification.notice'));
    }

    public function test_inactive_admins_cannot_access_the_route(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => false]))
            ->get(route('admin.about-developers'))->assertForbidden();
    }

    public function test_desktop_and_mobile_navigation_link_to_the_single_route_and_mark_it_active(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('admin.about-developers'))->assertOk();
        $dom = new DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $links = $xpath->query('//*[@data-carepulse-navigation]//a[@href="'.route('admin.about-developers').'"]');
        $this->assertSame(2, $links->length);
        foreach ($links as $link) {
            $this->assertSame('page', $link->getAttribute('aria-current'));
            $this->assertStringContainsString('About Developers', $link->textContent);
        }
        $parent = $xpath->query('//button[@data-cp-panel="cp-admin-menu-about"]')->item(0);
        $this->assertStringContainsString('cp-current', $parent->getAttribute('class'));
        $routes = collect(Route::getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'admin/about-developers'));
        $this->assertCount(1, $routes);
        $this->assertSame('admin.about-developers', $routes->first()->getName());
    }

    public function test_portraits_use_the_expected_static_locations_or_accessible_fallbacks(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('admin.about-developers'))->assertOk();
        foreach (['Yap Ern Tong' => 'images/developers/yap-ern-tong.png', 'Lee Wei Quan' => 'images/developers/lee-wei-quan.jpeg'] as $name => $path) {
            if (is_file(public_path($path))) {
                $response->assertSee('src="'.asset($path).'"', false)->assertSee('alt="Portrait of '.$name.'"', false);
            } else {
                $response->assertSee('aria-label="Portrait of '.$name.' not available"', false)
                    ->assertDontSee('src="'.asset($path).'"', false);
            }
        }
    }
}
