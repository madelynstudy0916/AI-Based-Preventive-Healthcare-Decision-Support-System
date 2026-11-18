<?php

namespace App\Services;

use App\Models\RecommendationRule;
use Illuminate\Support\Collection;

/** Read-only evaluator for tutor-supplied synthetic inputs. */
class RecommendationRuleDemonstration
{
    /**
     * @param Collection<int, RecommendationRule> $rules
     * @param array<string, mixed> $inputs
     * @return array{matches: Collection, selected: Collection, suppressed: Collection, matchedIds: array<int>}
     */
    public function evaluate(Collection $rules, array $inputs): array
    {
        $matches = $rules->filter(fn (RecommendationRule $rule): bool => $this->matches($rule, $inputs))->values();
        $selected = $this->suppressRedundantRules($matches)->values();
        $selectedIds = $selected->pluck('id')->all();
        $suppressed = $matches->reject(fn (RecommendationRule $rule): bool => in_array($rule->id, $selectedIds, true))
            ->map(fn (RecommendationRule $rule): array => [
                'rule' => $rule,
                'reason' => $this->suppressionReason($rule, $matches),
            ])->values();

        return ['matches' => $matches, 'selected' => $selected, 'suppressed' => $suppressed, 'matchedIds' => $matches->pluck('id')->all()];
    }

    private function matches(RecommendationRule $rule, array $inputs): bool
    {
        $conditions = $rule->conditions ?? [];
        foreach (['predicted_outcome', 'health_goal', 'food_pattern', 'movement_interest', 'exercise_ability'] as $key) {
            if (array_key_exists($key, $conditions) && ! in_array($inputs[$key] ?? null, is_array($conditions[$key]) ? $conditions[$key] : [$conditions[$key]], true)) {
                return false;
            }
        }

        $restrictions = $inputs['dietary_restrictions'] ?? ['none'];
        if (array_key_exists('dietary_restrictions_includes', $conditions)
            && empty(array_intersect($restrictions, (array) $conditions['dietary_restrictions_includes']))) {
            return false;
        }
        if (array_key_exists('dietary_restrictions_excludes', $conditions)
            && ! empty(array_intersect($restrictions, (array) $conditions['dietary_restrictions_excludes']))) {
            return false;
        }

        if (! array_key_exists('feature_conditions', $conditions)) {
            return true;
        }
        $featureConditions = $conditions['feature_conditions'];
        if (! is_array($featureConditions)) {
            return false;
        }
        foreach ($featureConditions as $feature => $operators) {
            if (! is_string($feature) || ! array_key_exists($feature, $inputs['features'] ?? []) || ! is_array($operators)) {
                return false;
            }
            foreach ($operators as $operator => $expected) {
                if (! $this->compare($inputs['features'][$feature], (string) $operator, $expected)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function compare(mixed $actual, string $operator, mixed $expected): bool
    {
        if ($operator === 'eq') {
            return is_numeric($actual) && is_numeric($expected)
                ? (float) $actual === (float) $expected
                : $actual === $expected;
        }
        if (! is_numeric($actual) || ! is_numeric($expected)) {
            return false;
        }

        return match ($operator) {
            'lt' => (float) $actual < (float) $expected,
            'lte' => (float) $actual <= (float) $expected,
            'gt' => (float) $actual > (float) $expected,
            'gte' => (float) $actual >= (float) $expected,
            default => false,
        };
    }

    /** @param Collection<int, RecommendationRule> $rules */
    private function suppressRedundantRules(Collection $rules): Collection
    {
        $specificCategories = $rules->filter(fn (RecommendationRule $rule): bool => count($rule->conditions ?? []) > 0)
            ->pluck('category')->unique();

        return $rules->reject(function (RecommendationRule $rule) use ($specificCategories, $rules): bool {
            if (count($rule->conditions ?? []) === 0 && $specificCategories->contains($rule->category)) {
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

    private function preferenceRuleDominates(RecommendationRule $candidate, RecommendationRule $rule): bool
    {
        if ($candidate->category !== $rule->category || (int) $candidate->priority < (int) $rule->priority) {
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
            foreach ($candidateConditions[$key] as $value) {
                if (! in_array($value, $values, true)) {
                    return false;
                }
            }
            if (count($candidateConditions[$key]) < count($values)) {
                $strictlyMoreSpecific = true;
            }
        }
        return $strictlyMoreSpecific;
    }

    private function preferenceOnlyConditions(RecommendationRule $rule): ?array
    {
        $conditions = $rule->conditions ?? [];
        $allowed = ['health_goal', 'food_pattern', 'movement_interest', 'exercise_ability'];
        if ($conditions === [] || array_diff(array_keys($conditions), $allowed) !== []) {
            return null;
        }
        $normalized = [];
        foreach ($conditions as $key => $values) {
            $values = is_array($values) ? $values : [$values];
            if ($values === []) {
                return null;
            }
            foreach ($values as $value) {
                if (! is_scalar($value)) {
                    return null;
                }
            }
            $normalized[$key] = array_values(array_unique($values, SORT_REGULAR));
        }
        return $normalized;
    }

    /** @param Collection<int, RecommendationRule> $matches */
    private function suppressionReason(RecommendationRule $rule, Collection $matches): string
    {
        foreach ($matches as $candidate) {
            if ($candidate->id !== $rule->id && $this->preferenceRuleDominates($candidate, $rule)) {
                return 'Matched rule #'.$candidate->id.' (priority '.$candidate->priority.') has more specific preference conditions in the same category and an equal or higher priority.';
            }
        }

        $categoryRule = $matches->first(fn (RecommendationRule $candidate): bool => $candidate->id !== $rule->id
            && $candidate->category === $rule->category
            && count($candidate->conditions ?? []) > 0);

        if ($categoryRule !== null && count($rule->conditions ?? []) === 0) {
            return 'Matched rule #'.$categoryRule->id.' has conditions in the same category, so this broad fallback is removed. This fallback check does not compare priorities.';
        }

        return 'A more specific matched preference rule in this category supersedes this rule.';
    }
}
