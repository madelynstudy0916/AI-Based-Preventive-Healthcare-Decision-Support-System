<?php

namespace Database\Seeders;

use App\Models\RecommendationRule;
use Illuminate\Database\Seeder;

class RecommendationRuleSeeder extends Seeder
{
    public function run(): void
    {
        $legacyMovementRuleName = 'Choose movement that fits you';
        $legacyMovementRuleText = 'Break up long periods of sitting with brief movement when practical during the day.';

        $legacyRuleNames = [
    'Consider appropriate health follow-up',
    'Focus on food quality for a higher estimate',
    'Keep nut-free food choices safe',
    'Choose seafood-free protein alternatives',
    'Use gentle activity with higher estimated likelihood',
    'Maintain moderate activity with higher estimated likelihood',
    'Review the saved health assessment',
    'Plan a future health check-in',
    'Understand an estimated risk signal',
    'Maintain balanced habits with a lower estimate',
    'Continue sustainable activity habits',
    'Keep prevention going with a lower estimate',
];

RecommendationRule::query()
    ->whereIn('name', $legacyRuleNames)
    ->update(['is_active' => false]);

        RecommendationRule::query()
            ->where('name', $legacyMovementRuleName)
            ->where('recommendation_text', $legacyMovementRuleText)
            ->update(['is_active' => false]);

        $rules = [
            [
                'name' => 'Build balanced everyday meals',
                'category' => 'nutrition',
                'conditions' => [],
                'recommendation_text' => 'Choose a variety of vegetables, fruit, beans, lentils, tofu, and other foods that fit your food preferences and self-reported restrictions.',
                'priority' => 10,
            ],
            [
                'name' => 'Make eating habits easier to sustain',
                'category' => 'nutrition',
                'conditions' => ['health_goal' => 'improve_eating_habits'],
                'recommendation_text' => 'Try one practical eating-habit change at a time, such as preparing a simple balanced option or choosing water more often.',
                'priority' => 30,
            ],
            [
                'name' => 'Support a steady healthy routine',
                'category' => 'nutrition',
                'conditions' => ['health_goal' => 'weight_management'],
                'recommendation_text' => 'Use regular, satisfying meals and everyday movement as general ways to support a sustainable routine. Avoid extreme restriction or rapid-change promises.',
                'priority' => 30,
            ],
            [
                'name' => 'Use plant-based protein choices',
                'category' => 'nutrition',
                'conditions' => ['food_pattern' => ['plant_forward', 'vegetarian', 'vegan']],
                'recommendation_text' => 'Include plant-based choices such as beans, lentils, tofu, and other options that match your selected food pattern.',
                'priority' => 25,
            ],
            [
                'name' => 'Check lactose-free options',
                'category' => 'nutrition',
                'conditions' => ['dietary_restrictions_includes' => ['lactose_free']],
                'recommendation_text' => 'When choosing dairy alternatives, check labels and choose products that fit your self-reported lactose-free preference.',
                'priority' => 25,
            ],
            [
                'name' => 'Choose naturally gluten-free staples',
                'category' => 'nutrition',
                'conditions' => ['dietary_restrictions_includes' => ['gluten_free']],
                'recommendation_text' => 'Consider naturally gluten-free staples such as rice, potatoes, corn, fruit, vegetables, beans, and lentils, checking labels where relevant.',
                'priority' => 25,
            ],
            [
                'name' => 'Choose movement that fits you',
                'category' => 'physical_activity',
                'conditions' => [],
                'recommendation_text' => 'Choose comfortable everyday movement that matches your self-reported ability, such as walking, cycling, swimming, dancing, or gardening.',
                'priority' => 10,
            ],
            [
                'name' => 'Build activity around your goal',
                'category' => 'physical_activity',
                'conditions' => ['health_goal' => ['increase_physical_activity', 'weight_management']],
                'recommendation_text' => 'Add movement gradually in ways you enjoy and can repeat. Your selected activity preference can help you choose an option that feels practical.',
                'priority' => 30,
            ],
            [
                'name' => 'Keep activity gentle',
                'category' => 'physical_activity',
                'conditions' => ['exercise_ability' => 'light_activity_only'],
                'recommendation_text' => 'Prefer gentle options such as comfortable walking, light mobility, or gentle everyday movement. Exercise ability is self-reported, so choose what feels appropriate for you.',
                'priority' => 40,
            ],
            [
                'name' => 'Try moderate everyday movement',
                'category' => 'physical_activity',
                'conditions' => ['exercise_ability' => 'moderate_activity'],
                'recommendation_text' => 'General options may include brisk walking, recreational cycling, or another moderate activity that fits your self-reported ability.',
                'priority' => 40,
            ],
            [
                'name' => 'Explore more active options carefully',
                'category' => 'physical_activity',
                'conditions' => ['exercise_ability' => 'comfortable_with_more_active_exercise'],
                'recommendation_text' => 'If it feels appropriate for you, explore more active recreational options while respecting your self-reported ability and personal comfort.',
                'priority' => 40,
            ],
            [
                'name' => 'Continue sustainable prevention habits',
                'category' => 'general_wellbeing',
                'conditions' => [],
                'recommendation_text' => 'Continue sustainable food and movement habits, keep your preferences up to date, and use future health assessments to support ongoing preventive awareness.',
                'priority' => 20,
            ],
            [
                'name' => 'Consider follow-up for this estimated result',
                'category' => 'follow_up',
                'conditions' => ['predicted_outcome' => 1],
                'recommendation_text' => "Your latest prototype assessment produced the model's positive classification. This result is not a medical diagnosis. If you have health concerns or additional risk factors, consider discussing appropriate screening or follow-up with a qualified healthcare professional.",
                'priority' => 50,
            ],
            [
                'name' => 'Use comfortable walking',
                'category' => 'physical_activity',
                'conditions' => [
                    'health_goal' => 'increase_physical_activity',
                    'movement_interest' => 'walking',
                    'exercise_ability' => 'light_activity_only',
                ],
                'recommendation_text' => 'Use comfortable walking as a practical way to add regular movement, and increase duration gradually only within your current ability.',
                'priority' => 40,
            ],
            [
                'name' => 'Choose varied vegan-friendly meals',
                'category' => 'nutrition',
                'conditions' => ['food_pattern' => 'vegan'],
                'recommendation_text' => 'Choose a varied plant-based eating pattern with vegetables, fruits, whole grains, pulses and other suitable minimally processed foods.',
                'priority' => 40,
            ],
            [
                'name' => 'Try moderate walking',
                'category' => 'physical_activity',
                'conditions' => [
                    'health_goal' => 'increase_physical_activity',
                    'movement_interest' => 'walking',
                    'exercise_ability' => 'moderate_activity',
                ],
                'recommendation_text' => 'Use brisk or purposeful walking as a regular moderate activity if it feels appropriate for your current ability.',
                'priority' => 40,
            ],
            [
                'name' => 'Try moderate cycling',
                'category' => 'physical_activity',
                'conditions' => [
                    'health_goal' => 'increase_physical_activity',
                    'movement_interest' => 'cycling',
                    'exercise_ability' => 'moderate_activity',
                ],
                'recommendation_text' => 'Use recreational cycling as one option for regular moderate physical activity if it fits your ability and circumstances.',
                'priority' => 40,
            ],
            [
                'name' => 'Combine activity with sustainable weight management',
                'category' => 'physical_activity',
                'conditions' => [
                    'health_goal' => 'weight_management',
                    'exercise_ability' => 'moderate_activity',
                ],
                'recommendation_text' => 'Combine regular moderate physical activity with sustainable eating habits as part of a long-term weight-management approach.',
                'priority' => 40,
            ],
            [
                'name' => 'When to seek professional advice',
                'category' => 'follow_up',
                'conditions' => [],
                'recommendation_text' => 'If you are concerned about symptoms, measurements or your health status, seek advice from a qualified healthcare professional rather than relying only on the CarePulse prototype result.',
                'priority' => 50,
            ],
            [
                'name' => 'Start one realistic preventive habit',
                'category' => 'general_wellbeing',
                'conditions' => ['health_goal' => 'no_preference'],
                'recommendation_text' => 'Start with one realistic preventive habit that you feel able to maintain, such as improving meal quality or adding regular movement.',
                'priority' => 20,
            ],
            [
                'name' => 'Keep changes sustainable',
                'category' => 'general_wellbeing',
                'conditions' => ['health_goal' => 'maintain_general_health'],
                'recommendation_text' => 'Focus on sustainable habits across both eating and physical activity rather than making many difficult changes at once.',
                'priority' => 30,
            ],
            [
    'name' => 'Start with small amounts of regular movement',
    'category' => 'physical_activity',
    'conditions' => [
        'feature_conditions' => [
            'ActivityMinutes' => [
                'eq' => 0,
            ],
        ],
    ],
    'recommendation_text' => 'Your saved assessment recorded no moderate-equivalent activity minutes for the week. Consider starting with small amounts of comfortable movement that match your current ability and gradually build a regular routine.',
    'priority' => 60,
],
[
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
    'recommendation_text' => 'Your saved assessment recorded some weekly activity but less than 150 moderate-equivalent minutes. Consider gradually increasing activity in ways that suit your current ability and preferences.',
    'priority' => 55,
],
[
    'name' => 'Maintain regular weekly activity',
    'category' => 'physical_activity',
    'conditions' => [
        'feature_conditions' => [
            'ActivityMinutes' => [
                'gte' => 150,
            ],
        ],
    ],
    'recommendation_text' => 'Your saved assessment recorded at least 150 moderate-equivalent activity minutes for the week. Continue regular activity that is suitable for your ability and sustainable over time.',
    'priority' => 45,
],
[
    'name' => 'Include fruit more regularly',
    'category' => 'nutrition',
    'conditions' => [
        'feature_conditions' => [
            'FruitFrequency' => [
                'lt' => 1,
            ],
        ],
    ],
    'recommendation_text' => 'Your saved assessment recorded fruit-related intake less than once per day. Consider including whole fruit more regularly as part of a varied eating pattern where suitable for your preferences and restrictions.',
    'priority' => 50,
],
[
    'name' => 'Include vegetables more regularly',
    'category' => 'nutrition',
    'conditions' => [
        'feature_conditions' => [
            'VegetableFrequency' => [
                'lt' => 1,
            ],
        ],
    ],
    'recommendation_text' => 'Your saved assessment recorded vegetable intake less than once per day. Consider including vegetables more regularly as part of a varied and balanced eating pattern.',
    'priority' => 50,
],
[
    'name' => 'Support blood-pressure-aware lifestyle habits',
    'category' => 'general_wellbeing',
    'conditions' => [
        'feature_conditions' => [
            'HighBP' => [
                'eq' => 1,
            ],
        ],
    ],
    'recommendation_text' => 'Your saved assessment recorded a high-blood-pressure status. Support your general health with suitable regular activity and balanced food choices, and seek qualified healthcare advice for individual blood-pressure assessment or management.',
    'priority' => 60,
],
[
    'name' => 'Support cholesterol-aware lifestyle habits',
    'category' => 'general_wellbeing',
    'conditions' => [
        'feature_conditions' => [
            'HighChol' => [
                'eq' => 1,
            ],
        ],
    ],
    'recommendation_text' => 'Your saved assessment recorded a high-cholesterol status. Consider heart-healthy eating and suitable regular physical activity, and seek qualified healthcare advice for individual cholesterol assessment or management.',
    'priority' => 60,
],
        ];

        foreach ($rules as $rule) {
            $matchingRulesQuery = RecommendationRule::query()
                ->where('name', $rule['name']);

            if ($rule['name'] === $legacyMovementRuleName) {
                $matchingRulesQuery->where('recommendation_text', '!=', $legacyMovementRuleText);
            }

            $existingRule = (clone $matchingRulesQuery)
                ->where('is_active', true)
                ->first();

            $existingRule ??= $matchingRulesQuery->first();

            if ($existingRule) {
                $existingRule->fill($rule + ['is_active' => true])->save();
            } else {
                RecommendationRule::query()->create($rule + ['is_active' => true]);
            }
        }
    }
}
