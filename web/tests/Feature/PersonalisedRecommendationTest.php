<?php

namespace Tests\Feature;

use App\Models\EducationalArticle;
use App\Models\PredictionResult;
use App\Models\Recommendation;
use App\Models\RecommendationRule;
use App\Models\User;
use App\Services\ActivityEducationContent;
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
            ->assertSee('Your personalised guidance')
            ->assertSee('Explore practical guidance from your saved assessment and preferences.')
            ->assertSee('12 Jun 2026')
            ->assertSee('Why this was suggested');
    }

    public function test_assessment_result_links_to_personalised_recommendations_and_separate_education_module(): void
    {
        $user = User::factory()->create();
        $prediction = $this->createCdcPrediction($user);

        $this->actingAs($user)
            ->get(route('prediction.show', $prediction->id))
            ->assertOk()
            ->assertSee('Explore recommendations based on this assessment or browse health education resources.')
            ->assertSee('lifestyle-next-action--primary')
            ->assertSee('lifestyle-next-action--secondary')
            ->assertSee('View Personalised Recommendations')
            ->assertSee(route('recommendations.index', ['prediction_result' => $prediction->id]), false)
            ->assertSee('Explore Health Education')
            ->assertSee(route('education.index'), false)
            ->assertDontSee('Explore health guidance');
    }

    public function test_recommendations_can_use_the_selected_owned_assessment_instead_of_the_latest(): void
    {
        $user = User::factory()->create();
        $selected = $this->createPrediction($user, 1);
        $this->createPrediction($user, 0);

        $this->actingAs($user)
            ->get(route('recommendations.index', ['prediction_result' => $selected->id]))
            ->assertOk()
            ->assertSee('Positive model classification (1)')
            ->assertSee('Consider follow-up for this estimated result');

        $this->assertDatabaseHas('recommendations', [
            'user_id' => $user->id,
            'prediction_result_id' => $selected->id,
        ]);
    }

    public function test_recommendation_assessment_context_is_owner_scoped(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $otherPrediction = $this->createPrediction($other);

        $this->actingAs($owner)
            ->get(route('recommendations.index', ['prediction_result' => $otherPrediction->id]))
            ->assertNotFound();

        $this->assertDatabaseCount('recommendations', 0);
    }

    public function test_seeder_contains_the_restored_canonical_recommendation_rules(): void
    {
        $expectedRules = [
            'Use comfortable walking' => [
                'physical_activity',
                ['health_goal' => 'increase_physical_activity', 'movement_interest' => 'walking', 'exercise_ability' => 'light_activity_only'],
                'Use comfortable walking as a practical way to add regular movement, and increase duration gradually only within your current ability.',
                40,
            ],
            'Choose varied vegan-friendly meals' => [
                'nutrition',
                ['food_pattern' => 'vegan'],
                'Choose a varied plant-based eating pattern with vegetables, fruits, whole grains, pulses and other suitable minimally processed foods.',
                40,
            ],
            'Try moderate walking' => [
                'physical_activity',
                ['health_goal' => 'increase_physical_activity', 'movement_interest' => 'walking', 'exercise_ability' => 'moderate_activity'],
                'Use brisk or purposeful walking as a regular moderate activity if it feels appropriate for your current ability.',
                40,
            ],
            'Try moderate cycling' => [
                'physical_activity',
                ['health_goal' => 'increase_physical_activity', 'movement_interest' => 'cycling', 'exercise_ability' => 'moderate_activity'],
                'Use recreational cycling as one option for regular moderate physical activity if it fits your ability and circumstances.',
                40,
            ],
            'Combine activity with sustainable weight management' => [
                'physical_activity',
                ['health_goal' => 'weight_management', 'exercise_ability' => 'moderate_activity'],
                'Combine regular moderate physical activity with sustainable eating habits as part of a long-term weight-management approach.',
                40,
            ],
            'When to seek professional advice' => [
                'follow_up',
                [],
                'If you are concerned about symptoms, measurements or your health status, seek advice from a qualified healthcare professional rather than relying only on the CarePulse prototype result.',
                50,
            ],
            'Start one realistic preventive habit' => [
                'general_wellbeing',
                ['health_goal' => 'no_preference'],
                'Start with one realistic preventive habit that you feel able to maintain, such as improving meal quality or adding regular movement.',
                20,
            ],
            'Keep changes sustainable' => [
                'general_wellbeing',
                ['health_goal' => 'maintain_general_health'],
                'Focus on sustainable habits across both eating and physical activity rather than making many difficult changes at once.',
                30,
            ],
        ];

        foreach ($expectedRules as $name => [$category, $conditions, $text, $priority]) {
            $rule = RecommendationRule::where('name', $name)->firstOrFail();

            $this->assertSame($category, $rule->category);
            $this->assertSame($conditions, $rule->conditions);
            $this->assertSame($text, $rule->recommendation_text);
            $this->assertSame($priority, $rule->priority);
            $this->assertTrue($rule->is_active);
        }
    }

    public function test_seeder_deactivates_only_the_known_legacy_duplicate_and_is_idempotent(): void
    {
        $legacyText = 'Break up long periods of sitting with brief movement when practical during the day.';
        $legacyDuplicate = RecommendationRule::create([
            'name' => 'Choose movement that fits you',
            'category' => 'physical_activity',
            'conditions' => [],
            'recommendation_text' => $legacyText,
            'priority' => 30,
            'is_active' => true,
        ]);
        $canonical = RecommendationRule::where('name', 'Choose movement that fits you')
            ->where('recommendation_text', 'Choose comfortable everyday movement that matches your self-reported ability, such as walking, cycling, swimming, dancing, or gardening.')
            ->firstOrFail();
        $initialRuleCount = RecommendationRule::count();

        $this->seed(RecommendationRuleSeeder::class);
        $this->seed(RecommendationRuleSeeder::class);

        $this->assertFalse($legacyDuplicate->fresh()->is_active);
        $this->assertTrue($canonical->fresh()->is_active);
        $this->assertSame(
            1,
            RecommendationRule::where('name', 'Choose movement that fits you')
                ->where('is_active', true)
                ->count()
        );
        $this->assertSame($initialRuleCount, RecommendationRule::count());
    }

    public function test_seeder_creates_a_new_canonical_rule_when_only_the_legacy_duplicate_exists(): void
    {
        $name = 'Choose movement that fits you';
        $legacyText = 'Break up long periods of sitting with brief movement when practical during the day.';
        $canonicalText = 'Choose comfortable everyday movement that matches your self-reported ability, such as walking, cycling, swimming, dancing, or gardening.';

        RecommendationRule::where('name', $name)->delete();
        $legacyRule = RecommendationRule::create([
            'name' => $name,
            'category' => 'physical_activity',
            'conditions' => [],
            'recommendation_text' => $legacyText,
            'priority' => 30,
            'is_active' => false,
        ]);

        $this->assertSame(1, RecommendationRule::where('name', $name)->count());

        $this->seed(RecommendationRuleSeeder::class);

        $legacyRule->refresh();
        $this->assertFalse($legacyRule->is_active);
        $this->assertSame($legacyText, $legacyRule->recommendation_text);

        $canonicalRule = RecommendationRule::where('name', $name)
            ->where('recommendation_text', $canonicalText)
            ->where('is_active', true)
            ->firstOrFail();
        $this->assertNotSame($legacyRule->id, $canonicalRule->id);

        $this->seed(RecommendationRuleSeeder::class);

        $this->assertSame(2, RecommendationRule::where('name', $name)->count());
        $this->assertSame(
            1,
            RecommendationRule::where('name', $name)
                ->where('recommendation_text', $canonicalText)
                ->where('is_active', true)
                ->count()
        );
        $this->assertSame($legacyText, $legacyRule->fresh()->recommendation_text);
        $this->assertFalse($legacyRule->fresh()->is_active);
    }

    public function test_user_without_an_authorised_prediction_receives_the_empty_state(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('No saved assessment yet')
            ->assertSee('Complete a health assessment first')
            ->assertSee('Start a health assessment');

        $this->assertDatabaseCount('recommendations', 0);
    }

    public function test_cdc_recommendation_page_labels_model_score_without_calling_it_probability(): void
    {
        $user = User::factory()->create();
        $this->createCdcPrediction($user);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Negative model classification (0)')
            ->assertSee('Saved model score:')
            ->assertSee('Decision threshold:')
            ->assertSee('not a calibrated clinical probability')
            ->assertDontSee('Estimated probability of dataset outcome class 1');
    }

    public function test_recommendations_use_only_the_authenticated_users_saved_prediction(): void
    {
        $owner = User::factory()->create(['health_goal' => 'improve_eating_habits']);
        $otherUser = User::factory()->create(['health_goal' => 'improve_eating_habits']);
        $this->createPrediction($owner, 1);
        $this->createPrediction($otherUser, 0);

        $this->actingAs($owner)
            ->get(route('recommendations.index'))
            ->assertSee('Consider follow-up for this estimated result')
            ->assertSee('Continue sustainable prevention habits');

        $this->actingAs($otherUser)
            ->get(route('recommendations.index'))
            ->assertSee('Continue sustainable prevention habits')
            ->assertDontSee('Consider follow-up for this estimated result');

        $this->assertDatabaseCount('recommendations', 2);
        $this->assertSame(1, Recommendation::where('user_id', $owner->id)->firstOrFail()->predictionResult->predicted_outcome);
        $this->assertSame(0, Recommendation::where('user_id', $otherUser->id)->firstOrFail()->predictionResult->predicted_outcome);
    }

    public function test_model_classifications_produce_safe_non_diagnostic_guidance(): void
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
            ->assertSee('Negative model classification (0)')
            ->assertSee('Continue sustainable prevention habits')
            ->assertDontSee('Consider follow-up for this estimated result')
            ->assertDontSee('You have diabetes')
            ->assertDontSee('You are diabetic')
            ->assertDontSee('You will develop diabetes');

        $this->actingAs($higherUser)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Positive model classification (1)')
            ->assertSee('Consider follow-up for this estimated result')
            ->assertSee("your saved assessment has the model's positive classification")
            ->assertSee('Continue sustainable prevention habits')
            ->assertSee('Use plant-based protein choices')
            ->assertSee('Keep activity gentle')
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
            ->assertSee('you indicated a Vegetarian food preference');
    }

    public function test_feature_only_fruit_rule_explanation_does_not_include_unmatched_health_goal(): void
    {
        $user = User::factory()->create([
            'health_goal' => 'increase_physical_activity',
        ]);
        $this->createCdcPrediction($user, [
            'FruitFrequency' => 0.14,
        ]);
        RecommendationRule::create([
            'name' => 'Include fruit more regularly',
            'category' => 'nutrition',
            'conditions' => [
                'feature_conditions' => [
                    'FruitFrequency' => ['lt' => 1],
                ],
            ],
            'recommendation_text' => 'Include fruit more regularly.',
            'priority' => 100,
            'is_active' => true,
        ]);

        $this->actingAs($user)->get(route('recommendations.index'))->assertOk();

        $explanation = Recommendation::where('user_id', $user->id)
            ->firstOrFail()
            ->items()
            ->where('title', 'Include fruit more regularly')
            ->value('explanation');

        $this->assertStringContainsString(
            'your saved assessment recorded a fruit-related intake frequency of 0.14 times per day',
            $explanation
        );
        $this->assertStringNotContainsString('your selected goal is Increase physical activity', $explanation);
    }

    public function test_rule_health_goal_condition_remains_in_its_explanation(): void
    {
        $user = User::factory()->create([
            'health_goal' => 'improve_eating_habits',
        ]);
        $this->createPrediction($user, 0);

        $this->actingAs($user)->get(route('recommendations.index'))->assertOk();

        $explanation = Recommendation::where('user_id', $user->id)
            ->firstOrFail()
            ->items()
            ->where('title', 'Make eating habits easier to sustain')
            ->value('explanation');

        $this->assertStringContainsString('your selected goal is Improve eating habits', $explanation);
    }

    public function test_activity_rule_explains_only_the_movement_preferences_it_uses(): void
    {
        $user = User::factory()->create([
            'movement_interest' => 'walking',
            'exercise_ability' => 'light_activity_only',
        ]);
        $this->createPrediction($user, 0);
        RecommendationRule::create([
            'name' => 'Choose suitable walking',
            'category' => 'physical_activity',
            'conditions' => [
                'movement_interest' => 'walking',
                'exercise_ability' => 'light_activity_only',
            ],
            'recommendation_text' => 'Choose walking that suits your ability.',
            'priority' => 100,
            'is_active' => true,
        ]);

        $this->actingAs($user)->get(route('recommendations.index'))->assertOk();

        $explanation = Recommendation::where('user_id', $user->id)
            ->firstOrFail()
            ->items()
            ->where('title', 'Choose suitable walking')
            ->value('explanation');

        $this->assertStringContainsString('you selected Walking as your preferred activity', $explanation);
        $this->assertStringContainsString('your exercise ability is self-reported as Light activity only', $explanation);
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
            ->assertSee('Choose varied vegan-friendly meals')
            ->assertSee('you indicated a Vegan food preference');

        $snapshot = Recommendation::firstOrFail()->preferences_snapshot;
        $this->assertSame('vegan', $snapshot['food_pattern']);
        $this->assertSame(['none'], $snapshot['dietary_restrictions']);
    }

    public function test_other_restriction_is_traced_without_affecting_recommendation_matching(): void
    {
        RecommendationRule::create([
            'name' => 'Use a suitable alternative for other restrictions',
            'category' => 'nutrition',
            'conditions' => ['dietary_restrictions_includes' => ['other']],
            'recommendation_text' => 'Choose an alternative that fits your saved restriction.',
            'priority' => 100,
            'is_active' => true,
        ]);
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

    public function test_activity_content_mapping_covers_all_supported_preferences_without_adding_cards(): void
    {
        $expectedContext = [
            'walking' => 'routes can differ in surface, incline, surroundings and access',
            'cycling' => 'stationary, road and trail settings can differ in equipment and surroundings',
            'swimming' => 'pool and open-water environments differ in conditions, access and surroundings',
            'dancing' => 'Dance styles vary in rhythm, steps, coordination and whether movement is solo or shared',
            'gardening' => 'planting, watering and tending involve different movements and settings',
        ];

        foreach ($expectedContext as $movementInterest => $expectedText) {
            $user = User::factory()->create([
                'health_goal' => 'maintain_general_health',
                'movement_interest' => $movementInterest,
                'exercise_ability' => 'moderate_activity',
            ]);
            $this->createPrediction($user);

            $this->actingAs($user)->get(route('recommendations.index'))
                ->assertOk()
                ->assertSee('Try moderate everyday movement')
                ->assertSee('Activity context:')
                ->assertSee($expectedText)
                ->assertSee('Why this was suggested');

            $items = Recommendation::where('user_id', $user->id)->firstOrFail()->items()->get();
            $activityItems = $items->where('category', 'physical_activity');
            $this->assertCount(1, $activityItems);
            $this->assertSame(1, $activityItems->sum(fn ($item): int => substr_count($item->recommendation_text, 'Activity context:')));
            $this->assertStringContainsString('your exercise ability is self-reported as Moderate activity', $activityItems->first()->explanation);
            $this->assertStringContainsString("self-reported preference for ".User::MOVEMENT_INTERESTS[$movementInterest], $activityItems->first()->explanation);
            $this->assertStringContainsString('does not establish medical suitability', $activityItems->first()->explanation);
        }
    }

    public function test_activity_mapping_respects_goals_and_every_known_or_unknown_exercise_ability(): void
    {
        $scenarios = [
            ['maintain_general_health', 'light_activity_only', 'Keep activity gentle'],
            ['maintain_general_health', 'moderate_activity', 'Try moderate everyday movement'],
            ['maintain_general_health', 'comfortable_with_more_active_exercise', 'Explore more active options carefully'],
            ['maintain_general_health', 'no_preference', 'Choose movement that fits you'],
            ['maintain_general_health', null, 'Choose movement that fits you'],
            ['maintain_general_health', 'legacy_unknown_value', 'Choose movement that fits you'],
            ['increase_physical_activity', 'legacy_unknown_value', 'Build activity around your goal'],
            ['weight_management', 'moderate_activity', 'Combine activity with sustainable weight management'],
        ];

        foreach ($scenarios as [$healthGoal, $exerciseAbility, $expectedTitle]) {
            $user = User::factory()->create([
                'health_goal' => $healthGoal,
                'movement_interest' => 'swimming',
                'exercise_ability' => $exerciseAbility,
            ]);
            $this->createPrediction($user);

            $this->actingAs($user)->get(route('recommendations.index'))
                ->assertOk()
                ->assertSee($expectedTitle)
                ->assertSee('Activity context: Swimming takes place in water');

            $recommendation = $user->recommendations()->firstOrFail();
            $activityItems = $recommendation->items()->where('category', 'physical_activity')->get();
            $this->assertSame(1, $activityItems->sum(fn ($item): int => substr_count($item->recommendation_text, 'Activity context:')));
            $this->assertStringContainsString('self-reported preference for Swimming', $activityItems->firstWhere('title', $expectedTitle)->explanation);
        }
    }

    public function test_no_activity_preference_keeps_existing_recommendation_text_and_explanations(): void
    {
        $user = User::factory()->create([
            'health_goal' => 'maintain_general_health',
            'movement_interest' => 'no_preference',
            'exercise_ability' => 'moderate_activity',
        ]);
        $this->createPrediction($user);

        $this->actingAs($user)->get(route('recommendations.index'))->assertOk();

        $item = $user->recommendations()->firstOrFail()->items()->where('title', 'Try moderate everyday movement')->firstOrFail();
        $this->assertSame(RecommendationRule::where('name', 'Try moderate everyday movement')->value('recommendation_text'), $item->recommendation_text);
        $this->assertStringContainsString('self-reported as Moderate activity', $item->explanation);
        $this->assertStringNotContainsString('Activity context:', $item->recommendation_text);
        $this->assertStringNotContainsString('activity-context note', $item->explanation);
    }

    public function test_existing_walking_and_cycling_specific_rules_do_not_receive_duplicate_activity_context(): void
    {
        $scenarios = [
            ['walking', 'light_activity_only', 'Use comfortable walking'],
            ['walking', 'moderate_activity', 'Try moderate walking'],
            ['cycling', 'moderate_activity', 'Try moderate cycling'],
        ];

        foreach ($scenarios as [$movementInterest, $exerciseAbility, $expectedTitle]) {
            $user = User::factory()->create([
                'health_goal' => 'increase_physical_activity',
                'movement_interest' => $movementInterest,
                'exercise_ability' => $exerciseAbility,
            ]);
            $this->createPrediction($user);

            $this->actingAs($user)->get(route('recommendations.index'))
                ->assertOk()
                ->assertSee($expectedTitle)
                ->assertDontSee('Activity context:');

            $item = $user->recommendations()->firstOrFail()->items()->where('title', $expectedTitle)->firstOrFail();
            $this->assertStringContainsString('you selected '.User::MOVEMENT_INTERESTS[$movementInterest].' as your preferred activity', $item->explanation);
        }
    }

    public function test_assessment_and_risk_recommendations_keep_their_original_content_and_explanations(): void
    {
        $user = User::factory()->create([
            'health_goal' => 'maintain_general_health',
            'movement_interest' => 'swimming',
            'exercise_ability' => 'moderate_activity',
        ]);
        $this->createCdcPrediction($user, ['ActivityMinutes' => 90], 1);

        $this->actingAs($user)->get(route('recommendations.index'))->assertOk();

        $items = $user->recommendations()->firstOrFail()->items()->get()->keyBy('title');
        $assessmentRule = RecommendationRule::where('name', 'Gradually build regular weekly activity')->firstOrFail();
        $riskRule = RecommendationRule::where('name', 'Consider follow-up for this estimated result')->firstOrFail();

        $this->assertSame($assessmentRule->recommendation_text, $items[$assessmentRule->name]->recommendation_text);
        $this->assertStringContainsString('90 moderate-equivalent activity minutes', $items[$assessmentRule->name]->explanation);
        $this->assertStringNotContainsString('Activity context:', $items[$assessmentRule->name]->recommendation_text);
        $this->assertSame($riskRule->recommendation_text, $items[$riskRule->name]->recommendation_text);
        $this->assertStringContainsString("positive classification", $items[$riskRule->name]->explanation);
        $this->assertStringNotContainsString('activity-context note', $items[$riskRule->name]->explanation);
    }

    public function test_assessment_only_activity_result_is_not_misrepresented_as_preference_based(): void
    {
        $user = User::factory()->create([
            'health_goal' => 'maintain_general_health',
            'movement_interest' => 'swimming',
            'exercise_ability' => 'no_preference',
        ]);
        $this->createCdcPrediction($user, ['ActivityMinutes' => 90]);

        $this->actingAs($user)->get(route('recommendations.index'))->assertOk()->assertSee('Gradually build regular weekly activity');

        $items = $user->recommendations()->firstOrFail()->items()->where('category', 'physical_activity')->get();
        $this->assertCount(1, $items);
        $this->assertSame('Gradually build regular weekly activity', $items->first()->title);
        $this->assertStringNotContainsString('Activity context:', $items->first()->recommendation_text);
        $this->assertStringNotContainsString('activity-context note', $items->first()->explanation);
    }

    public function test_preference_change_generates_a_new_current_snapshot_instead_of_showing_stale_activity_guidance(): void
    {
        $user = User::factory()->create([
            'health_goal' => 'increase_physical_activity',
            'movement_interest' => 'walking',
            'exercise_ability' => 'moderate_activity',
        ]);
        $this->createCdcPrediction($user, ['ActivityMinutes' => 90]);

        $this->actingAs($user)->get(route('recommendations.index'))
            ->assertOk()->assertSee('Try moderate walking');
        $oldRecommendation = $user->recommendations()->firstOrFail();
        $this->assertSame('walking', $oldRecommendation->preferences_snapshot['movement_interest']);

        $user->update(['movement_interest' => 'swimming']);
        $this->actingAs($user)->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Try moderate everyday movement')
            ->assertDontSee('Try moderate walking')
            ->assertSee('Gradually build regular weekly activity');

        $this->assertDatabaseCount('recommendations', 2);
        $currentRecommendation = $user->recommendations()->where('input_fingerprint', '!=', $oldRecommendation->input_fingerprint)->firstOrFail();
        $this->assertSame('swimming', $currentRecommendation->preferences_snapshot['movement_interest']);
        $currentActivityItem = $currentRecommendation->items()->where('title', 'Try moderate everyday movement')->firstOrFail();
        $this->assertStringContainsString('self-reported as Moderate activity', $currentActivityItem->explanation);
        $this->assertStringContainsString('self-reported preference for Swimming', $currentActivityItem->explanation);
        $this->assertStringContainsString('Activity context: Swimming takes place in water', $currentActivityItem->recommendation_text);
    }

    public function test_activity_content_version_changes_regenerate_only_mapped_recommendations_and_preserve_history(): void
    {
        $user = User::factory()->create([
            'health_goal' => 'maintain_general_health',
            'movement_interest' => 'swimming',
            'exercise_ability' => 'moderate_activity',
        ]);
        $this->createPrediction($user);

        $this->actingAs($user)->get(route('recommendations.index'))->assertOk();
        $original = $user->recommendations()->firstOrFail();
        $originalText = $original->items()->where('title', 'Try moderate everyday movement')->value('recommendation_text');
        $this->assertStringContainsString('pool and open-water environments differ', $originalText);

        app()->instance(ActivityEducationContent::class, new ActivityEducationContent([
            'walking' => 'Walking content version two.',
            'cycling' => 'Cycling content version two.',
            'swimming' => 'Swimming content version two with water-specific context.',
            'dancing' => 'Dancing content version two.',
            'gardening' => 'Gardening content version two.',
        ]));

        $this->actingAs($user)->get(route('recommendations.index'))->assertOk()->assertSee('Swimming content version two with water-specific context');
        $this->assertDatabaseCount('recommendations', 2);

        $updated = $user->recommendations()->where('input_fingerprint', '!=', $original->input_fingerprint)->firstOrFail();
        $updatedItem = $updated->items()->where('title', 'Try moderate everyday movement')->firstOrFail();
        $this->assertStringContainsString('Swimming content version two', $updatedItem->recommendation_text);
        $this->assertNotSame($originalText, $updatedItem->recommendation_text);
        $this->assertStringContainsString('pool and open-water environments differ', $original->items()->where('title', 'Try moderate everyday movement')->value('recommendation_text'));

        $this->actingAs($user)->get(route('recommendations.index'))->assertOk();
        $this->assertDatabaseCount('recommendations', 2);
    }

    public function test_no_preference_fingerprint_does_not_change_when_activity_content_mapping_changes(): void
    {
        $user = User::factory()->create([
            'health_goal' => 'maintain_general_health',
            'movement_interest' => 'no_preference',
            'exercise_ability' => 'moderate_activity',
        ]);
        $this->createPrediction($user);

        $this->actingAs($user)->get(route('recommendations.index'))->assertOk();
        $firstFingerprint = $user->recommendations()->firstOrFail()->input_fingerprint;
        app()->instance(ActivityEducationContent::class, new ActivityEducationContent([
            'walking' => 'Changed walking content.',
            'cycling' => 'Changed cycling content.',
            'swimming' => 'Changed swimming content.',
            'dancing' => 'Changed dancing content.',
            'gardening' => 'Changed gardening content.',
        ]));

        $this->actingAs($user)->get(route('recommendations.index'))->assertOk();
        $this->assertDatabaseCount('recommendations', 1);
        $this->assertSame($firstFingerprint, $user->recommendations()->firstOrFail()->input_fingerprint);
    }

    public function test_positive_model_classification_still_respects_dietary_restrictions(): void
    {
        $unsafeRule = RecommendationRule::create([
            'name' => 'Unsafe positive-class gluten example',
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
            ->assertDontSee('Unsafe positive-class gluten example')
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
        $this->createCdcPrediction($user, [
            'ActivityMinutes' => 0,
        ]);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Start with small amounts of regular movement')
            ->assertSee('Use comfortable walking')
            ->assertDontSee('Keep activity gentle')
            ->assertDontSee('Build activity around your goal')
            ->assertDontSee('Choose movement that fits you');

        $titles = $this->recommendationTitles($user);
        $this->assertContains('Start with small amounts of regular movement', $titles);
        $this->assertContains('Use comfortable walking', $titles);
        $this->assertNotContains('Keep activity gentle', $titles);
        $this->assertNotContains('Build activity around your goal', $titles);
    }

    public function test_activity_ability_rule_remains_when_no_more_specific_preference_rule_matches(): void
    {
        $user = User::factory()->create([
            'exercise_ability' => 'light_activity_only',
        ]);
        $this->createPrediction($user, 0);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Keep activity gentle');

        $this->assertContains('Keep activity gentle', $this->recommendationTitles($user));
    }

    public function test_goal_rule_remains_when_no_more_specific_preference_rule_matches(): void
    {
        $user = User::factory()->create([
            'health_goal' => 'weight_management',
        ]);
        $this->createPrediction($user, 0);

        $this->actingAs($user)
            ->get(route('recommendations.index'))
            ->assertOk()
            ->assertSee('Build activity around your goal');

        $this->assertContains('Build activity around your goal', $this->recommendationTitles($user));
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
            ->assertSee('Choose varied vegan-friendly meals')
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
            ->assertSee('No preferences are set yet. Review My Preferences if you want to save choices for future recommendations.');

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

    public function test_cdc_prediction_is_preferred_over_legacy_prediction(): void
{
    $user = User::factory()->create();

    $this->createPrediction($user, 1);

    $cdcPrediction = $this->createCdcPrediction($user, [
        'ActivityMinutes' => 0,
    ]);

    $this->actingAs($user)
        ->get(route('recommendations.index'))
        ->assertOk();

    $recommendation = Recommendation::where('user_id', $user->id)
        ->latest('id')
        ->firstOrFail();

    $this->assertSame(
        $cdcPrediction->id,
        $recommendation->prediction_result_id
    );

    $this->assertSame(
        'cdc_random_forest',
        $recommendation->predictionResult->model_name
    );
}

public function test_feature_condition_matches_exact_activity_value(): void
{
    RecommendationRule::create([
        'name' => 'Start with small amounts of regular movement',
        'category' => 'physical_activity',
        'conditions' => [
            'feature_conditions' => [
                'ActivityMinutes' => [
                    'eq' => 0,
                ],
            ],
        ],
        'recommendation_text' => 'Begin with small amounts of regular movement that suit your current ability.',
        'priority' => 100,
        'is_active' => true,
    ]);

    $user = User::factory()->create();

    $this->createCdcPrediction($user, [
        'ActivityMinutes' => 0,
    ]);

    $this->actingAs($user)
        ->get(route('recommendations.index'))
        ->assertOk()
        ->assertSee('Start with small amounts of regular movement');
}

public function test_feature_condition_supports_numeric_range(): void
{
    RecommendationRule::create([
        'name' => 'Gradually build regular weekly activity',
        'category' => 'physical_activity',
        'conditions' => [
            'feature_conditions' => [
                'ActivityMinutes' => [
                    'gt' => 0,
                    'lt' => 150,
                ],
            ],
        ],
        'recommendation_text' => 'Gradually build your regular weekly physical activity.',
        'priority' => 100,
        'is_active' => true,
    ]);

    $matchingUser = User::factory()->create();
    $nonMatchingUser = User::factory()->create();

    $this->createCdcPrediction($matchingUser, [
        'ActivityMinutes' => 90,
    ]);

    $this->createCdcPrediction($nonMatchingUser, [
        'ActivityMinutes' => 180,
    ]);

    $this->actingAs($matchingUser)
        ->get(route('recommendations.index'))
        ->assertOk()
        ->assertSee('Gradually build regular weekly activity');

    $this->actingAs($nonMatchingUser)
        ->get(route('recommendations.index'))
        ->assertOk()
        ->assertDontSee('Gradually build regular weekly activity');
}

public function test_binary_lifestyle_feature_condition_matches_correctly(): void
{
    RecommendationRule::create([
        'name' => 'Support blood-pressure-aware lifestyle habits',
        'category' => 'general_wellbeing',
        'conditions' => [
            'feature_conditions' => [
                'HighBP' => [
                    'eq' => 1,
                ],
            ],
        ],
        'recommendation_text' => 'Support appropriate blood-pressure monitoring and preventive lifestyle habits.',
        'priority' => 100,
        'is_active' => true,
    ]);

    $highBpUser = User::factory()->create();
    $normalBpUser = User::factory()->create();

    $this->createCdcPrediction($highBpUser, [
        'HighBP' => 1,
    ]);

    $this->createCdcPrediction($normalBpUser, [
        'HighBP' => 0,
    ]);

    $this->actingAs($highBpUser)
        ->get(route('recommendations.index'))
        ->assertOk()
        ->assertSee('Support blood-pressure-aware lifestyle habits');

    $this->actingAs($normalBpUser)
        ->get(route('recommendations.index'))
        ->assertOk()
        ->assertDontSee('Support blood-pressure-aware lifestyle habits');
}

public function test_lifestyle_feature_is_explained_using_saved_snapshot_value(): void
{
    $user = User::factory()->create();

    $this->createCdcPrediction($user, [
        'ActivityMinutes' => 0,
    ]);

    $this->actingAs($user)
        ->get(route('recommendations.index'))
        ->assertOk()
        ->assertSee('Start with small amounts of regular movement')
        ->assertSee(
            'your saved assessment recorded 0 moderate-equivalent activity minutes for the week'
        );
}

public function test_missing_or_unsupported_feature_condition_fails_safely(): void
{
    RecommendationRule::create([
        'name' => 'Missing feature example',
        'category' => 'general_wellbeing',
        'conditions' => [
            'feature_conditions' => [
                'UnknownFeature' => [
                    'eq' => 1,
                ],
            ],
        ],
        'recommendation_text' => 'This recommendation should never appear.',
        'priority' => 100,
        'is_active' => true,
    ]);

    RecommendationRule::create([
        'name' => 'Unsupported operator example',
        'category' => 'general_wellbeing',
        'conditions' => [
            'feature_conditions' => [
                'ActivityMinutes' => [
                    'between' => 150,
                ],
            ],
        ],
        'recommendation_text' => 'This recommendation should also never appear.',
        'priority' => 100,
        'is_active' => true,
    ]);

    $user = User::factory()->create();

    $this->createCdcPrediction($user, [
        'ActivityMinutes' => 90,
    ]);

    $this->actingAs($user)
        ->get(route('recommendations.index'))
        ->assertOk()
        ->assertDontSee('Missing feature example')
        ->assertDontSee('Unsupported operator example');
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

    private function createCdcPrediction(
    User $user,
    array $featureOverrides = [],
    int $outcome = 0
): PredictionResult {
    $features = array_merge([
        'HighBP' => 0,
        'HighChol' => 0,
        'BMI' => 22,
        'Smoker' => 0,
        'ActivityMinutes' => 0,
        'FruitFrequency' => 1.43,
        'VegetableFrequency' => 1.72,
        'GenHlth' => 3,
        'Sex' => 0,
        'Age' => 2,
    ], $featureOverrides);

    $record = $user->healthRecords()->create([
        'assessment_date' => '2026-11-13 09:11:43',
        'measured_at' => '2026-11-13 09:11:43',
        'bmi' => $features['BMI'],
        'age' => 25,
        'assessment_type' => 'cdc',
    ]);

    return $user->predictionResults()->create([
        'health_record_id' => $record->id,
        'assessment_date' => '2026-11-13 09:11:43',
        'model_name' => 'cdc_random_forest',
        'model_version' => 'cdc-rf-lifestyle-prototype-v1.0.0',
        'predicted_outcome' => $outcome,
        'probability_of_outcome_1' => $outcome === 1 ? 0.60 : 0.10,
        'model_score' => $outcome === 1 ? 0.60 : 0.10,
        'classification_threshold' => 0.34274159778639,
        'feature_snapshot' => $features,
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
