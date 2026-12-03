<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DashboardEducationTest extends TestCase
{
    use RefreshDatabase;

    private function article(string $title, array $attributes = []): EducationalArticle
    {
        return EducationalArticle::forceCreate([
            'title' => $title, 'summary' => 'General education.', 'body' => 'Educational content.',
            'category' => null, 'article_preferences' => [], 'published_at' => '2026-11-20 00:00:00', ...$attributes,
        ]);
    }

    public function test_preview_reuses_library_scopes_deduplicates_and_limits_to_three_newest_matches(): void
    {
        $user = User::factory()->create(['food_pattern' => 'vegan', 'movement_interest' => 'cycling', 'dietary_restrictions' => ['nut_avoidance']]);
        $both = $this->article('Plant-based meals for an active week', ['article_preferences' => ['food_pattern' => ['vegan'], 'movement_interest' => ['cycling']], 'published_at' => '2026-11-21 00:00:00']);
        $diet = $this->article('Explore your saved food interests', ['article_preferences' => ['food_pattern' => ['vegan'], 'dietary_restrictions' => ['gluten_free']]]);
        $activity = $this->article('Make room for an activity you enjoy', ['category' => 'activity', 'target_preference' => 'cycling']);
        $older = $this->article('Older exact match', ['category' => 'diet', 'target_preference' => 'vegan', 'published_at' => '2026-11-19 00:00:00']);
        $draft = $this->article('Unpublished draft', ['category' => 'diet', 'target_preference' => 'vegan', 'published_at' => null]);
        $this->article('Incompatible food target', ['category' => 'diet', 'target_preference' => 'vegetarian']);
        $this->article('Display-only restriction match', ['article_preferences' => ['dietary_restrictions' => ['nut_avoidance']]]);
        $this->article('Overridden legacy target', ['category' => 'activity', 'target_preference' => 'cycling', 'article_preferences' => ['movement_interest' => ['walking']]]);
        $this->article('Untargeted fallback', ['category' => 'diet', 'target_preference' => null]);
        $other = User::factory()->create(['food_pattern' => 'vegetarian', 'movement_interest' => 'walking']);
        $this->actingAs($user);
        DB::enableQueryLog();

        $response = $this->get(route('dashboard'))->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $cards = $response->viewData('educationPreview')['cards'];
        $this->assertSame([$both->id, $activity->id, $diet->id], $cards->pluck('article.id')->all());
        $this->assertSame(['Matches your Vegan preference', 'Matches your Cycling interest'], array_column($cards[0]['matches'], 'label'));
        $this->assertLessThanOrEqual(3, count(array_filter($queries, fn ($query) => str_contains($query['query'], 'educational_articles'))));
        // Shared checklist status adds one aggregate, without restoring measurement cards.
        $measurementQueries = array_values(array_filter($queries, fn ($query) => str_contains($query['query'], 'health_measurements')));
        $this->assertCount(1, $measurementQueries);
        $this->assertStringContainsString('MAX(measured_at)', $measurementQueries[0]['query']);
        $response->assertSee('Selected for your interests')->assertSee('View all articles')
            ->assertDontSee('dashboard-measurements')->assertDontSee('Latest health measurements')->assertDontSee('Add a health measurement')
            ->assertDontSee('Unpublished draft')->assertDontSee('Incompatible food target')->assertDontSee('Display-only restriction match')
            ->assertDontSee('Overridden legacy target')->assertDontSee('Untargeted fallback')->assertDontSee($older->title);
        foreach ($cards as $card) {
            $response->assertSee(route('education.show', $card['article']));
        }
        $this->get(route('education.show', $draft))->assertNotFound();
        $this->assertNull($draft->fresh()->published_at);
        $library = $this->get(route('education.index'))->assertOk();
        $libraryIds = $library->viewData('dietArticles')->merge($library->viewData('activityArticles'))->modelKeys();
        foreach ($cards as $card) {
            $this->assertContains($card['article']->id, $libraryIds);
        }
        $this->actingAs($other)->get(route('dashboard'))->assertOk()->assertDontSee($both->title)->assertDontSee('Matches your Vegan preference');
        $this->preview('dashboard-articles', $response->getContent());
    }

    public function test_match_labels_only_name_the_preference_that_caused_each_match(): void
    {
        $user = User::factory()->create(['food_pattern' => 'vegan', 'movement_interest' => 'cycling']);
        $activity = $this->article('<script>Literal title</script>', ['article_preferences' => ['movement_interest' => ['cycling'], 'food_pattern' => ['vegetarian']]]);
        $modern = $this->article('Authoritative modern target', ['category' => 'diet', 'target_preference' => 'vegetarian', 'article_preferences' => ['food_pattern' => ['vegan']]]);
        $this->article('Cleared targeting', ['category' => 'diet', 'target_preference' => 'vegan', 'article_preferences' => ['food_pattern' => []]]);

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee($activity->title)->assertDontSee($activity->title, false)->assertDontSee('Cleared targeting');

        $cards = $response->viewData('educationPreview')['cards']->keyBy('article.id');
        $this->assertSame([['category' => 'Activity Education', 'label' => 'Matches your Cycling interest']], $cards[$activity->id]['matches']);
        $this->assertSame([['category' => 'Nutrition Education', 'label' => 'Matches your Vegan preference']], $cards[$modern->id]['matches']);
        $response->assertSee('dietary restrictions do not affect these matches');
    }

    #[TestWith([null, null])]
    #[TestWith(['no_preference', 'no_preference'])]
    #[TestWith(['unknown', null])]
    public function test_missing_specific_preferences_show_settings_without_generic_fallbacks(?string $food, ?string $activity): void
    {
        $user = User::factory()->create(['food_pattern' => $food, 'movement_interest' => $activity, 'dietary_restrictions' => ['gluten_free']]);
        $this->article('Generic nutrition article', ['category' => 'diet']);
        $this->article('Generic activity article', ['category' => 'activity']);

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('Save a food pattern or activity interest')
            ->assertSee(route('profile.preferences.edit'))->assertDontSee('Generic nutrition article')->assertDontSee('Generic activity article');

        $this->assertFalse($response->viewData('educationPreview')['has_preferences']);
        $this->assertCount(0, $response->viewData('educationPreview')['cards']);
    }

    public function test_saved_preference_with_no_targeted_matches_shows_an_honest_empty_state(): void
    {
        $user = User::factory()->create(['food_pattern' => 'pescatarian', 'movement_interest' => 'no_preference']);
        $this->article('Generic fallback', ['category' => 'diet']);
        $this->article('Different food target', ['category' => 'diet', 'target_preference' => 'vegan']);
        $this->article('Matching unpublished draft', ['category' => 'diet', 'target_preference' => 'pescatarian', 'published_at' => null]);

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('No matching articles are available yet.')
            ->assertSee(route('education.index'))->assertDontSee('Generic fallback')->assertDontSee('Different food target');

        $this->assertTrue($response->viewData('educationPreview')['has_preferences']);
        $this->assertCount(0, $response->viewData('educationPreview')['cards']);
        $this->preview('dashboard-articles-empty', $response->getContent());
    }

    public function test_one_real_match_is_not_padded_and_remains_independent_of_history_filters(): void
    {
        $user = User::factory()->create(['food_pattern' => null, 'movement_interest' => 'gardening']);
        $article = $this->article('A longer editorial article title that wraps naturally while exploring the activity you enjoy', ['article_preferences' => ['movement_interest' => ['gardening']]]);
        $this->article('Unrelated cycling', ['article_preferences' => ['movement_interest' => ['cycling']]]);
        $this->actingAs($user);

        $before = $this->get(route('dashboard'))->assertOk();
        $after = $this->get(route('dashboard', ['start_date' => '2026-11-10', 'end_date' => '2026-11-10']))->assertOk();

        $this->assertSame([$article->id], $before->viewData('educationPreview')['cards']->pluck('article.id')->all());
        $this->assertSame([$article->id], $after->viewData('educationPreview')['cards']->pluck('article.id')->all());
        $after->assertSee('Matches your Gardening interest')->assertDontSee('Unrelated cycling');
    }

    private function preview(string $name, string $html): void
    {
        if ($directory = getenv('HOME_DASHBOARD_FIXTURES')) {
            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
            file_put_contents($directory.'/'.$name.'.html', $html);
        }
    }
}
