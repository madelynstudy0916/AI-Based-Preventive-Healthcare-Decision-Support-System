<?php

namespace App\Http\Controllers;

use App\Models\RecommendationRule;
use App\Models\User;
use App\Services\RecommendationRuleDemonstration;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RecommendationMethodologyController extends Controller
{
    public function __invoke(Request $request, RecommendationRuleDemonstration $demonstration): View
    {
        $validated = $request->validate([
            'predicted_outcome' => ['sometimes', 'integer', Rule::in([0, 1])],
            'health_goal' => ['sometimes', 'string', Rule::in(array_keys(User::HEALTH_GOALS))],
            'food_pattern' => ['sometimes', 'string', Rule::in(array_keys(User::FOOD_PATTERNS))],
            'movement_interest' => ['sometimes', 'string', Rule::in(array_keys(User::MOVEMENT_INTERESTS))],
            'exercise_ability' => ['sometimes', 'string', Rule::in(array_keys(User::EXERCISE_ABILITIES))],
            'dietary_restrictions' => ['sometimes', 'array', 'max:6'],
            'dietary_restrictions.*' => ['string', Rule::in(array_keys(User::DIETARY_RESTRICTIONS))],
            'features' => ['sometimes', 'array'],
            'features.ActivityMinutes' => ['sometimes', 'numeric', 'min:0', 'max:10000'],
            'features.HighBP' => ['sometimes', 'integer', Rule::in([0, 1])],
            'features.HighChol' => ['sometimes', 'integer', Rule::in([0, 1])],
            'features.BMI' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'features.Smoker' => ['sometimes', 'integer', Rule::in([0, 1])],
            'features.FruitFrequency' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'features.VegetableFrequency' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'features.GenHlth' => ['sometimes', 'integer', 'between:1,5'],
            'features.Sex' => ['sometimes', 'integer', Rule::in([0, 1])],
            'features.Age' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'q' => ['sometimes', 'string', 'max:100'],
            'category' => ['sometimes', 'string', 'max:60'],
        ]);

        $inputs = array_replace_recursive([
            'predicted_outcome' => 0,
            'health_goal' => 'no_preference',
            'food_pattern' => 'no_preference',
            'movement_interest' => 'no_preference',
            'exercise_ability' => 'no_preference',
            'dietary_restrictions' => ['none'],
            'features' => [
                'ActivityMinutes' => 90,
                'HighBP' => 0,
                'HighChol' => 0,
                'BMI' => 22,
                'Smoker' => 0,
                'FruitFrequency' => 1.5,
                'VegetableFrequency' => 1.5,
                'GenHlth' => 3,
                'Sex' => 0,
                'Age' => 2,
            ],
        ], $validated);
        $restrictions = array_values(array_unique($inputs['dietary_restrictions'] ?? ['none']));
        if (count($restrictions) > 1) {
            $restrictions = array_values(array_diff($restrictions, ['none']));
        }
        $inputs['dietary_restrictions'] = $restrictions === [] ? ['none'] : $restrictions;
        $inputs['predicted_outcome'] = (int) $inputs['predicted_outcome'];

        $rules = RecommendationRule::query()
            ->where('is_active', true)
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();
        $result = $demonstration->evaluate($rules, $inputs);
        $selectedIds = $result['selected']->pluck('id')->all();
        $suppressedIds = $result['suppressed']->pluck('rule.id')->all();
        $rulePresentations = $rules->mapWithKeys(function (RecommendationRule $rule) use ($inputs, $selectedIds, $suppressedIds): array {
            $status = in_array($rule->id, $selectedIds, true)
                ? 'selected'
                : (in_array($rule->id, $suppressedIds, true) ? 'suppressed' : 'not-matched');

            return [$rule->id => [
                'status' => $status,
                'statusLabel' => match ($status) {
                    'selected' => 'Selected · matched',
                    'suppressed' => 'Suppressed · matched',
                    default => 'Not matched',
                },
                'conditionLines' => $this->conditionLines($rule->conditions ?? []),
            ]];
        });

        $activityRule = $rules->first(function (RecommendationRule $rule): bool {
            $conditions = $rule->conditions ?? [];
            $features = $conditions['feature_conditions'] ?? null;

            return count($conditions) === 1
                && is_array($features)
                && count($features) === 1
                && is_array($features['ActivityMinutes'] ?? null)
                && count($features['ActivityMinutes']) === 2
                && array_key_exists('gt', $features['ActivityMinutes'])
                && array_key_exists('lt', $features['ActivityMinutes']);
        });
        $activityEvaluation = null;
        if ($activityRule !== null) {
            $operators = $activityRule->conditions['feature_conditions']['ActivityMinutes'];
            $minutes = (float) $inputs['features']['ActivityMinutes'];
            $checks = [];
            foreach ($operators as $operator => $threshold) {
                $checks[] = [
                    'expression' => $minutes.' '.$this->operatorSymbol((string) $operator).' '.$threshold,
                    'isTrue' => $this->evaluateNumericDisplay($minutes, (string) $operator, $threshold),
                ];
            }
            $activityEvaluation = [
                'rule' => $activityRule,
                'checks' => $checks,
                'matched' => ! in_array(false, array_column($checks, 'isTrue'), true),
                'boundaries' => collect([0, 90, 150, 190])->map(fn (int $value): array => [
                    'value' => $value,
                    'checks' => array_map(fn ($operator, $threshold): array => [
                        'expression' => $value.' '.$this->operatorSymbol((string) $operator).' '.$threshold,
                        'isTrue' => $this->evaluateNumericDisplay($value, (string) $operator, $threshold),
                    ], array_keys($operators), array_values($operators)),
                    'matched' => ! in_array(false, array_map(fn ($operator, $threshold): bool => $this->evaluateNumericDisplay($value, (string) $operator, $threshold), array_keys($operators), array_values($operators)), true),
                ])->all(),
            ];
        }

        return view('admin.research.recommendation-methodology', [
            'rules' => $rules,
            'counts' => [
                'total' => RecommendationRule::query()->count(),
                'active' => $rules->count(),
                'inactive' => RecommendationRule::query()->where('is_active', false)->count(),
                'fallback' => $rules->filter(fn (RecommendationRule $rule): bool => ($rule->conditions ?? []) === [])->count(),
                'categories' => $rules->groupBy('category')->map->count(),
                'education' => RecommendationRule::query()
                    ->where('is_active', true)
                    ->whereHas('educationArticle', fn ($query) => $query->published())
                    ->pluck('education_article_id')
                    ->unique()
                    ->count(),
            ],
            'inputs' => $inputs,
            'result' => $result,
            'rulePresentations' => $rulePresentations,
            'activityEvaluation' => $activityEvaluation,
            'goalOptions' => User::HEALTH_GOALS,
            'foodOptions' => User::FOOD_PATTERNS,
            'movementOptions' => User::MOVEMENT_INTERESTS,
            'abilityOptions' => User::EXERCISE_ABILITIES,
            'restrictionOptions' => User::DIETARY_RESTRICTIONS,
            'query' => $validated['q'] ?? '',
            'categoryFilter' => $validated['category'] ?? '',
        ]);
    }

    /** @return list<string> */
    private function conditionLines(array $conditions): array
    {
        if ($conditions === []) {
            return ['No conditions: broad fallback candidate.'];
        }

        $lines = [];
        foreach ($conditions as $key => $value) {
            if ($key === 'feature_conditions' && is_array($value)) {
                foreach ($value as $feature => $operators) {
                    if (! is_array($operators)) {
                        $lines[] = 'Feature conditions are not in a supported format.';
                        continue;
                    }
                    $featureLabel = match ($feature) {
                        'ActivityMinutes' => 'Activity minutes per week',
                        'FruitFrequency' => 'Fruit frequency per day',
                        'VegetableFrequency' => 'Vegetable frequency per day',
                        'HighBP' => 'High blood pressure feature',
                        'HighChol' => 'High cholesterol feature',
                        default => \Illuminate\Support\Str::headline((string) $feature),
                    };
                    $comparisons = [];
                    foreach ($operators as $operator => $expected) {
                        $comparisons[] = $this->operatorSymbol((string) $operator).' '.$this->displayValue($expected);
                    }
                    $lines[] = $featureLabel.' '.implode(' AND ', $comparisons).'.';
                }
                continue;
            }

            if ($key === 'dietary_restrictions_includes') {
                $lines[] = 'At least one listed dietary restriction must be selected: '.$this->displayValue($value, User::DIETARY_RESTRICTIONS).'.';
                continue;
            }
            if ($key === 'dietary_restrictions_excludes') {
                $lines[] = 'None of these dietary restrictions may be selected: '.$this->displayValue($value, User::DIETARY_RESTRICTIONS).'.';
                continue;
            }

            $options = match ($key) {
                'health_goal' => User::HEALTH_GOALS,
                'food_pattern' => User::FOOD_PATTERNS,
                'movement_interest' => User::MOVEMENT_INTERESTS,
                'exercise_ability' => User::EXERCISE_ABILITIES,
                default => [],
            };
            $label = match ($key) {
                'predicted_outcome' => 'Predicted outcome',
                'health_goal' => 'Health goal',
                'food_pattern' => 'Food pattern',
                'movement_interest' => 'Movement interest',
                'exercise_ability' => 'Exercise ability',
                default => \Illuminate\Support\Str::headline((string) $key),
            };
            $lines[] = $label.' must be '.$this->displayValue($value, $options).'.';
        }

        return $lines;
    }

    private function displayValue(mixed $value, array $options = []): string
    {
        $values = is_array($value) ? $value : [$value];
        $labels = array_map(fn ($item): string => $options[$item] ?? (string) $item, $values);

        return implode(' or ', $labels);
    }

    private function operatorSymbol(string $operator): string
    {
        return match ($operator) {
            'eq' => '=', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<=',
            default => $operator,
        };
    }

    private function evaluateNumericDisplay(float|int $actual, string $operator, mixed $expected): bool
    {
        if (! is_numeric($expected)) {
            return false;
        }

        return match ($operator) {
            'eq' => $actual === (float) $expected,
            'gt' => $actual > (float) $expected,
            'gte' => $actual >= (float) $expected,
            'lt' => $actual < (float) $expected,
            'lte' => $actual <= (float) $expected,
            default => false,
        };
    }
}
