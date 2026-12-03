<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\HealthReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticatedNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_pages_share_one_header_with_real_navigation_and_secure_sign_out(): void
    {
        $user = User::factory()->create(['name' => 'Alex Member']);
        $article = new EducationalArticle([
            'title' => 'Navigation test article', 'summary' => 'General education',
            'body' => 'Published education content.', 'category' => 'activity',
        ]);
        $article->published_at = now();
        $article->save();

        foreach ([
            route('home'), route('dashboard'), route('prediction.create'),
            route('health-records.create'), route('my-health'),
            route('health-trends'),
            route('health-reports.index'), route('education.index'),
            route('education.show', $article), route('profile.preferences.edit'),
            route('profile.settings.edit'),
            route('notifications.index'),
        ] as $url) {
            $response = $this->actingAs($user)->get($url)->assertOk();
            $html = $response->getContent();
            $this->assertSame(1, substr_count($html, 'data-carepulse-navigation'), $url);
            $this->assertLessThan(strpos($html, '<main'), strpos($html, 'data-carepulse-navigation'), $url);
            $response->assertSee('carepulse-authenticated')
                ->assertSee('aria-label="User guide" title="User guide"', false)
                ->assertSee('Need a hand? Open the user guide for a quick walkthrough.')
                ->assertSee('Guide this page')
                ->assertSee('Browse all guides')
                ->assertSee('No walkthrough is available for this page yet.')
                ->assertSee('data-guide-topic-needs-result="true"', false)
                ->assertSee('data-guide-topic="home"', false)
                ->assertSee('data-guide-topic="dashboard"', false)
                ->assertSee('data-guide-topic="my-health"', false)
                ->assertSee('data-guide-topic="assessment"', false)
                ->assertSee('data-guide-topic="results"', false)
                ->assertSee('data-guide-topic="recommendations"', false)
                ->assertSee('data-guide-topic="education"', false)
                ->assertSee('data-guide-topic="reminders"', false)
                ->assertSee('data-guide-topic="daily-checklist"', false)
                ->assertSee('data-guide-target="daily-checklist-toggle"', false)
                ->assertSee('data-guide-topic-url=""', false)
                ->assertSee('data-guide-prerequisite-title', false)
                ->assertSee('saved result page shows the model’s classification and output')
                ->assertSee('aria-label="Notifications, 0 unread"', false)
                ->assertSee('Account menu for Alex Member')
                ->assertSee('method="POST" action="'.route('logout').'"', false)
                ->assertSee('name="_token"', false)
                ->assertSee('data-confirm-logout', false)
                ->assertSee('Sign out of CarePulse?')
                ->assertSee('You will need to sign in again to access your account.')
                ->assertSee('data-logout-dialog', false)
                ->assertSee('href="'.route('dashboard').'#assessment-history"', false)
                ->assertSee('href="'.route('recommendations.index').'"', false)
                ->assertSee('href="'.route('health-reports.index').'#date-range-heading"', false)
                ->assertDontSee('My profile')
                ->assertDontSee('data-preview');
        }
    }

    public function test_header_shows_only_owned_notifications_with_real_unread_count(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 6) as $index) {
            $user->inAppNotifications()->create([
                'type' => 'test', 'title' => "Private update {$index}",
                'deduplication_key' => "navigation-test-{$index}",
                'message' => 'Saved account notification',
                'read_at' => $index === 6 ? now() : null,
            ]);
        }
        User::factory()->create()->inAppNotifications()->create([
            'type' => 'test', 'title' => 'Another member secret', 'message' => 'Private',
            'deduplication_key' => 'other-navigation-test',
        ]);

        $this->actingAs($user)->get(route('profile.preferences.edit'))
            ->assertOk()
            ->assertSee('aria-label="Notifications, 5 unread"', false)
            ->assertSee('Private update 6')->assertSee('Private update 3')
            ->assertDontSee('Private update 2')->assertDontSee('Private update 1')
            ->assertDontSee('Another member secret');
        $this->assertSame(5, $user->inAppNotifications()->whereNull('read_at')->count());
    }

    public function test_member_and_notification_text_is_escaped(): void
    {
        $user = User::factory()->create(['name' => '<script>member()</script>']);
        $user->inAppNotifications()->create([
            'type' => 'test', 'title' => '<script>notice()</script>',
            'deduplication_key' => 'escaped-navigation-test',
            'message' => '<img src=x onerror=alert(1)>',
        ]);
        $this->actingAs($user)->get(route('profile.preferences.edit'))
            ->assertOk()->assertSee('<script>member()</script>')
            ->assertSee('<script>notice()</script>')
            ->assertDontSee('<script>member()</script>', false)
            ->assertDontSee('<script>notice()</script>', false)
            ->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_public_authentication_and_admin_pages_keep_their_respective_headers(): void
    {
        foreach (['/', route('login'), route('register')] as $url) {
            $this->get($url)->assertOk()->assertDontSee('data-carepulse-navigation', false);
        }
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('cp-admin-navigation')
            ->assertSee('id="cp-admin-account"', false)
            ->assertDontSee('id="cp-account"', false);
        $this->actingAs(User::factory()->create())->get('/')->assertOk()
            ->assertDontSee('data-carepulse-navigation', false);
    }

    public function test_dashboard_navigation_targets_exist_even_without_saved_records(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk();
        foreach (['latest-assessment-result', 'assessment-history'] as $id) {
            $response->assertSee('id="'.$id.'"', false);
        }

        $destination = route('dashboard').'#assessment-history';
        $response->assertSee('href="'.$destination.'"', false)
            ->assertSee('Assessment history')
            ->assertDontSee('Past assessment summaries')
            ->assertDontSee('Review saved assessment summaries by date')
            ->assertSee('Your assessment history starts here');

        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $section = $xpath->query('//*[@id="assessment-history"]')->item(0);
        $this->assertNotNull($section);
        $this->assertSame('history-heading', $section->getAttribute('aria-labelledby'));
        $this->assertSame('Assessment history', trim($xpath->query('//*[@id="history-heading"]')->item(0)->textContent));

        $assessmentItems = $xpath->query('//*[@id="cp-menu-assessments"]//a[contains(concat(" ", normalize-space(@class), " "), " cp-menu-item ")]');
        $this->assertSame(3, $assessmentItems->length);
        $this->assertSame(
            ['New assessment', 'Latest assessment result', 'Assessment history'],
            array_map(fn ($item) => trim($xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " cp-menu-item-title ")]', $item)->item(0)->textContent), iterator_to_array($assessmentItems)),
        );
        $this->assertSame(
            [route('prediction.create'), route('dashboard').'#latest-assessment-result', $destination],
            array_map(fn ($item) => $item->getAttribute('href'), iterator_to_array($assessmentItems)),
        );
        $this->assertSame(1, $xpath->query('//button[@data-cp-panel="cp-menu-assessments" and @aria-expanded="false"]')->length);
        $this->get(route('prediction.create'))->assertOk();

        $this->actingAs(User::factory()->create())->get(route('health-trends'))->assertOk()
            ->assertSee('id="health-indicator-trends"', false);
    }

    public function test_available_user_guides_match_the_current_page_and_existing_targets(): void
    {
        $user = User::factory()->create();
        $pages = [
            ['home', 'home', 'home-navigation'],
            ['dashboard', 'dashboard', 'dashboard-assessment'],
            ['my-health', 'my-health', 'health-update'],
            ['prediction.create', 'assessment', 'assessment-questionnaire'],
            ['recommendations.index', 'recommendations', 'recommendation-cards'],
            ['education.index', 'education', 'education-library'],
            ['profile.preferences.edit', 'reminders', 'reminder-settings'],
        ];

        foreach ($pages as [$route, $guide, $target]) {
            $response = $this->actingAs($user)->get(route($route))->assertOk();
            $response->assertSee('data-guide-page="'.$guide.'"', false)
                ->assertSee('data-guide-target="'.$target.'"', false);
        }

        $this->actingAs($user)->get(route('home'))->assertOk()
            ->assertSee('data-guide-target="home-shortcuts"', false);
        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('data-guide-target="dashboard-quick-actions"', false);
        $this->actingAs($user)->get(route('education.index'))->assertOk()
            ->assertSee('data-guide-target="education-article"', false)
            ->assertSee('data-guide-state="empty"', false);
    }

    public function test_dashboard_category_has_route_aware_items_and_its_own_poster(): void
    {
        $user = User::factory()->create();
        $pages = [
            ['home', route('home')],
            ['dashboard', route('dashboard')],
        ];

        foreach ($pages as [$routeName, $currentUrl]) {
            $response = $this->actingAs($user)->get(route($routeName))->assertOk();
            $html = $response->getContent();

            $this->assertSame(1, substr_count($html, 'id="cp-menu-dashboard"'));
            $response->assertSee('data-cp-panel="cp-menu-dashboard"', false)
                ->assertSee('Your personal health overview and insights.')
                ->assertSee('Return to your personalised welcome page and health journey overview.')
                ->assertSee('Explore your health indicators, assessment results and historical trends.')
                ->assertSee('Your health journey')
                ->assertSee('Your health, your journey, all in one place.')
                ->assertSee('Start with your personal overview or explore deeper insights into your health progress.')
                ->assertSee('cp-dashboard-art-image');

            $this->assertNotFalse(
                strpos($html, 'href="'.$currentUrl.'" aria-current="page"'),
                "The current Dashboard submenu item should match the {$routeName} route.",
            );
        }
    }

    public function test_report_download_uses_the_existing_pdf_route_after_selecting_dates(): void
    {
        $range = ['start_date' => '2026-10-01', 'end_date' => '2026-10-31'];
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('health-reports.index', $range))->assertOk();
        $report = HealthReport::query()->where('user_id', $user->id)->firstOrFail();
        $this->get(route('health-reports.show', $report->id))
            ->assertOk()->assertSee('href="'.e(route('health-reports.pdf', $report->id)).'"', false);
    }
}
