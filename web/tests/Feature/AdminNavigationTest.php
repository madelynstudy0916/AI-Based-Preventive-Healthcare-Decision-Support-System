<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminNavigationTest extends TestCase
{
    use RefreshDatabase;

    private function article(string $title, bool $published = true): EducationalArticle
    {
        $article = new EducationalArticle([
            'title' => $title, 'summary' => 'General education summary.',
            'body' => 'Published educational content.', 'category' => 'activity',
        ]);
        $article->published_at = $published ? now() : null;
        $article->save();

        return $article;
    }

    public function test_all_admin_page_types_share_one_header_and_valid_disclosure_targets(): void
    {
        Http::preventStrayRequests();
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->article('Published preview article');

        foreach ([
            route('admin.dashboard'), route('admin.model-evaluation'), route('research.model-evaluation'), route('admin.about-developers'),
            route('admin.articles.index'), route('admin.articles.create'), route('admin.articles.edit', $article),
            route('admin.education.index'), route('admin.education.show', $article), route('admin.article-feedback.index'),
        ] as $url) {
            $response = $this->actingAs($admin)->get($url)->assertOk();
            $html = $response->getContent();
            $this->assertSame(1, substr_count($html, 'data-carepulse-navigation'), $url);
            $this->assertLessThan(strpos($html, '<main'), strpos($html, 'data-carepulse-navigation'), $url);
            $response->assertSee('cp-admin-navigation')->assertSee('carepulse-admin')
                ->assertSee('About CarePulse')->assertSee('Education Management')
                ->assertSee('Yap Ern Tong & Lee Wei Quan')
                ->assertSee(route('admin.model-evaluation'))->assertSee(route('research.model-evaluation'))
                ->assertSee('About Developers')->assertSee(route('admin.about-developers'))
                ->assertSee(route('admin.articles.index'))->assertSee(route('admin.education.index'))
                ->assertSee(route('admin.article-feedback.index'))->assertSee('Article Feedback')
                ->assertSee('method="POST" action="'.route('logout').'"', false)
                ->assertSee('name="_token"', false)
                ->assertSee('data-confirm-logout', false)
                ->assertSee('Sign out of CarePulse?')
                ->assertSee('You will need to sign in again to access your account.')
                ->assertSee('data-logout-dialog', false)
                ->assertSee('aria-label="Open account menu"', false)
                ->assertSee(route('admin.profile.settings'), false);

            $dom = new DOMDocument;
            $dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($dom);
            foreach ($xpath->query('//*[@data-carepulse-navigation]//button[@aria-controls]') as $button) {
                $id = $button->getAttribute('aria-controls');
                $this->assertSame(1, $xpath->query('//*[@id="'.$id.'"]')->length, $url.' '.$id);
                $this->assertSame('false', $button->getAttribute('aria-expanded'));
                $this->assertTrue($xpath->query('//*[@id="'.$id.'"]')->item(0)->hasAttribute('hidden'));
            }
        }
        Http::assertNothingSent();
    }

    public function test_account_management_dropdown_shows_role_authorised_submenus_and_active_states(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $normalAdminResponse = $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
        $normalAdminHtml = $normalAdminResponse->getContent();
        $normalAdminNavigation = $this->navigationXPath($normalAdminHtml);

        $normalAdminResponse->assertSee('User Management')
            ->assertSee(route('admin.users.index'), false)
            ->assertDontSee('Admin Management')
            ->assertDontSee(route('admin.admins.index'), false);

        $normalAdminButtons = $this->topLevelNavigationButtons($normalAdminNavigation);
        $this->assertSame(['Account Management', 'Education Management', 'About CarePulse'], $normalAdminButtons);
        $this->assertTopLevelItemIsActive($normalAdminNavigation, 'Account Management');
        $this->assertSubmenuIsActive($normalAdminNavigation, route('admin.users.index'));

        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $superAdminUsers = $this->actingAs($superAdmin)->get(route('admin.users.index'))->assertOk();
        $superAdminUsersNavigation = $this->navigationXPath($superAdminUsers->getContent());

        $superAdminUsers->assertSee('User Management')
            ->assertSee('Admin Management')
            ->assertSee(route('admin.users.index'), false)
            ->assertSee(route('admin.admins.index'), false);
        $this->assertSame(
            ['Account Management', 'Education Management', 'About CarePulse'],
            $this->topLevelNavigationButtons($superAdminUsersNavigation),
        );
        $this->assertTopLevelItemIsActive($superAdminUsersNavigation, 'Account Management');
        $this->assertSubmenuIsActive($superAdminUsersNavigation, route('admin.users.index'));

        $superAdminAdmins = $this->get(route('admin.admins.index'))->assertOk();
        $superAdminAdminsNavigation = $this->navigationXPath($superAdminAdmins->getContent());
        $this->assertTopLevelItemIsActive($superAdminAdminsNavigation, 'Account Management');
        $this->assertSubmenuIsActive($superAdminAdminsNavigation, route('admin.admins.index'));
    }

    private function navigationXPath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        $dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }

    /** @return list<string> */
    private function topLevelNavigationButtons(DOMXPath $xpath): array
    {
        $buttons = $xpath->query('//nav[@aria-label="Administration navigation"]/button[contains(@class, "cp-nav-trigger")]');
        $titles = [];

        foreach ($buttons as $button) {
            $titles[] = trim(preg_replace('/\s+/', ' ', $button->childNodes->item(0)->nodeValue));
        }

        return $titles;
    }

    private function assertTopLevelItemIsActive(DOMXPath $xpath, string $title): void
    {
        $buttons = $xpath->query('//nav[@aria-label="Administration navigation"]/button[contains(@class, "cp-nav-trigger") and contains(normalize-space(.), "'.$title.'")]');
        $this->assertSame(1, $buttons->length);
        $this->assertStringContainsString('cp-current', $buttons->item(0)->getAttribute('class'));
    }

    private function assertSubmenuIsActive(DOMXPath $xpath, string $url): void
    {
        $links = $xpath->query('//*[@data-carepulse-navigation]//a[@href="'.$url.'"]');
        $this->assertSame(2, $links->length, 'The route should appear in desktop and mobile navigation.');
        foreach ($links as $link) {
            $this->assertSame('page', $link->getAttribute('aria-current'));
        }
    }

    public function test_admin_preview_links_stay_on_admin_routes_and_drafts_remain_private(): void
    {
        $published = $this->article('Published education');
        $draft = $this->article('Unpublished draft', false);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.education.index'))->assertOk()->assertSee($published->title)
            ->assertDontSee($draft->title)
            ->assertSee(route('admin.education.show', $published))
            ->assertDontSee('href="'.route('education.show', $published).'"', false);
        $this->get(route('admin.education.show', $published))->assertOk()->assertSee($published->body);
        $this->get(route('admin.education.show', $draft))->assertNotFound();
        $this->get(route('education.index'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_preview_routes_require_verified_admin_access(): void
    {
        $article = $this->article('Protected preview');
        foreach ([route('admin.education.index'), route('admin.education.show', $article)] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        $this->actingAs(User::factory()->create(['role' => 'user']));
        foreach ([route('admin.education.index'), route('admin.education.show', $article)] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->actingAs(User::factory()->unverified()->create(['role' => 'admin']))
            ->get(route('admin.education.index'))->assertRedirect(route('verification.notice'));
    }

    public function test_user_and_visitor_headers_are_not_replaced_by_admin_navigation(): void
    {
        $this->get('/')->assertOk()->assertDontSee('cp-admin-navigation');
        $article = $this->article('User education article');
        $this->actingAs(User::factory()->create(['role' => 'user']));
        foreach ([route('education.index'), route('education.show', $article), route('home')] as $url) {
            $this->get($url)->assertOk()->assertDontSee('cp-admin-navigation')
                ->assertSee('cp-account')->assertSee('data-carepulse-navigation', false);
        }
    }

    public function test_admin_header_keeps_existing_sign_out_behavior(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
