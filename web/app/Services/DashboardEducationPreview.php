<?php

namespace App\Services;

use App\Models\EducationalArticle;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DashboardEducationPreview
{
    /** @return array{has_preferences: bool, cards: Collection} */
    public function forUser(User $user): array
    {
        $definitions = [
            'diet' => ['group' => 'food_pattern', 'preference' => $user->food_pattern, 'options' => User::FOOD_PATTERNS, 'category' => 'Nutrition Education', 'kind' => 'preference'],
            'activity' => ['group' => 'movement_interest', 'preference' => $user->movement_interest, 'options' => User::MOVEMENT_INTERESTS, 'category' => 'Activity Education', 'kind' => 'interest'],
        ];
        $queries = [];
        foreach ($definitions as $category => $definition) {
            $preference = $definition['preference'];
            if ($preference === null || $preference === 'no_preference' || ! isset($definition['options'][$preference])) {
                continue;
            }
            $queries[$category] = EducationalArticle::published()->forPreference($category, $preference)
                ->where(fn (Builder $targeted) => $targeted
                    ->whereJsonContainsKey('article_preferences->'.$definition['group'])
                    ->orWhereNotNull('target_preference'));
        }
        if ($queries === []) {
            return ['has_preferences' => false, 'cards' => collect()];
        }

        // Use the library's matching scopes, excluding untargeted fallback cards.
        // A root article query keeps multi-interest matches distinct before LIMIT.
        $articles = EducationalArticle::published()->where(function (Builder $matches) use ($queries): void {
            foreach ($queries as $query) {
                $matches->orWhereIn('id', (clone $query)->select('id'));
            }
        })->latest('published_at')->latest('id')->limit(3)->get(['id', 'title']);

        $matchedIds = [];
        if ($articles->isNotEmpty()) {
            foreach ($queries as $category => $query) {
                $matchedIds[$category] = array_fill_keys((clone $query)->whereIn('id', $articles->modelKeys())->pluck('id')->all(), true);
            }
        }

        return ['has_preferences' => true, 'cards' => $articles->map(function (EducationalArticle $article) use ($definitions, $matchedIds): array {
            $matches = [];
            foreach ($matchedIds as $category => $ids) {
                if (isset($ids[$article->id])) {
                    $definition = $definitions[$category];
                    $matches[] = ['category' => $definition['category'],
                        'label' => 'Matches your '.$definition['options'][$definition['preference']].' '.$definition['kind']];
                }
            }

            return ['article' => $article, 'matches' => $matches];
        })];
    }
}
