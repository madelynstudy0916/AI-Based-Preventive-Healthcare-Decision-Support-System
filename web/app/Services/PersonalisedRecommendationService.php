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
    public function __construct(private readonly ModelSelection $modelSelection) {}

    public function generateFor(User $user): ?Recommendation
    {
        $prediction = $this->latestAuthorisedPrediction($user);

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
        $fingerprint = $this->inputFingerprint($prediction, $preferences, $rulesVersion);

        $existing = Recommendation::query()
            ->where('user_id', $user->id)
            ->where('prediction_result_id', $prediction->id)
            ->where('input_fingerprint', $fingerprint)
            ->with(['items.educationArticle', 'predictionResult.healthRecord'])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $matchingRules = $rules
            ->filter(fn (RecommendationRule $rule): bool => $this->matches($rule, $prediction, $preferences))
            ->pipe(fn (Collection $matchingRules): Collection => $this->suppressRedundantRules($matchingRules))
            ->values();

        return DB::transaction(function () use (
            $user,
            $prediction,
            $preferences,
            $rulesVersion,
            $fingerprint,
            $matchingRules,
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

                $recommendation->items()->create([
                    'recommendation_rule_id' => $rule->id,
                    'category' => $rule->category,
                    'title' => $rule->name,
                    'recommendation_text' => $rule->recommendation_text,
                    'explanation' => $this->explanation($rule, $prediction, $preferences),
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
        $selection = $this->modelSelection->results();
        $selectedModel = $selection['selection']['selected_model'] ?? null;

        if (! is_string($selectedModel)) {
            return null;
        }

        return $user->predictionResults()
            ->where('model_name', $selectedModel)
            ->whereHas('healthRecord', function (Builder $query) use ($user): void {
                $query->where('user_id', $user->id);
            })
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
    private function inputFingerprint(PredictionResult $prediction, array $preferences, string $rulesVersion): string
    {
        return hash('sha256', $this->encode([
            'prediction_result_id' => $prediction->id,
            'prediction_updated_at' => $prediction->updated_at?->getTimestamp(),
            'preferences' => $preferences,
            'rules_version' => $rulesVersion,
        ]));
    }

    /**
     * @param  array<string, mixed>  $preferences
     */
    private function matches(RecommendationRule $rule, PredictionResult $prediction, array $preferences): bool
    {
        $conditions = $rule->conditions ?? [];
        $actual = [
            'predicted_outcome' => $prediction->predicted_outcome,
            'health_goal' => $preferences['health_goal'],
            'food_pattern' => $preferences['food_pattern'],
            'movement_interest' => $preferences['movement_interest'],
            'exercise_ability' => $preferences['exercise_ability'],
        ];

        foreach (['predicted_outcome', 'health_goal', 'food_pattern', 'movement_interest', 'exercise_ability'] as $key) {
            if (array_key_exists($key, $conditions) && ! $this->matchesValue($actual[$key], $conditions[$key])) {
                return false;
            }
        }

        $restrictions = $preferences['dietary_restrictions'];
        if (array_key_exists('dietary_restrictions_includes', $conditions)
            && empty(array_intersect($restrictions, (array) $conditions['dietary_restrictions_includes']))) {
            return false;
        }

        if (array_key_exists('dietary_restrictions_excludes', $conditions)
            && ! empty(array_intersect($restrictions, (array) $conditions['dietary_restrictions_excludes']))) {
            return false;
        }

        return true;
    }

    private function matchesValue(mixed $actual, mixed $expected): bool
    {
        return in_array($actual, is_array($expected) ? $expected : [$expected], true);
    }

    /**
     * Remove a broad category fallback when a more specific rule in that same
     * category already matched. Distinct specific rules remain available.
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

        return $rules->reject(function (RecommendationRule $rule) use ($categoriesWithSpecificRules): bool {
            return $this->ruleSpecificity($rule) === 0
                && $categoriesWithSpecificRules->contains($rule->category);
        });
    }

    private function ruleSpecificity(RecommendationRule $rule): int
    {
        return count($rule->conditions ?? []);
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
                ? 'your saved assessment contains the existing higher estimated-likelihood outcome'
                : 'your saved assessment contains the existing lower estimated-likelihood outcome';
        }

        $goal = User::HEALTH_GOALS[$preferences['health_goal']] ?? 'No preference';
        if ($preferences['health_goal'] !== 'no_preference') {
            $reasons[] = "your selected goal is {$goal}";
        }

        if ($rule->category === 'nutrition' && $preferences['food_pattern'] !== 'no_preference') {
            $foodPattern = User::FOOD_PATTERNS[$preferences['food_pattern']] ?? 'No preference';
            $reasons[] = "you indicated a {$foodPattern} food preference";
        }

        if ($rule->category === 'physical_activity') {
            if ($preferences['movement_interest'] !== 'no_preference') {
                $movement = User::MOVEMENT_INTERESTS[$preferences['movement_interest']] ?? 'No preference';
                $reasons[] = "you selected {$movement} as your preferred activity";
            }

            if ($preferences['exercise_ability'] !== 'no_preference') {
                $ability = User::EXERCISE_ABILITIES[$preferences['exercise_ability']] ?? 'No preference';
                $reasons[] = "your exercise ability is self-reported as {$ability}";
            }
        }

        if ($preferences['dietary_restrictions'] !== ['none'] && $rule->category === 'nutrition') {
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
