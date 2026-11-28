<?php

namespace App\Services;

use App\Models\PredictionResult;
use App\Models\Recommendation;
use App\Models\RecommendationRule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use JsonException;

class PersonalisedRecommendationService
{
    public function __construct(private readonly ActivityEducationContent $activityEducationContent) {}

    public function generateFor(User $user, ?PredictionResult $prediction = null): ?Recommendation
    {
        $prediction ??= $this->latestAuthorisedPrediction($user);

        if ($prediction === null) {
            return null;
        }

        $preferences = $this->preferenceSnapshot($user);
        $rules = RecommendationRule::query()
            ->with('educationArticle')
            ->where('is_active', true)
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();
        $rulesVersion = $this->rulesVersion($rules);
        $matchingRules = $rules
            ->filter(fn (RecommendationRule $rule): bool => $this->matches($rule, $prediction, $preferences))
            ->pipe(fn (Collection $matchingRules): Collection => $this->suppressRedundantRules($matchingRules))
            ->values();
        $activityContext = $this->activityContextFor($matchingRules, $preferences);
        $fingerprint = $this->inputFingerprint(
            $prediction,
            $preferences,
            $rulesVersion,
            $activityContext['fingerprint'] ?? null,
        );

        $existing = Recommendation::query()
            ->where('user_id', $user->id)
            ->where('prediction_result_id', $prediction->id)
            ->where('input_fingerprint', $fingerprint)
            ->with(['items.educationArticle', 'predictionResult.healthRecord'])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use (
            $user,
            $prediction,
            $preferences,
            $rulesVersion,
            $fingerprint,
            $matchingRules,
            $activityContext,
        ): Recommendation {
            $recommendation = Recommendation::create([
                'user_id' => $user->id,
                'prediction_result_id' => $prediction->id,
                'generated_at' => now(),
                'preferences_snapshot' => $preferences,
                'rules_version' => $rulesVersion,
                'input_fingerprint' => $fingerprint,
            ]);

            foreach ($matchingRules as $sortOrder => $rule) {
                $articleId = $rule->educationArticle?->isPublished()
                    ? $rule->education_article_id
                    : null;
                $recommendationText = $rule->recommendation_text;
                $explanation = $this->explanation($rule, $prediction, $preferences);

                if ($activityContext !== null && $activityContext['rule_id'] === $rule->id) {
                    $recommendationText = rtrim($recommendationText)
                        .' Activity context: '.$activityContext['content'];
                    // Render the matched-rule reason and preference note as distinct
                    // paragraphs in the existing pre-line explanation UI.
                    $explanation .= "\n\n".$activityContext['explanation'];
                }

                $recommendation->items()->create([
                    'recommendation_rule_id' => $rule->id,
                    'category' => $rule->category,
                    'title' => $rule->name,
                    'recommendation_text' => $recommendationText,
                    'explanation' => $explanation,
                    'education_article_id' => $articleId,
                    'sort_order' => $sortOrder,
                ]);
            }

            return $recommendation->load(['items.educationArticle', 'predictionResult.healthRecord']);
        });
    }

    /**
     * @return array{health_goal: string, food_pattern: string, dietary_restrictions: list<string>, dietary_restriction_other: ?string, movement_interest: string, exercise_ability: string}
     */
    public function preferenceSnapshot(User $user): array
    {
        $restrictions = $user->dietary_restrictions;
        $restrictions = is_array($restrictions) ? array_values(array_unique($restrictions)) : ['none'];
        $restrictions = array_values(array_filter(
            $restrictions,
            static fn (mixed $value): bool => is_string($value)
                && array_key_exists($value, User::DIETARY_RESTRICTIONS),
        ));
        $restrictions = $restrictions === [] ? ['none'] : $restrictions;
        if (count($restrictions) > 1) {
            $restrictions = array_values(array_diff($restrictions, ['none']));
        }
        sort($restrictions);

        return [
            'health_goal' => $user->health_goal ?: 'no_preference',
            'food_pattern' => $user->food_pattern ?: 'no_preference',
            'dietary_restrictions' => $restrictions,
            'dietary_restriction_other' => in_array('other', $restrictions, true)
                ? $user->dietary_restriction_other
                : null,
            'movement_interest' => $user->movement_interest ?: 'no_preference',
            'exercise_ability' => $user->exercise_ability ?: 'no_preference',
        ];
    }

private function latestAuthorisedPrediction(User $user): ?PredictionResult
{
    $cdcPrediction = $user->predictionResults()
        ->where('model_name', 'cdc_random_forest')
        ->with('healthRecord')
        ->latest('assessment_date')
        ->latest('id')
        ->first();

    if ($cdcPrediction !== null) {
        return $cdcPrediction;
    }

    return $user->predictionResults()
        ->where('model_name', 'logistic_regression')
        ->with('healthRecord')
        ->latest('assessment_date')
        ->latest('id')
        ->first();
}

    /**
     * @param  Collection<int, RecommendationRule>  $rules
     */
    private function rulesVersion(Collection $rules): string
    {
        $versionData = $rules->map(fn (RecommendationRule $rule): array => [
            'id' => $rule->id,
            'name' => $rule->name,
            'category' => $rule->category,
            'conditions' => $rule->conditions,
            'recommendation_text' => $rule->recommendation_text,
            'priority' => $rule->priority,
            'active' => $rule->is_active,
            'education_article_id' => $rule->education_article_id,
        ])->values()->all();

        return hash('sha256', $this->encode($versionData));
    }

    /**
     * @param  array<string, mixed>  $preferences
     */
    private function inputFingerprint(
        PredictionResult $prediction,
        array $preferences,
        string $rulesVersion,
        ?string $activityContentVersion = null,
    ): string
    {
        $fingerprintData = [
            'prediction_result_id' => $prediction->id,
            'prediction_updated_at' => $prediction->updated_at?->getTimestamp(),
            'preferences' => $preferences,
            'rules_version' => $rulesVersion,
        ];

        if ($activityContentVersion !== null) {
            $fingerprintData['activity_content_version'] = $activityContentVersion;
        }

        return hash('sha256', $this->encode($fingerprintData));
    }

    /**
     * Add one activity-specific educational note to an existing, non-assessment
     * physical-activity item. Rules and their suppression remain unchanged.
     *
     * @param  Collection<int, RecommendationRule>  $matchingRules
     * @param  array<string, mixed>  $preferences
     * @return array{rule_id: int, content: string, explanation: string, fingerprint: string}|null
     */
    private function activityContextFor(Collection $matchingRules, array $preferences): ?array
    {
        $movementInterest = $preferences['movement_interest'];
        $content = $this->activityEducationContent->forPreference($movementInterest);
        $activityLabel = User::MOVEMENT_INTERESTS[$movementInterest] ?? null;

        if ($content === null || $activityLabel === null) {
            return null;
        }

        $hasSpecificActivityRule = $matchingRules->contains(function (RecommendationRule $rule) use ($movementInterest): bool {
            $conditions = $rule->conditions ?? [];
            $expected = $conditions['movement_interest'] ?? null;

            return $rule->category === 'physical_activity'
                && $expected !== null
                && in_array($movementInterest, is_array($expected) ? $expected : [$expected], true);
        });

        if ($hasSpecificActivityRule) {
            return null;
        }

        // The collection retains the deterministic priority/id ordering established above.
        $targetRule = $matchingRules->first(function (RecommendationRule $rule): bool {
            $conditions = $rule->conditions ?? [];

            return $rule->category === 'physical_activity'
                && ! array_key_exists('feature_conditions', $conditions);
        });

        // Assessment-only results remain byte-for-byte as their matched rules define them.
        if ($targetRule === null) {
            return null;
        }

        $explanation = "An accompanying general-education activity note was tailored to your self-reported preference for {$activityLabel}. This preference does not establish medical suitability.";

        return [
            'rule_id' => $targetRule->id,
            'content' => $content,
            'explanation' => $explanation,
            'fingerprint' => $this->activityEducationContent->fingerprintFor($movementInterest, $content, $explanation),
        ];
    }

    /**
     * @param  array<string, mixed>  $preferences
     */
private function matches(
    RecommendationRule $rule,
    PredictionResult $prediction,
    array $preferences
): bool {
    $conditions = $rule->conditions ?? [];

    $actual = [
        'predicted_outcome' => $prediction->predicted_outcome,
        'health_goal' => $preferences['health_goal'],
        'food_pattern' => $preferences['food_pattern'],
        'movement_interest' => $preferences['movement_interest'],
        'exercise_ability' => $preferences['exercise_ability'],
    ];

    foreach (
        [
            'predicted_outcome',
            'health_goal',
            'food_pattern',
            'movement_interest',
            'exercise_ability',
        ] as $key
    ) {
        if (
            array_key_exists($key, $conditions)
            && ! $this->matchesValue($actual[$key], $conditions[$key])
        ) {
            return false;
        }
    }

    $restrictions = $preferences['dietary_restrictions'];

    if (
        array_key_exists('dietary_restrictions_includes', $conditions)
        && empty(array_intersect(
            $restrictions,
            (array) $conditions['dietary_restrictions_includes']
        ))
    ) {
        return false;
    }

    if (
        array_key_exists('dietary_restrictions_excludes', $conditions)
        && ! empty(array_intersect(
            $restrictions,
            (array) $conditions['dietary_restrictions_excludes']
        ))
    ) {
        return false;
    }

    if (array_key_exists('feature_conditions', $conditions)) {
        if (! $this->matchesFeatureConditions(
            $prediction,
            $conditions['feature_conditions']
        )) {
            return false;
        }
    }

    return true;
}

    private function matchesValue(mixed $actual, mixed $expected): bool
    {
        return in_array($actual, is_array($expected) ? $expected : [$expected], true);
    }

    private function matchesFeatureConditions(
    PredictionResult $prediction,
    mixed $featureConditions
): bool {
    if (! is_array($featureConditions)) {
        return false;
    }

    $features = $prediction->feature_snapshot;

    if (! is_array($features)) {
        return false;
    }

    foreach ($featureConditions as $feature => $operators) {
        if (
            ! is_string($feature)
            || ! array_key_exists($feature, $features)
            || ! is_array($operators)
        ) {
            return false;
        }

        $actual = $features[$feature];

        foreach ($operators as $operator => $expected) {
            if (! $this->compareFeatureValue(
                $actual,
                (string) $operator,
                $expected
            )) {
                return false;
            }
        }
    }

    return true;
}

private function compareFeatureValue(
    mixed $actual,
    string $operator,
    mixed $expected
): bool {
    if ($operator === 'eq') {
        if (is_numeric($actual) && is_numeric($expected)) {
            return (float) $actual === (float) $expected;
        }

        return $actual === $expected;
    }

    if (! is_numeric($actual) || ! is_numeric($expected)) {
        return false;
    }

    $actual = (float) $actual;
    $expected = (float) $expected;

    return match ($operator) {
        'lt' => $actual < $expected,
        'lte' => $actual <= $expected,
        'gt' => $actual > $expected,
        'gte' => $actual >= $expected,
        default => false,
    };
}

    /**
     * Remove broad fallbacks and preference rules covered by a more specific
     * matched preference rule in the same category.
     *
     * @param  Collection<int, RecommendationRule>  $rules
     * @return Collection<int, RecommendationRule>
     */
    private function suppressRedundantRules(Collection $rules): Collection
    {
        $categoriesWithSpecificRules = $rules
            ->filter(fn (RecommendationRule $rule): bool => $this->ruleSpecificity($rule) > 0)
            ->pluck('category')
            ->unique();

        return $rules->reject(function (RecommendationRule $rule) use ($categoriesWithSpecificRules, $rules): bool {
            if (
                $this->ruleSpecificity($rule) === 0
                && $categoriesWithSpecificRules->contains($rule->category)
            ) {
                return true;
            }

            foreach ($rules as $candidate) {
                if ($candidate->id !== $rule->id && $this->preferenceRuleDominates($candidate, $rule)) {
                    return true;
                }
            }

            return false;
        });
    }

    private function ruleSpecificity(RecommendationRule $rule): int
    {
        return count($rule->conditions ?? []);
    }

    private function preferenceRuleDominates(RecommendationRule $candidate, RecommendationRule $rule): bool
    {
        if (
            $candidate->category !== $rule->category
            || (int) $candidate->priority < (int) $rule->priority
        ) {
            return false;
        }

        $candidateConditions = $this->preferenceOnlyConditions($candidate);
        $conditions = $this->preferenceOnlyConditions($rule);

        if ($candidateConditions === null || $conditions === null) {
            return false;
        }

        $strictlyMoreSpecific = count($candidateConditions) > count($conditions);

        foreach ($conditions as $key => $values) {
            if (! array_key_exists($key, $candidateConditions)) {
                return false;
            }

            $candidateValues = $candidateConditions[$key];
            foreach ($candidateValues as $value) {
                if (! in_array($value, $values, true)) {
                    return false;
                }
            }

            if (count($candidateValues) < count($values)) {
                $strictlyMoreSpecific = true;
            }
        }

        return $strictlyMoreSpecific;
    }

    /**
     * @return array<string, list<int|float|string|bool>>|null
     */
    private function preferenceOnlyConditions(RecommendationRule $rule): ?array
    {
        $conditions = $rule->conditions ?? [];
        $preferenceKeys = [
            'health_goal',
            'food_pattern',
            'movement_interest',
            'exercise_ability',
        ];

        if (
            $conditions === []
            || array_diff(array_keys($conditions), $preferenceKeys) !== []
        ) {
            return null;
        }

        $normalized = [];
        foreach ($conditions as $key => $allowedValues) {
            $allowedValues = is_array($allowedValues) ? $allowedValues : [$allowedValues];

            if ($allowedValues === []) {
                return null;
            }

            foreach ($allowedValues as $value) {
                if (! is_scalar($value)) {
                    return null;
                }
            }

            $normalized[$key] = array_values(array_unique($allowedValues, SORT_REGULAR));
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $preferences
     */
    private function explanation(RecommendationRule $rule, PredictionResult $prediction, array $preferences): string
    {
        $reasons = [];
        $conditions = $rule->conditions ?? [];

        if (array_key_exists('predicted_outcome', $conditions)) {
            $reasons[] = $prediction->predicted_outcome === 1
                ? "your saved assessment has the model's positive classification"
                : "your saved assessment has the model's negative classification";
        }

        if (array_key_exists('feature_conditions', $conditions)) {
    foreach (
        $this->featureExplanationReasons(
            $prediction,
            $conditions['feature_conditions']
        ) as $reason
    ) {
        $reasons[] = $reason;
    }
}

        $goal = User::HEALTH_GOALS[$preferences['health_goal']] ?? 'No preference';
        if (array_key_exists('health_goal', $conditions) && $preferences['health_goal'] !== 'no_preference') {
            $reasons[] = "your selected goal is {$goal}";
        }

        if (array_key_exists('food_pattern', $conditions) && $preferences['food_pattern'] !== 'no_preference') {
            $foodPattern = User::FOOD_PATTERNS[$preferences['food_pattern']] ?? 'No preference';
            $reasons[] = "you indicated a {$foodPattern} food preference";
        }

        if (array_key_exists('movement_interest', $conditions) && $preferences['movement_interest'] !== 'no_preference') {
            $movement = User::MOVEMENT_INTERESTS[$preferences['movement_interest']] ?? 'No preference';
            $reasons[] = "you selected {$movement} as your preferred activity";
        }

        if (array_key_exists('exercise_ability', $conditions) && $preferences['exercise_ability'] !== 'no_preference') {
            $ability = User::EXERCISE_ABILITIES[$preferences['exercise_ability']] ?? 'No preference';
            $reasons[] = "your exercise ability is self-reported as {$ability}";
        }

        $usesDietaryRestrictions = array_key_exists('dietary_restrictions_includes', $conditions)
            || array_key_exists('dietary_restrictions_excludes', $conditions);
        if ($usesDietaryRestrictions && $preferences['dietary_restrictions'] !== ['none']) {
            $reasons[] = 'the guidance was checked against your self-reported dietary restrictions';

            if (in_array('other', $preferences['dietary_restrictions'], true)) {
                $reasons[] = 'any additional restriction detail is a self-reported dietary preference/restriction, not medically verified information';
            }
        }

        if ($reasons === []) {
            $reasons[] = 'it is general preventive guidance available for your saved preferences';
        }

        return 'This suggestion was selected because '.implode(' and ', $reasons).'.';
    }

    /**
 * @return list<string>
 */
private function featureExplanationReasons(
    PredictionResult $prediction,
    mixed $featureConditions
): array {
    if (! is_array($featureConditions)) {
        return [];
    }

    $features = $prediction->feature_snapshot;

    if (! is_array($features)) {
        return [];
    }

    $reasons = [];

    foreach ($featureConditions as $feature => $operators) {
        if (
            ! is_string($feature)
            || ! array_key_exists($feature, $features)
        ) {
            continue;
        }

        $value = $features[$feature];

        switch ($feature) {
            case 'ActivityMinutes':
                if (is_numeric($value)) {
                    $minutes = $this->formatFeatureNumber($value);

                    $reasons[] = "your saved assessment recorded {$minutes} moderate-equivalent activity minutes for the week";
                }
                break;

            case 'FruitFrequency':
                if (is_numeric($value)) {
                    $frequency = $this->formatFeatureNumber($value);

                    $reasons[] = "your saved assessment recorded a fruit-related intake frequency of {$frequency} times per day";
                }
                break;

            case 'VegetableFrequency':
                if (is_numeric($value)) {
                    $frequency = $this->formatFeatureNumber($value);

                    $reasons[] = "your saved assessment recorded a vegetable intake frequency of {$frequency} times per day";
                }
                break;

            case 'HighBP':
                if ((int) $value === 1) {
                    $reasons[] = 'your saved assessment recorded a high-blood-pressure status';
                }
                break;

            case 'HighChol':
                if ((int) $value === 1) {
                    $reasons[] = 'your saved assessment recorded a high-cholesterol status';
                }
                break;
        }
    }

    return $reasons;
}

private function formatFeatureNumber(mixed $value): string
{
    $formatted = number_format((float) $value, 2, '.', '');

    return rtrim(rtrim($formatted, '0'), '.');
}

    /**
     * @param  mixed  $value
     */
    private function encode($value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new \RuntimeException('Recommendation input could not be fingerprinted.', 0, $exception);
        }
    }
}
