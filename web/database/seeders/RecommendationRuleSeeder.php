<?php

namespace Database\Seeders;

use App\Models\RecommendationRule;
use Illuminate\Database\Seeder;

class RecommendationRuleSeeder extends Seeder
{
    public function run(): void
    {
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
                'conditions' => ['predicted_outcome' => 0],
                'recommendation_text' => 'Continue sustainable food and movement habits, keep your preferences up to date, and complete future health assessments when appropriate.',
                'priority' => 50,
            ],
            [
                'name' => 'Consider follow-up for this estimated result',
                'category' => 'follow_up',
                'conditions' => ['predicted_outcome' => 1],
                'recommendation_text' => 'This saved assessment contains the higher estimated-likelihood outcome for the existing prototype. Consider completing future assessments and speaking with a qualified healthcare professional about appropriate screening or medical advice. This is not a diagnosis.',
                'priority' => 50,
            ],
        ];

        foreach ($rules as $rule) {
            RecommendationRule::query()->updateOrCreate(
                ['name' => $rule['name']],
                $rule + ['is_active' => true],
            );
        }
    }
}
