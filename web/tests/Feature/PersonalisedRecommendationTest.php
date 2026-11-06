<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\PredictionResult;
use App\Models\Recommendation;
use App\Models\RecommendationRule;
use App\Models\User;
use Database\Seeders\RecommendationRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersonalisedRecommendationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RecommendationRuleSeeder::class);
    }

    public function test_unauthenticated_users_cannot_access_recommendations(): void
    {
        $this->get(route('recommendations.index'))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_view_their_recommendation_page(): void
    {
        $user = User::factory()->create();
        $this->createPrediction($user);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('My Recommendations')
            ->assertSee('Personalised Health Guidance')
            ->assertSee('Based on your latest assessment from')
            ->assertSee('12 June 2026')
            ->assertSee('Why this was suggested');
    }

    public function test_user_without_an_authorised_prediction_receives_the_empty_state(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('No personalised recommendations yet')
            ->assertSee('Complete a health assessment first')
            ->assertSee('Start a health assessment');

        $this->assertDatabaseCount('recommendations', 0);
    }

    public function test_recommendations_use_only_the_authenticated_users_saved_prediction(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->createPrediction($owner, 1);
        $this->createPrediction($otherUser, 0);

        $this->actingAs($owner)
            ->get(route('recommendations.index'))
            ->assertSee('Consider follow-up for this estimated result')
            ->assertDontSee('Continue sustainable prevention habits');

        $this->actingAs($otherUser)
            ->get(route('recommendations.index'))
            ->assertSee('Continue sustainable prevention habits')
            ->assertDontSee('Consider follow-up for this estimated result');

        $this->assertDatabaseCount('recommendations', 2);
        $this->assertSame(1, Recommendation::where('user_id', $owner->id)->firstOrFail()->predictionResult->predicted_outcome);
        $this->assertSame(0, Recommendation::where('user_id', $otherUser->id)->firstOrFail()->predictionResult->predicted_outcome);
    }

    public function test_lower_and_higher_estimated_likelihoods_produce_different_safe_guidance(): void
    {
        $preferences = [
            'health_goal' => 'improve_eating_habits',
            'food_pattern' => 'vegetarian',
            'dietary_restrictions' => ['none'],
            'movement_interest' => 'walking',
            'exercise_ability' => 'light_activity_only',
        ];
        $lowerUser = User::factory()->create($preferences);
        $higherUser = User::factory()->create($preferences);
        $this->createPrediction($lowerUser, 0);
        $this->createPrediction($higherUser, 1);

        $this->actingAs($lowerUser)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Lower estimated likelihood (0)')
            ->assertSee('Continue sustainable prevention habits')
            ->assertSee('your saved assessment contains the existing lower estimated-likelihood outcome')
            ->assertDontSee('Consider follow-up for this estimated result')
            ->assertDontSee('You have diabetes')
            ->assertDontSee('You are diabetic')
            ->assertDontSee('You will develop diabetes');

        $this->actingAs($higherUser)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Higher estimated likelihood (1)')
            ->assertSee('Consider follow-up for this estimated result')
            ->assertSee('your saved assessment contains the existing higher estimated-likelihood outcome')
            ->assertSee('Use plant-based protein choices')
            ->assertSee('Keep activity gentle')
            ->assertDontSee('Continue sustainable prevention habits')
            ->assertDontSee('You have diabetes')
            ->assertDontSee('You are diabetic')
            ->assertDontSee('You will develop diabetes');

        $lowerTitles = $this->recommendationTitles($lowerUser);
        $higherTitles = $this->recommendationTitles($higherUser);
        $this->assertNotSame($lowerTitles, $higherTitles);
    }

    public function test_health_goal_and_food_preference_affect_applicable_recommendations_and_explanations(): void
    {
        $user = User::factory()->create([
            'health_goal' => 'improve_eating_habits',
            'food_pattern' => 'vegetarian',
            'movement_interest' => 'cycling',
            'exercise_ability' => 'moderate_activity',
        ]);
        $this->createPrediction($user, 0);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Make eating habits easier to sustain')
            ->assertSee('Use plant-based protein choices')
            ->assertSee('your selected goal is Improve eating habits')
            ->assertSee('you indicated a Vegetarian food preference')
            ->assertSee('you selected Cycling as your preferred activity');
    }

    public function test_food_pattern_remains_distinct_from_dietary_restrictions_in_recommendations(): void
    {
        $user = User::factory()->create([
            'food_pattern' => 'vegan',
            'dietary_restrictions' => ['none'],
        ]);
        $this->createPrediction($user, 0);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Use plant-based protein choices')
            ->assertSee('you indicated a Vegan food preference');

        $snapshot = Recommendation::firstOrFail()->preferences_snapshot;
        $this->assertSame('vegan', $snapshot['food_pattern']);
        $this->assertSame(['none'], $snapshot['dietary_restrictions']);
    }

    public function test_other_restriction_is_traced_without_affecting_recommendation_matching(): void
    {
        $user = User::factory()->create([
            'dietary_restrictions' => ['other'],
            'dietary_restriction_other' => 'Egg avoidance',
        ]);
        $this->createPrediction($user, 0);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('self-reported dietary preference/restriction, not medically verified information');

        $snapshot = Recommendation::firstOrFail()->preferences_snapshot;
        $this->assertSame(['other'], $snapshot['dietary_restrictions']);
        $this->assertSame('Egg avoidance', $snapshot['dietary_restriction_other']);
    }

    public function test_exercise_ability_changes_activity_recommendations(): void
    {
        $lightUser = User::factory()->create(['exercise_ability' => 'light_activity_only']);
        $moderateUser = User::factory()->create(['exercise_ability' => 'moderate_activity']);
        $this->createPrediction($lightUser);
        $this->createPrediction($moderateUser);

        $this->actingAs($lightUser)
            ->get(route('recommendations.index'))
            ->assertSee('Keep activity gentle')
            ->assertDontSee('Try moderate everyday movement');

        $this->actingAs($moderateUser)
            ->get(route('recommendations.index'))
            ->assertSee('Try moderate everyday movement')
            ->assertDontSee('Keep activity gentle');
    }

    public function test_higher_estimated_likelihood_still_respects_dietary_restrictions(): void
    {
        $unsafeRule = RecommendationRule::create([
            'name' => 'Unsafe higher-risk gluten example',
            'category' => 'nutrition',
            'conditions' => [
                'predicted_outcome' => 1,
                'dietary_restrictions_excludes' => ['gluten_free'],
            ],
            'recommendation_text' => 'Choose wheat bread regardless of the saved restriction.',
            'priority' => 100,
            'is_active' => true,
        ]);
        $user = User::factory()->create([
            'food_pattern' => 'vegetarian',
            'dietary_restrictions' => ['gluten_free'],
        ]);
        $this->createPrediction($user, 1);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Consider follow-up for this estimated result')
            ->assertSee('Use plant-based protein choices')
            ->assertDontSee('Unsafe higher-risk gluten example')
            ->assertDontSee('Choose wheat bread regardless of the saved restriction.');

        $this->assertDatabaseMissing('recommendation_items', [
            'recommendation_rule_id' => $unsafeRule->id,
        ]);
    }

    public function test_general_activity_guidance_is_suppressed_when_specific_activity_guidance_matches(): void
    {
        $user = User::factory()->create([
            'health_goal' => 'increase_physical_activity',
            'movement_interest' => 'walking',
            'exercise_ability' => 'light_activity_only',
        ]);
        $this->createPrediction($user, 0);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Build activity around your goal')
            ->assertSee('Keep activity gentle')
            ->assertDontSee('Choose movement that fits you');

        $titles = $this->recommendationTitles($user);
        $this->assertSame(2, count(array_intersect([
            'Build activity around your goal',
            'Keep activity gentle',
        ], $titles)));
    }

    public function test_distinct_specific_nutrition_guidance_is_kept_for_multiple_needs(): void
    {
        RecommendationRule::create([
            'name' => 'Avoid nuts in compatible meals',
            'category' => 'nutrition',
            'conditions' => ['dietary_restrictions_includes' => ['nut_avoidance']],
            'recommendation_text' => 'Check ingredients and avoid nuts where your saved restriction requires it.',
            'priority' => 25,
            'is_active' => true,
        ]);
        $user = User::factory()->create([
            'food_pattern' => 'vegan',
            'dietary_restrictions' => ['gluten_free', 'nut_avoidance'],
        ]);
        $this->createPrediction($user, 0);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Use plant-based protein choices')
            ->assertSee('Choose naturally gluten-free staples')
            ->assertSee('Avoid nuts in compatible meals')
            ->assertDontSee('Build balanced everyday meals');
    }

    public function test_multiple_dietary_restrictions_exclude_incompatible_rules(): void
    {
        $unsafeRule = RecommendationRule::create([
            'name' => 'Unsafe example with nuts and wheat',
            'category' => 'nutrition',
            'conditions' => [
                'dietary_restrictions_excludes' => ['nut_avoidance', 'gluten_free'],
            ],
            'recommendation_text' => 'Try nuts and wheat bread as the centre of a meal.',
            'priority' => 100,
            'is_active' => true,
        ]);
        $user = User::factory()->create([
            'dietary_restrictions' => ['gluten_free', 'nut_avoidance'],
        ]);
        $this->createPrediction($user);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertDontSee('Unsafe example with nuts and wheat')
            ->assertDontSee('Try nuts and wheat bread as the centre of a meal.');

        $this->assertDatabaseMissing('recommendation_items', [
            'recommendation_rule_id' => $unsafeRule->id,
        ]);
    }

    public function test_no_preference_still_produces_general_guidance(): void
    {
        $user = User::factory()->create();
        $this->createPrediction($user);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Build balanced everyday meals')
            ->assertSee('Choose movement that fits you')
            ->assertSee('You have not configured personalisation preferences yet');

        $this->assertDatabaseHas('recommendations', [
            'user_id' => $user->id,
            'prediction_result_id' => PredictionResult::where('user_id', $user->id)->value('id'),
        ]);
    }

    public function test_generated_recommendations_are_saved_and_reused_for_unchanged_inputs(): void
    {
        $user = User::factory()->create();
        $prediction = $this->createPrediction($user);

        $this->actingAs($user)->get(route('recommendations.index'))->assertOk();
        $this->actingAs($user)->get(route('recommendations.index'))->assertOk();

        $this->assertDatabaseCount('recommendations', 1);
        $this->assertGreaterThan(0, Recommendation::firstOrFail()->items()->count());
        $this->assertSame($prediction->id, Recommendation::firstOrFail()->prediction_result_id);
        $this->assertIsArray(Recommendation::firstOrFail()->preferences_snapshot);
    }

    public function test_only_published_education_articles_are_linked(): void
    {
        $published = EducationalArticle::create([
            'title' => 'Published everyday food guidance',
            'summary' => 'Published summary.',
            'body' => 'Published body.',
            'category' => 'diet',
            'source_name' => 'Example source',
            'source_url' => 'https://example.test/published',
            'reviewed_at' => '2026-06-01',
        ]);
        $published->forceFill(['published_at' => now()])->save();
        $draft = EducationalArticle::create([
            'title' => 'Draft everyday activity guidance',
            'summary' => 'Draft summary.',
            'body' => 'Draft body.',
            'category' => 'activity',
        ]);
        RecommendationRule::where('name', 'Build balanced everyday meals')->update(['education_article_id' => $published->id]);
        RecommendationRule::where('name', 'Choose movement that fits you')->update(['education_article_id' => $draft->id]);
        $user = User::factory()->create();
        $this->createPrediction($user);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Learn more')
            ->assertSee(route('education.show', $published), false)
            ->assertDontSee('Draft everyday activity guidance');

        $recommendation = Recommendation::firstOrFail();
        $this->assertSame($published->id, $recommendation->items()->where('title', 'Build balanced everyday meals')->value('education_article_id'));
        $this->assertNull($recommendation->items()->where('title', 'Choose movement that fits you')->value('education_article_id'));
    }

    public function test_changed_preferences_create_an_updated_recommendation_snapshot(): void
    {
        $user = User::factory()->create();
        $this->createPrediction($user);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertSee('Build balanced everyday meals');

        $user->update(['health_goal' => 'improve_eating_habits']);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertSee('Make eating habits easier to sustain');

        $this->assertDatabaseCount('recommendations', 2);
        $this->assertCount(2, $user->recommendations()->get());
    }

    private function createPrediction(User $user, int $outcome = 0): PredictionResult
    {
        $record = $user->healthRecords()->create([
            'assessment_date' => '2026-06-12 14:30:00',
            'measured_at' => '2026-06-12 14:30:00',
            'pregnancies' => 2,
            'glucose' => 120,
            'blood_pressure' => 70,
            'skin_thickness' => 20,
            'insulin' => 80,
            'bmi' => 25.5,
            'diabetes_pedigree_function' => 0.5,
            'age' => 35,
        ]);

        return $user->predictionResults()->create([
            'health_record_id' => $record->id,
            'assessment_date' => '2026-06-12 14:30:00',
            'model_name' => 'logistic_regression',
            'model_version' => 'recommendation-test-1',
            'predicted_outcome' => $outcome,
            'probability_of_outcome_1' => $outcome === 1 ? 0.73 : 0.24,
        ]);
    }

    /**
     * @return list<string>
     */
    private function recommendationTitles(User $user): array
    {
        return Recommendation::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->firstOrFail()
            ->items()
            ->pluck('title')
            ->all();
    }
}
