<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTimezone('UTC')->setDateTime(2026, 11, 5, 2, 0));
        Http::preventStrayRequests();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function article(array $attributes = []): EducationalArticle
    {
        $article = new EducationalArticle;
        $article->forceFill(array_merge([
            'title' => 'An educational article', 'summary' => 'An article summary.',
            'body' => 'General educational content.', 'category' => 'diet',
            'source_name' => 'Education source', 'source_url' => 'https://example.org/education',
            'reviewed_at' => '2026-11-01',
        ], $attributes))->save();

        return $article;
    }

    private function assessment(User $user, string $date): int
    {
        $record = $user->healthRecords()->create([
            'assessment_date' => $date, 'pregnancies' => 0, 'glucose' => 100,
            'blood_pressure' => 70, 'skin_thickness' => 20, 'insulin' => 80,
            'bmi' => 24, 'diabetes_pedigree_function' => .4, 'age' => 35,
        ]);
        $user->predictionResults()->create([
            'health_record_id' => $record->id, 'assessment_date' => $date,
            'model_name' => 'logistic_regression', 'model_version' => 'legacy-1',
            'predicted_outcome' => 0, 'probability_of_outcome_1' => .2,
        ]);

        return $record->id;
    }

    public function test_real_overview_excludes_admins_and_uses_malaysia_midnight_boundaries(): void
    {
        $admin = $this->admin();
        User::factory()->create(['created_at' => '2026-11-04 15:59:59']);
        User::factory()->create(['created_at' => '2026-11-04 16:00:00']);
        User::factory()->create(['created_at' => '2026-11-05 15:59:59']);
        User::factory()->create(['created_at' => '2026-11-05 16:00:00']);
        $this->article(['published_at' => '2026-11-04 15:59:59']);
        $this->article(['published_at' => '2026-11-04 16:00:00']);
        $this->article(['published_at' => '2026-11-05 15:59:59']);
        $this->article(['published_at' => '2026-11-05 16:00:00']);
        $this->article(['updated_at' => now()]); // Updating a draft is not publishing.

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('totalUsers', 4)->assertViewHas('newUsersToday', 2)
            ->assertViewHas('totalArticles', 5)->assertViewHas('publishedArticles', 4)
            ->assertViewHas('draftArticles', 1)->assertViewHas('publishedToday', 2)
            ->assertSee('Thursday, 5 November 2026')->assertSee($admin->email)
            ->assertSee(route('admin.articles.create'))->assertSee('View Article Feedback')
            ->assertDontSee('Coming Soon')->assertViewHas('feedbackSummary', [
                'reviewCount' => 0, 'averageRating' => null, 'articlesReviewed' => 0,
                'writtenFeedbackCount' => 0, 'pendingCount' => 0,
            ]);
        Http::assertNothingSent();
    }

    public function test_lifetime_summary_cards_link_to_existing_management_routes_while_today_cards_remain_static(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk();
        $document = new \DOMDocument;
        $previousErrors = libxml_use_internal_errors(true);
        $document->loadHTML($response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);
        $xpath = new \DOMXPath($document);

        $userCard = $xpath->query('//a[contains(concat(" ", normalize-space(@class), " "), " admin-stat-link ")][.//h2[normalize-space()="Total Registered Users"]]')->item(0);
        $articleCard = $xpath->query('//a[contains(concat(" ", normalize-space(@class), " "), " admin-stat-link ")][.//h2[normalize-space()="Total Articles"]]')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $userCard);
        $this->assertInstanceOf(\DOMElement::class, $articleCard);
        $this->assertSame(route('admin.users.index'), $userCard->getAttribute('href'));
        $this->assertSame(route('admin.articles.index'), $articleCard->getAttribute('href'));
        $this->assertStringContainsString('View all users', $userCard->textContent);
        $this->assertStringContainsString('Manage articles', $articleCard->textContent);
        $this->assertSame(0, $xpath->query('.//a|.//button', $userCard)->length);
        $this->assertSame(0, $xpath->query('.//a|.//button', $articleCard)->length);

        foreach (['New Users Today', 'Published Today'] as $staticLabel) {
            $this->assertSame(1, $xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " admin-stat ")][.//h2[normalize-space()="' . $staticLabel . '"]]')->length);
            $this->assertSame(0, $xpath->query('//a[contains(concat(" ", normalize-space(@class), " "), " admin-stat-link ")][.//h2[normalize-space()="' . $staticLabel . '"]]')->length);
        }
    }

    public function test_activity_panels_use_independent_columns_and_recent_articles_follow_both_columns(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);

        $left = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " admin-activity-columns ")]/div[contains(concat(" ", normalize-space(@class), " "), " admin-dashboard-column--left ")]')->item(0);
        $right = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " admin-activity-columns ")]/div[contains(concat(" ", normalize-space(@class), " "), " admin-dashboard-column--right ")]')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $left);
        $this->assertInstanceOf(\DOMElement::class, $right);
        $this->assertSame(['User Registration Trend', 'User Engagement Overview', 'Attention Centre', 'Article Feedback'], array_map(
            static fn (\DOMElement $heading): string => trim($heading->textContent),
            iterator_to_array($xpath->query('.//h2', $left)),
        ));
        $this->assertSame(['Educational Content Distribution', 'Article Content Maintenance'], array_map(
            static fn (\DOMElement $heading): string => trim($heading->textContent),
            iterator_to_array($xpath->query('.//h2', $right)),
        ));

        $activityColumns = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " admin-activity-columns ")]')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $activityColumns);
        $dashboardSections = $xpath->query('//main[@id="main-content"]/*[self::div[contains(@class, "admin-activity-columns")] or self::section[contains(@class, "admin-recent")]]');
        $this->assertCount(2, iterator_to_array($dashboardSections));
        $this->assertStringContainsString('admin-activity-columns', $dashboardSections->item(0)->getAttribute('class'));
        $this->assertStringContainsString('admin-recent', $dashboardSections->item(1)->getAttribute('class'));
        $feedback = $xpath->query('.//section[contains(@class, "admin-feedback")]', $left)->item(0);
        $this->assertInstanceOf(\DOMElement::class, $feedback);
        $this->assertSame(1, $xpath->query('//section[contains(@class, "admin-feedback")]')->length);
    }

    public function test_periods_include_zero_days_and_do_not_change_lifetime_totals(): void
    {
        $admin = $this->admin();
        foreach (['2026-10-06 16:00:00', '2026-10-29 16:00:00', '2026-11-04 16:00:00'] as $date) {
            User::factory()->create(['created_at' => $date]);
        }
        User::factory()->create(['role' => 'admin', 'created_at' => '2026-11-04 17:00:00']);
        foreach (['today' => [1, 1], '7d' => [7, 2], '30d' => [30, 3]] as $period => [$days, $registrations]) {
            $this->actingAs($admin)->get(route('admin.dashboard', ['period' => $period]))
                ->assertOk()->assertViewHas('totalUsers', 3)
                ->assertViewHas('activity', function (array $activity) use ($days, $registrations): bool {
                    return count($activity['trend']) === $days && $activity['registrations'] === $registrations
                        && end($activity['trend'])['date'] === '2026-11-05';
                });
        }
        $response = $this->getJson(route('admin.dashboard'))->assertOk()
            ->assertJsonPath('period', '7d')->assertJsonPath('registrations', 2);
        $this->assertStringContainsString('2026-11-01</th><td>0</td>', $response->json('chart'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertArrayNotHasKey('users', $response->json());
        $this->getJson(route('admin.dashboard', ['period' => 'all']))->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->getJson(route('admin.dashboard', ['period' => ['7d']]))->assertUnprocessable();
    }

    public function test_categories_attention_and_recent_articles_use_saved_content(): void
    {
        $admin = $this->admin();
        $old = $this->article(['title' => 'Review this article', 'published_at' => '2026-04-01', 'updated_at' => '2026-05-05 02:00:00']);
        $this->article(['title' => 'Missing publication details', 'source_url' => ' ', 'reviewed_at' => null]);
        for ($index = 1; $index <= 6; $index++) {
            $this->article(['title' => 'Recent article '.$index, 'updated_at' => now()->subMinutes(7 - $index)]);
        }
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('reviewSuggested', 1)->assertViewHas('missingContent', 1)
            ->assertViewHas('emptyCategories', ['Activity education'])
            ->assertViewHas('categories', [['label' => 'Diet education', 'count' => 1], ['label' => 'Activity education', 'count' => 0]])
            ->assertViewHas('recentArticles', fn ($articles) => $articles->count() === 5 && $articles->first()->title === 'Missing publication details' && ! $articles->contains('id', $old->id))
            ->assertSee('Review suggested')->assertSee('Missing required text or publication details')
            ->assertSee('1 Apr 2026')->assertDontSee('Everything is up to date. No outstanding content tasks.');
    }

    public function test_recent_article_categories_use_current_preference_groups_and_legacy_fallback(): void
    {
        $diet = $this->article([
            'title' => 'Diet preference article', 'category' => null,
            'article_preferences' => ['food_pattern' => ['vegan']], 'updated_at' => now()->subMinutes(1),
        ]);
        $activity = $this->article([
            'title' => 'Activity preference article', 'category' => null,
            'article_preferences' => ['movement_interest' => ['cycling']], 'updated_at' => now()->subMinutes(2),
        ]);
        $both = $this->article([
            'title' => 'Multiple preference categories', 'category' => null,
            'article_preferences' => [
                'dietary_restrictions' => ['gluten_free'],
                'movement_interest' => ['walking'],
            ], 'updated_at' => now()->subMinutes(3),
        ]);
        $legacy = $this->article([
            'title' => 'Legacy activity article', 'category' => 'activity', 'target_preference' => 'walking',
            'updated_at' => now()->subMinutes(4),
        ]);
        $uncategorised = $this->article([
            'title' => 'No valid assignment', 'category' => null,
            'article_preferences' => ['retired_group' => ['unknown_value']], 'updated_at' => now()->subMinutes(5),
        ]);

        $response = $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk();
        $labels = $response->viewData('recentArticleCategories');
        $this->assertSame(['Diet education'], $labels[$diet->id]);
        $this->assertSame(['Activity education'], $labels[$activity->id]);
        $this->assertSame(['Diet education', 'Activity education'], $labels[$both->id]);
        $this->assertSame(['Activity education'], $labels[$legacy->id]);
        $this->assertSame([], $labels[$uncategorised->id]);

        $response->assertSee('Diet education, Activity education')->assertSee('Uncategorised');
        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $uncategorisedRow = $xpath->query('//tr[th[.//a[normalize-space()="No valid assignment"]]]')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $uncategorisedRow);
        $this->assertSame('Uncategorised', trim($xpath->query('./td[1]', $uncategorisedRow)->item(0)->textContent));
    }

    public function test_assessments_count_successful_owned_records_once_even_with_multiple_models(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $recordId = $this->assessment($user, '2026-11-04 16:00:00');
        // Older assessments can have two model results for one completed submission.
        $user->predictionResults()->create([
            'health_record_id' => $recordId, 'assessment_date' => '2026-11-04 16:00:00',
            'model_name' => 'random_forest', 'model_version' => 'legacy-1',
            'predicted_outcome' => 1, 'probability_of_outcome_1' => .6,
        ]);
        $this->assessment($user, '2026-11-04 15:59:59');
        $this->assessment($user, '2026-09-01 00:00:00');
        $this->assessment($admin, '2026-11-04 16:00:00');
        $other = User::factory()->create();
        $other->predictionResults()->create([
            'health_record_id' => $recordId, 'assessment_date' => '2026-11-04 16:00:00',
            'model_name' => 'logistic_regression', 'model_version' => 'mismatched-owner',
            'predicted_outcome' => 1, 'probability_of_outcome_1' => .9,
        ]);
        // Measurements alone (including an unsuccessful submission) are not assessments.
        $emptyUser = User::factory()->create();
        $emptyUser->healthRecords()->create(['assessment_date' => now(), 'age' => 30, 'bmi' => 23]);
        $invalidId = $this->assessment($other, '2026-11-04 16:00:00');
        $other->predictionResults()->where('health_record_id', $invalidId)->update(['predicted_outcome' => 9]);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertViewHas('engagedUsers', 1);
        $this->getJson(route('admin.dashboard', ['period' => 'today']))->assertOk()->assertJsonPath('assessments', 1);
        $this->getJson(route('admin.dashboard', ['period' => '7d']))->assertOk()->assertJsonPath('assessments', 2)
            ->assertDontSee('probability_of_outcome_1')->assertDontSee('mismatched-owner')->assertDontSee($user->email);
    }

    public function test_empty_database_states_and_missing_categories_are_safe(): void
    {
        $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('totalUsers', 0)->assertViewHas('totalArticles', 0)->assertViewHas('engagedUsers', 0)
            ->assertSee('No registrations during this period')->assertSee('No articles yet.')
            ->assertSee('Everything is up to date. No outstanding content tasks.')
            ->assertSee('No published articles yet')->assertSee('No feedback submissions yet')
            ->assertDontSee('Average Rating');
        $this->article(['category' => null, 'title' => str_repeat('Long title ', 15), 'published_at' => now()]);
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Uncategorised')
            ->assertDontSee('Everything is up to date. No outstanding content tasks.');
    }

    public function test_dashboard_feedback_summary_uses_saved_ratings_and_links_to_authorised_management(): void
    {
        $admin = $this->admin();
        $firstArticle = $this->article(['title' => 'First feedback article']);
        $secondArticle = $this->article(['title' => 'Second feedback article']);
        $author = User::factory()->create();
        $firstArticle->reviews()->create(['user_id' => $author->id, 'rating' => 5, 'feedback_text' => 'Private written feedback']);
        $secondArticle->reviews()->create(['user_id' => User::factory()->create()->id, 'rating' => 3]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('feedbackSummary', [
                'reviewCount' => 2, 'averageRating' => 4.0, 'articlesReviewed' => 2,
                'writtenFeedbackCount' => 1, 'pendingCount' => 2,
            ])
            ->assertSee('Total Feedback')->assertSee('Articles Reviewed')->assertSee('4.0')
            ->assertSee('View Article Feedback')->assertSee(route('admin.article-feedback.index'), false)
            ->assertDontSee('Private written feedback');

        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//a[contains(@class,"admin-feedback-link") and @href="'.route('admin.article-feedback.index').'"]')->length);
        $this->actingAs(User::factory()->create())->get(route('admin.article-feedback.index'))->assertForbidden();
    }

    public function test_html_and_async_data_require_verified_administrator_access(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->getJson(route('admin.dashboard'))->assertUnauthorized();
        $this->actingAs(User::factory()->create())->get(route('admin.dashboard'))->assertForbidden();
        $this->getJson(route('admin.dashboard'))->assertForbidden();
        $this->actingAs(User::factory()->unverified()->create(['role' => 'admin']))
            ->get(route('admin.dashboard'))->assertRedirect(route('verification.notice'));
        $this->getJson(route('admin.dashboard'))->assertForbidden();
    }

    public function test_empty_content_distribution_keeps_the_existing_editor_options_and_renders_disclosures(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Educational Content Distribution')->assertDontSee('Articles by Category')
            ->assertDontSee('View category data')->assertSee('Expand a category and show empty selections to inspect all available matches.')
            ->assertViewHas('distributionMax', 1);
        $categories = $response->viewData('contentDistribution');
        $this->assertSame(['Diet education', 'Activity education'], array_column($categories, 'label'));
        $this->assertSame([0, 0], array_column($categories, 'count'));
        $this->assertSame([
            'All users with any preference', ...array_values(User::FOOD_PATTERNS),
            'Dietary restrictions · Lactose-free', 'Dietary restrictions · Gluten-free',
            'Dietary restrictions · Nut avoidance', 'Dietary restrictions · Seafood avoidance',
            'Dietary restrictions · Other',
        ], array_column($categories[0]['selections'], 'label'));
        $this->assertSame(['All users with any preference', ...array_values(User::MOVEMENT_INTERESTS)], array_column($categories[1]['selections'], 'label'));
        foreach ($categories as $category) {
            $this->assertSame([0], array_values(array_unique(array_column($category['selections'], 'count'))));
        }
        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(2, $xpath->query('//details[@data-content-category]/summary')->length);
        $response->assertSee('11 selections')->assertSee('7 selections');
        $this->assertSame(0, $xpath->query('//details[@data-content-category and @open]')->length);
        $this->assertSame(18, $xpath->query('//details[@data-content-category]//li')->length);
        $this->assertSame(18, $xpath->query('//details[@data-content-category]//li[@hidden]')->length);
        $this->assertSame(0, $xpath->query('//button[@data-empty-selection-toggle and @aria-expanded="true"]')->length);
        $this->assertSame(2, $xpath->query('//button[@data-empty-selection-toggle][@aria-expanded="false"]')->length);
        $response->assertSee('Show 11 empty selections')->assertSee('Show 7 empty selections')
            ->assertSee('Every selection currently has zero published articles.');
        $this->assertSame(0, $xpath->query('//section[@aria-labelledby="category-heading"]//table')->length);
        $this->assertSame(18, $xpath->query('//details[@data-content-category]//span[@style="width: 0%"]')->length);
    }

    public function test_content_distribution_counts_publications_once_and_uses_one_scale_for_all_categories(): void
    {
        foreach ([['diet', 'vegetarian', 3], ['diet', 'vegan', 1], ['diet', null, 2], ['diet', 'no_preference', 1], ['activity', 'walking', 4], ['activity', null, 1]] as [$category, $preference, $count]) {
            for ($i = 0; $i < $count; $i++) {
                $this->article(['category' => $category, 'target_preference' => $preference, 'published_at' => now()]);
            }
        }
        // Drafts and articles returned to draft must not contribute to the bars.
        $this->article(['category' => 'activity', 'target_preference' => 'cycling']);
        $unpublished = $this->article(['target_preference' => 'vegetarian', 'published_at' => now()]);
        $unpublished->forceFill(['published_at' => null])->save();

        $response = $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('publishedArticles', 12)->assertViewHas('distributionMax', 4);
        $categories = collect($response->viewData('contentDistribution'))->keyBy('label');
        $diet = $categories['Diet education'];
        $activity = $categories['Activity education'];
        $this->assertSame(7, $diet['count']);
        $this->assertSame(5, $activity['count']);
        $dietSelections = collect($diet['selections'])->keyBy('label');
        $this->assertSame(2, $dietSelections['All users with any preference']['count']);
        $this->assertSame(1, $dietSelections['No preference']['count']);
        $this->assertSame(3, $dietSelections['Vegetarian']['count']);
        $this->assertSame(0, collect($activity['selections'])->firstWhere('key', 'cycling')['count']);
        foreach ($categories as $category) {
            $this->assertSame($category['count'], array_sum(array_column($category['selections'], 'count')));
        }
        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//details[@data-content-category and @open]')->length);
        foreach (['Diet education' => $diet, 'Activity education' => $activity] as $label => $category) {
            $categoryDetails = $xpath->query('//details[@data-content-category][summary[contains(., "'.$label.'")]]')->item(0);
            $this->assertNotNull($categoryDetails);
            $emptyCount = count(array_filter($category['selections'], static fn (array $selection): bool => $selection['count'] === 0));
            $button = $xpath->query('.//button[@data-empty-selection-toggle]', $categoryDetails)->item(0);
            $this->assertNotNull($button);
            $this->assertSame($emptyCount, (int) preg_replace('/\D+/', '', $button->textContent));
            $this->assertSame($emptyCount, $xpath->query('.//li[@hidden]', $categoryDetails)->length);
            $this->assertSame(count($category['selections']) - $emptyCount, $xpath->query('.//li[not(@hidden)]', $categoryDetails)->length);
        }
        foreach (['Vegetarian' => '75%', 'Vegan' => '25%', 'Walking' => '100%', 'Cycling' => '0%'] as $label => $width) {
            $bar = $xpath->query('//li[div/span[text()="'.$label.'"]]/div[@aria-hidden="true"]/span')->item(0);
            $this->assertNotNull($bar);
            $this->assertSame('width: '.$width, $bar->getAttribute('style'));
        }
    }

    public function test_distribution_uses_current_editor_tags_and_deduplicates_categories_and_selections(): void
    {
        $this->article([
            'category' => 'diet', // retained legacy classification is not counted twice
            'article_preferences' => ['food_pattern' => ['vegan', 'vegetarian', 'vegan']],
            'published_at' => now(),
        ]);
        $this->article([
            'category' => 'diet',
            'article_preferences' => [
                'food_pattern' => ['vegan'],
                'dietary_restrictions' => ['gluten_free'],
                'movement_interest' => ['walking', 'walking'],
            ],
            'published_at' => now(),
        ]);
        $this->article([
            'category' => null,
            'article_preferences' => ['movement_interest' => ['cycling']],
            'published_at' => now(),
        ]);
        $this->article([
            'category' => 'retired_category',
            'article_preferences' => ['unknown_group' => ['unknown_value']],
            'published_at' => now(),
        ]);
        $this->article([
            'category' => 'activity',
            'article_preferences' => ['movement_interest' => ['swimming']],
            // A draft must never contribute to the distribution.
        ]);

        $response = $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('publishedArticles', 4)->assertViewHas('distributionMax', 2);
        $categories = collect($response->viewData('contentDistribution'))->keyBy('label');
        $diet = collect($categories['Diet education']['selections'])->keyBy('key');
        $activity = collect($categories['Activity education']['selections'])->keyBy('key');

        $this->assertSame(2, $categories['Diet education']['count']);
        $this->assertSame(2, $categories['Activity education']['count']);
        $this->assertSame(1, $categories['Uncategorised']['count']);
        $this->assertSame(2, $diet['vegan']['count']);
        $this->assertSame(1, $diet['vegetarian']['count']);
        $this->assertSame(1, $diet['dietary_restrictions:gluten_free']['count']);
        $this->assertSame(1, $activity['walking']['count']);
        $this->assertSame(1, $activity['cycling']['count']);
        $this->assertSame(1, $categories['Uncategorised']['selections'][0]['count']);

        $updated = EducationalArticle::query()->where('category', 'diet')->firstOrFail();
        $updated->forceFill(['article_preferences' => ['movement_interest' => ['dancing']]])->save();
        $refreshed = $this->get(route('admin.dashboard'))->assertOk()->viewData('contentDistribution');
        $refreshed = collect($refreshed)->keyBy('label');
        $this->assertSame(3, $refreshed['Activity education']['count']);
        $this->assertSame(1, collect($refreshed['Activity education']['selections'])->firstWhere('key', 'dancing')['count']);
    }

    public function test_distribution_retains_stored_legacy_classifications_without_losing_counts(): void
    {
        $this->article(['category' => 'archived_category', 'target_preference' => 'retired_selection']);
        $this->article(['category' => null, 'target_preference' => null, 'published_at' => now()]);
        $this->article(['category' => 'diet', 'target_preference' => 'old_food_choice', 'published_at' => now()]);
        $this->article(['category' => 'diet', 'target_preference' => '', 'published_at' => now()]);
        $response = $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('archived_category')->assertDontSee('retired_selection')->assertSee('Uncategorised');
        $categories = collect($response->viewData('contentDistribution'))->keyBy('label');
        $this->assertSame(3, $categories->sum('count'));
        $this->assertSame(1, $categories['Uncategorised']['count']);
        $diet = collect($categories['Diet education']['selections'])->keyBy('label');
        $this->assertSame(1, $diet['old_food_choice']['count']);
        $this->assertSame(1, $diet['Unspecified selection (empty value)']['count']);
        $this->assertSame(0, $diet['All users with any preference']['count']);
    }
}
