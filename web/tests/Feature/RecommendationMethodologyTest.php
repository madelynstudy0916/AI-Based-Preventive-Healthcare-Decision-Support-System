<?php

namespace Tests\Feature;

use App\Models\Recommendation;
use App\Models\PredictionResult;
use App\Models\RecommendationRule;
use App\Models\User;
use App\Services\RecommendationRuleDemonstration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecommendationMethodologyTest extends TestCase
{
    use RefreshDatabase;

    public function test_methodology_page_is_restricted_to_verified_active_admins(): void
    {
        $url = route('research.recommendation-methodology');
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'email_verified_at' => null]))
            ->get($url)->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => false]))
            ->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get($url)->assertOk()->assertSee('Personalised Recommendation Methodology')
            ->assertSee('carepulse-authenticated', false)
            ->assertDontSee('methodology-breadcrumb', false)
            ->assertSee('<header class="cp-header">', false);
    }

    public function test_methodology_outer_article_keeps_the_page_background_transparent(): void
    {
        $styles = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString(
            '.carepulse-authenticated .recommendation-methodology { background: transparent !important; }',
            $styles,
        );
    }

    public function test_page_reads_live_active_rules_and_never_creates_recommendations(): void
    {
        $active = RecommendationRule::create([
            'name' => 'Active synthetic rule', 'category' => 'physical_activity',
            'conditions' => ['feature_conditions' => ['ActivityMinutes' => ['gt' => 0]]],
            'recommendation_text' => 'Synthetic guidance.', 'priority' => 12, 'is_active' => true,
        ]);
        RecommendationRule::create([
            'name' => 'Inactive private rule', 'category' => 'nutrition', 'conditions' => [],
            'recommendation_text' => 'Not shown.', 'priority' => 99, 'is_active' => false,
        ]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('research.recommendation-methodology'))
            ->assertOk()->assertSee('Active synthetic rule')->assertSee('R'.$active->id)
            ->assertDontSee('Inactive private rule')->assertSee('Active recommendation rules');

        $this->assertDatabaseCount('recommendations', 0);
        $this->assertDatabaseCount('recommendation_items', 0);
    }

    public function test_page_explains_prediction_guidance_and_article_discovery_as_separate_components(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('research.recommendation-methodology'))
            ->assertOk()
            ->assertSee('Three separate components:')
            ->assertSee('diabetes prediction uses an authorised Random Forest result when available, with logistic regression as fallback')
            ->assertSee('personalised preventive guidance applies predefined rules')
            ->assertSee('Independent educational content discovery')
            ->assertSee('Educational articles are selected through a separate preference-based discovery mechanism using saved user preferences and article metadata.')
            ->assertDontSee('Rule-linked education articles')
            ->assertDontSee('Education article linking is pending')
            ->assertDontSee('Possible extension for educational articles');
    }

    public function test_evidence_section_uses_professional_system_language_and_preserves_limitations(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('research.recommendation-methodology'))
            ->assertOk()
            ->assertSee('Recommendation Reliability and Scope')
            ->assertSee('CarePulse uses predefined rules to provide consistent and explainable preventive health guidance. Recommendations support health awareness and informed lifestyle decisions without replacing professional medical advice.')
            ->assertSee('Clinical content is not validated here')
            ->assertSee('Independent educational content discovery')
            ->assertSee('No recommendation accuracy percentage')
            ->assertSee('Frequently Asked Questions')
            ->assertSee('How is the recommendation logic verified?')
            ->assertSee('Software-level verification checks whether the implementation returns expected rule matches and selections for defined conditions and synthetic inputs, including boundary values and suppression behaviour.')
            ->assertSee('These checks verify implementation consistency; they do not establish clinical validity, safety or effectiveness.')
            ->assertSee('System Notice.')
            ->assertSee('The interactive rule explorer uses synthetic health profiles to demonstrate recommendation logic without accessing personal health records or modifying stored data. It is intended for informational purposes and does not provide medical diagnosis or treatment.')
            ->assertDontSee('Questions a tutor may ask')
            ->assertDontSee('Presentation disclaimer')
            ->assertDontSee('supplied service implementation')
            ->assertDontSee('Tutor-facing');
    }

    public function test_synthetic_demo_matches_boolean_numeric_allowed_values_and_restriction_rules(): void
    {
        $rule = RecommendationRule::create([
            'name' => 'Composite match', 'category' => 'nutrition',
            'conditions' => [
                'predicted_outcome' => [0, 1],
                'food_pattern' => ['vegan', 'vegetarian'],
                'dietary_restrictions_includes' => ['gluten_free', 'lactose_free'],
                'dietary_restrictions_excludes' => ['nut_avoidance'],
                'feature_conditions' => ['ActivityMinutes' => ['gt' => 0, 'lt' => 150]],
            ],
            'recommendation_text' => 'Composite guidance.', 'priority' => 25, 'is_active' => true,
        ]);
        $rules = RecommendationRule::whereKey($rule->id)->get();
        $evaluator = app(RecommendationRuleDemonstration::class);
        $inputs = $this->syntheticInputs(['food_pattern' => 'vegan', 'dietary_restrictions' => ['gluten_free'], 'features' => ['ActivityMinutes' => 90]]);

        $this->assertSame([$rule->id], $evaluator->evaluate($rules, $inputs)['matchedIds']);
        $inputs['dietary_restrictions'] = ['nut_avoidance'];
        $this->assertSame([], $evaluator->evaluate($rules, $inputs)['matchedIds']);
        $inputs['dietary_restrictions'] = ['gluten_free'];
        $inputs['features']['ActivityMinutes'] = 150;
        $this->assertSame([], $evaluator->evaluate($rules, $inputs)['matchedIds']);
    }

    public function test_numeric_boundaries_match_zero_range_and_150_exactly(): void
    {
        $zero = $this->makeRule('Zero', ['feature_conditions' => ['ActivityMinutes' => ['eq' => 0]]], 60);
        $range = $this->makeRule('Range', ['feature_conditions' => ['ActivityMinutes' => ['gt' => 0, 'lt' => 150]]], 55);
        $minimum = $this->makeRule('Minimum', ['feature_conditions' => ['ActivityMinutes' => ['gte' => 150]]], 45);
        $rules = RecommendationRule::whereKey([$zero->id, $range->id, $minimum->id])->orderByDesc('priority')->orderBy('id')->get();
        $evaluator = app(RecommendationRuleDemonstration::class);

        foreach ([[0, [$zero->id]], [90, [$range->id]], [150, [$minimum->id]]] as [$minutes, $expected]) {
            $inputs = $this->syntheticInputs(['features' => ['ActivityMinutes' => $minutes]]);
            $result = $evaluator->evaluate($rules, $inputs);
            $this->assertSame($expected, $result['matchedIds']);
            $this->assertSame($expected, $result['selected']->pluck('id')->all());
        }
    }

    public function test_activity_walkthrough_uses_the_live_rule_and_shows_all_requested_boundaries(): void
    {
        $rule = $this->makeRule('Activity range', [
            'feature_conditions' => ['ActivityMinutes' => ['gt' => 0, 'lt' => 150]],
        ], 55);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('research.recommendation-methodology', ['features' => ['ActivityMinutes' => 90]]))
            ->assertOk()->assertSee('90 &gt; 0', false)->assertSee('TRUE')
            ->assertSee('150 &lt; 150', false)->assertSee('190 &gt; 0', false)->assertSee('NO MATCH')
            ->assertSee('R'.$rule->id);
    }

    public function test_rule_counts_include_live_empty_condition_fallback_count(): void
    {
        $fallback = $this->makeRule('Broad fallback', [], 10);
        $this->makeRule('Conditioned rule', ['health_goal' => 'weight_management'], 20);
        RecommendationRule::create([
            'name' => 'Inactive fallback', 'category' => 'nutrition', 'conditions' => [],
            'recommendation_text' => 'Inactive.', 'priority' => 99, 'is_active' => false,
        ]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('research.recommendation-methodology'))
            ->assertOk()->assertSee('General fallback rules')
            ->assertViewHas('counts', fn (array $counts): bool => $counts['total'] === 3
                && $counts['active'] === 2 && $counts['inactive'] === 1 && $counts['fallback'] === 1);
        $this->assertDatabaseHas('recommendation_rules', ['id' => $fallback->id, 'is_active' => true]);
    }

    public function test_priority_order_suppression_fallback_and_missing_feature_handling(): void
    {
        $fallback = $this->makeRule('Broad fallback', [], 10);
        $specific = $this->makeRule('Specific', ['health_goal' => 'increase_physical_activity'], 40);
        $missing = $this->makeRule('Missing feature', ['feature_conditions' => ['AbsentFeature' => ['eq' => 1]]], 100);
        $moreSpecific = $this->makeRule('More specific', ['health_goal' => 'increase_physical_activity', 'movement_interest' => 'walking'], 50);
        $rules = RecommendationRule::whereKey([$fallback->id, $specific->id, $missing->id, $moreSpecific->id])->orderByDesc('priority')->orderBy('id')->get();
        $inputs = $this->syntheticInputs([
            'health_goal' => 'increase_physical_activity', 'movement_interest' => 'walking',
        ]);
        $result = app(RecommendationRuleDemonstration::class)->evaluate($rules, $inputs);

        $this->assertSame([$moreSpecific->id, $specific->id, $fallback->id], $result['matchedIds']);
        $this->assertSame([$moreSpecific->id], $result['selected']->pluck('id')->all());
        $this->assertCount(2, $result['suppressed']);
        $this->assertStringContainsString('more specific', $result['suppressed']->firstWhere('rule.id', $specific->id)['reason']);
        $this->assertFalse($result['matches']->contains('id', $missing->id));
    }

    public function test_page_evaluates_only_synthetic_values_from_the_query(): void
    {
        $zero = $this->makeRule('Zero activity demonstration', ['feature_conditions' => ['ActivityMinutes' => ['eq' => 0]]], 60);
        $outcome = $this->makeRule('Class one demonstration', ['predicted_outcome' => 1], 50);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('research.recommendation-methodology', [
                'predicted_outcome' => 1, 'features' => ['ActivityMinutes' => 0],
            ]))
            ->assertOk()->assertSee('Zero activity demonstration')->assertSee('Class one demonstration')->assertSee('Selected');
        $this->assertDatabaseCount('recommendations', 0);
        $this->assertDatabaseHas('recommendation_rules', ['id' => $zero->id, 'is_active' => true]);
        $this->assertDatabaseHas('recommendation_rules', ['id' => $outcome->id, 'is_active' => true]);
    }

    public function test_demo_selection_matches_the_established_service_for_equivalent_inputs(): void
    {
        $fallback = $this->makeRule('General fallback', [], 10);
        $goal = $this->makeRule('Goal rule', ['health_goal' => 'increase_physical_activity'], 20);
        $specific = $this->makeRule('Goal and movement rule', [
            'health_goal' => 'increase_physical_activity', 'movement_interest' => 'walking',
        ], 30);
        $rules = RecommendationRule::query()->whereIn('id', [$fallback->id, $goal->id, $specific->id])
            ->orderByDesc('priority')->orderBy('id')->get();
        $inputs = $this->syntheticInputs([
            'health_goal' => 'increase_physical_activity', 'movement_interest' => 'walking',
        ]);
        $demoIds = app(RecommendationRuleDemonstration::class)->evaluate($rules, $inputs)['selected']->pluck('id')->all();

        $user = User::factory()->create([
            'health_goal' => 'increase_physical_activity', 'movement_interest' => 'walking',
            'dietary_restrictions' => ['none'],
        ]);
        $record = $user->healthRecords()->create([
            'assessment_date' => '2026-11-18 10:00:00', 'measured_at' => '2026-11-18 10:00:00',
            'pregnancies' => 0, 'glucose' => 100, 'blood_pressure' => 70, 'skin_thickness' => 20,
            'insulin' => 80, 'bmi' => 24, 'diabetes_pedigree_function' => 0.4, 'age' => 30,
        ]);
        $prediction = $user->predictionResults()->create([
            'health_record_id' => $record->id, 'assessment_date' => '2026-11-18 10:00:00',
            'model_name' => 'logistic_regression', 'model_version' => 'methodology-parity-test',
            'predicted_outcome' => 0, 'probability_of_outcome_1' => 0.2,
            'feature_snapshot' => ['ActivityMinutes' => 90],
        ]);
        $serviceIds = app(\App\Services\PersonalisedRecommendationService::class)
            ->generateFor($user)->items->pluck('recommendation_rule_id')->all();

        $this->assertSame([$specific->id], $demoIds);
        $this->assertSame($demoIds, $serviceIds);
        $this->assertSame($prediction->id, Recommendation::firstOrFail()->prediction_result_id);
    }

    private function makeRule(string $name, array $conditions, int $priority): RecommendationRule
    {
        return RecommendationRule::create([
            'name' => $name, 'category' => 'physical_activity', 'conditions' => $conditions,
            'recommendation_text' => 'Synthetic demonstration text.', 'priority' => $priority, 'is_active' => true,
        ]);
    }

    private function syntheticInputs(array $overrides = []): array
    {
        return array_replace_recursive([
            'predicted_outcome' => 0, 'health_goal' => 'no_preference', 'food_pattern' => 'no_preference',
            'movement_interest' => 'no_preference', 'exercise_ability' => 'no_preference',
            'dietary_restrictions' => ['none'], 'features' => ['ActivityMinutes' => 90],
        ], $overrides);
    }
}
