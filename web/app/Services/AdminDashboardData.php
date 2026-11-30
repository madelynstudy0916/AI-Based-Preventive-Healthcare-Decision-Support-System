<?php

namespace App\Services;

use App\Models\EducationalArticle;
use App\Models\PredictionResult;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AdminDashboardData
{
    public const PERIODS = ['today' => 1, '7d' => 7, '30d' => 30];

    public function activity(string $period): array
    {
        $today = CarbonImmutable::now('Asia/Kuala_Lumpur')->startOfDay();
        $start = $today->subDays(self::PERIODS[$period] - 1);
        $end = $today->addDay();
        $users = User::query()->where('role', 'user')
            ->where('created_at', '>=', $start->utc())
            ->where('created_at', '<', $end->utc());

        // Laravel's timestamp columns store UTC without a timezone. Group in MYT,
        // independently of the database session timezone, and retain an indexed range.
        $dateExpression = $users->getConnection()->getDriverName() === 'sqlite'
            ? "date(created_at, '+8 hours')"
            : "CAST(created_at + INTERVAL '8 hours' AS DATE)";
        $counts = $users->selectRaw("{$dateExpression} AS day, COUNT(*) AS total")
            ->groupByRaw($dateExpression)->pluck('total', 'day');
        $trend = [];
        for ($day = $start; $day->lessThan($end); $day = $day->addDay()) {
            $trend[] = [
                'date' => $day->toDateString(),
                'label' => $day->format('j M'),
                'count' => (int) ($counts[$day->toDateString()] ?? 0),
            ];
        }

        return [
            'period' => $period,
            'range' => $start->format('j M').' – '.$today->format('j M Y').' · MYT',
            'start_date' => $start->toDateString(),
            'end_date' => $today->toDateString(),
            'trend' => $trend,
            'registrations' => array_sum(array_column($trend, 'count')),
            'assessments' => $this->completedAssessments()
                ->where('assessment_date', '>=', $start->utc())
                ->where('assessment_date', '<', $end->utc())->distinct()->count('health_record_id'),
        ];
    }

    public function overview(EducationalArticleReviewSummary $feedbackSummary): array
    {
        $today = CarbonImmutable::now('Asia/Kuala_Lumpur')->startOfDay();
        $start = $today->utc();
        $end = $today->addDay()->utc();
        $users = User::query()->where('role', 'user')->selectRaw(
            'COUNT(*) AS total, COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN 1 ELSE 0 END), 0) AS today',
            [$start, $end],
        )->first();
        $articles = EducationalArticle::query()->selectRaw(
            'COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN published_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS published,
            COALESCE(SUM(CASE WHEN published_at >= ? AND published_at < ? THEN 1 ELSE 0 END), 0) AS today,
            MAX(published_at) AS latest_publication,
            COALESCE(SUM(CASE WHEN updated_at <= ? THEN 1 ELSE 0 END), 0) AS review_suggested',
            [$start, $end, CarbonImmutable::now('Asia/Kuala_Lumpur')->subMonthsNoOverflow(6)->utc()],
        )->first();
        // Each published database row is one article. Expand both current editor
        // tags and legacy category fields without multiplying article counts.
        $publishedArticles = EducationalArticle::published()
            ->get(['id', 'category', 'target_preference', 'article_preferences']);
        $contentDistribution = $this->contentDistribution($publishedArticles);
        $categories = collect($contentDistribution)
            ->map(fn (array $category): array => ['label' => $category['label'], 'count' => $category['count']]);

        // A bounded SQL check for missing required text and publication details.
        // Optional media and URL validity remain covered by the article editor's validation.
        $missingContentIds = EducationalArticle::query()->where(function (Builder $query): void {
            foreach (['title', 'summary', 'body', 'source_name', 'source_url'] as $column) {
                $query->orWhereNull($column)->orWhereRaw("TRIM({$column}) = ''");
            }
            $query->orWhereNull('reviewed_at');
        })->pluck('id');
        $unclassifiedIds = EducationalArticle::query()
            ->where(function (Builder $query): void {
                $query->whereNull('category')->orWhereNotIn('category', array_keys(EducationalArticle::CATEGORIES));
            })
            ->where(function (Builder $query): void {
                $query->whereNull('article_preferences')->orWhere(function (Builder $json): void {
                    foreach (array_keys(EducationalArticle::preferenceGroups()) as $group) {
                        $json->whereJsonDoesntContainKey('article_preferences->'.$group);
                    }
                });
            })->pluck('id');
        $missing = $missingContentIds->merge($unclassifiedIds)->unique()->count();
        $recentArticles = EducationalArticle::query()->orderByDesc('updated_at')->orderByDesc('id')
            ->limit(5)->get(['id', 'title', 'category', 'target_preference', 'article_preferences', 'published_at', 'updated_at']);

        return [
            'date' => $today->format('l, j F Y'),
            'totalUsers' => (int) $users->total,
            'newUsersToday' => (int) $users->today,
            'totalArticles' => (int) $articles->total,
            'publishedArticles' => (int) $articles->published,
            'draftArticles' => (int) $articles->total - (int) $articles->published,
            'publishedToday' => (int) $articles->today,
            'latestPublication' => $articles->latest_publication === null ? null
                : CarbonImmutable::parse($articles->latest_publication, 'UTC')->setTimezone('Asia/Kuala_Lumpur'),
            'reviewSuggested' => (int) $articles->review_suggested,
            'missingContent' => $missing,
            'categories' => $categories->sortByDesc('count')->values()->all(),
            'contentDistribution' => $contentDistribution,
            'distributionMax' => max(1, ...array_merge(...array_map(
                fn (array $category): array => array_column($category['selections'], 'count'), $contentDistribution,
            ))),
            'emptyCategories' => $categories->where('count', 0)->pluck('label')->all(),
            'engagedUsers' => $this->completedAssessments()->distinct()->count('user_id'),
            'feedbackSummary' => $feedbackSummary->get(),
            'recentArticles' => $recentArticles,
            'recentArticleCategories' => $recentArticles->mapWithKeys(fn (EducationalArticle $article): array => [
                $article->id => $this->articleCategoryLabels($article),
            ])->all(),
        ];
    }

    /** @return list<string> */
    private function articleCategoryLabels(EducationalArticle $article): array
    {
        return array_map(
            fn (string $category): string => EducationalArticle::CATEGORIES[$category],
            $this->articleCategoryKeys($article),
        );
    }

    /** @return list<string> */
    private function articleCategoryKeys(EducationalArticle $article): array
    {
        $preferences = is_array($article->article_preferences) ? $article->article_preferences : [];
        $assigned = [];

        foreach (EducationalArticle::preferenceGroups() as $group => $_definition) {
            if (array_key_exists($group, $preferences)) {
                $category = match ($group) {
                    'movement_interest' => 'activity',
                    'food_pattern', 'dietary_restrictions' => 'diet',
                };
                $assigned[$category] = true;
            }
        }

        $legacyGroup = match ($article->category) {
            'diet' => 'food_pattern',
            'activity' => 'movement_interest',
            default => null,
        };
        if ($legacyGroup !== null && ! array_key_exists($legacyGroup, $preferences)) {
            $assigned[$article->category] = true;
        }

        return array_values(array_filter(array_keys(EducationalArticle::CATEGORIES), fn (string $key): bool => isset($assigned[$key])));
    }

    private function contentDistribution(Collection $articles): array
    {
        $groups = EducationalArticle::preferenceGroups();
        $categoryArticles = ['diet' => [], 'activity' => []];
        $selectionArticles = ['diet' => [], 'activity' => []];
        $selectionLabels = ['diet' => [], 'activity' => []];

        foreach ($articles as $article) {
            $preferences = is_array($article->article_preferences) ? $article->article_preferences : [];
            $assigned = array_fill_keys($this->articleCategoryKeys($article), true);

            foreach ($groups as $group => $definition) {
                if (! array_key_exists($group, $preferences)) {
                    continue;
                }

                $category = match ($group) {
                    'movement_interest' => 'activity',
                    'food_pattern', 'dietary_restrictions' => 'diet',
                };
                $values = is_array($preferences[$group]) ? $preferences[$group] : [];
                $values = array_unique(array_filter(
                    $values,
                    fn ($value): bool => is_string($value) && array_key_exists($value, $definition['options']),
                ));
                foreach ($values as $value) {
                    $selectionKey = $group === 'dietary_restrictions' ? $group.':'.$value : $value;
                    $selectionLabels[$category][$selectionKey] = $group === 'dietary_restrictions'
                        ? 'Dietary restrictions · '.$definition['options'][$value]
                        : $definition['options'][$value];
                    $selectionArticles[$category][$selectionKey][$article->id] = true;
                }
            }

            // Legacy fields remain the fallback for their category only when the
            // editor has not configured that corresponding preference group.
            $legacyGroup = match ($article->category) {
                'diet' => 'food_pattern',
                'activity' => 'movement_interest',
                default => null,
            };
            if ($legacyGroup !== null && ! array_key_exists($legacyGroup, $preferences)) {
                $value = $article->target_preference;
                $options = EducationalArticle::preferenceOptionsForCategory($article->category);
                if ($value === null) {
                    $selectionKey = 'all';
                    $selectionLabels[$article->category][$selectionKey] = 'All users with any preference';
                } else {
                    $selectionKey = $value;
                    $selectionLabels[$article->category][$selectionKey] = $value === ''
                        ? 'Unspecified selection (empty value)'
                        : ($options[$value] ?? $value);
                }
                $selectionArticles[$article->category][$selectionKey][$article->id] = true;
            }

            foreach (array_keys($assigned) as $category) {
                $categoryArticles[$category][$article->id] = true;
            }

            if ($assigned === []) {
                $categoryArticles['uncategorised'][$article->id] = true;
                $selectionKey = is_string($article->category) && $article->category !== ''
                    ? 'legacy:'.$article->category
                    : 'none';
                $selectionArticles['uncategorised'][$selectionKey][$article->id] = true;
                $selectionLabels['uncategorised'][$selectionKey] = $selectionKey === 'none'
                    ? 'No valid category assignment'
                    : 'Invalid legacy category · '.$article->category;
            }
        }

        $distribution = [];
        foreach (EducationalArticle::CATEGORIES as $key => $label) {
            $selections = [];
            foreach ($selectionLabels[$key] as $selectionKey => $selectionLabel) {
                $selections[] = [
                    'key' => $selectionKey,
                    'label' => $selectionLabel,
                    'count' => count($selectionArticles[$key][$selectionKey] ?? []),
                ];
            }
            // Keep the editor's configured legacy options visible when their count is zero.
            foreach (EducationalArticle::preferenceOptionsForCategory($key) as $value => $name) {
                $selectionKey = $value;
                if (! collect($selections)->contains('key', $selectionKey)) {
                    $selections[] = ['key' => $value, 'label' => $name, 'count' => 0];
                }
            }
            if ($key === 'diet') {
                foreach ($groups['dietary_restrictions']['options'] as $value => $name) {
                    $selectionKey = 'dietary_restrictions:'.$value;
                    if (! collect($selections)->contains('key', $selectionKey)) {
                        $selections[] = ['key' => $selectionKey, 'label' => 'Dietary restrictions · '.$name, 'count' => 0];
                    }
                }
            }
            if (! collect($selections)->contains('key', 'all')) {
                array_unshift($selections, ['key' => 'all', 'label' => 'All users with any preference', 'count' => 0]);
            }

            $distribution[] = [
                'label' => $label,
                'count' => count($categoryArticles[$key] ?? []),
                'selections' => $selections,
            ];
        }

        if (isset($categoryArticles['uncategorised'])) {
            $selections = [];
            foreach ($selectionLabels['uncategorised'] as $selectionKey => $selectionLabel) {
                $selections[] = [
                    'key' => $selectionKey,
                    'label' => $selectionLabel,
                    'count' => count($selectionArticles['uncategorised'][$selectionKey]),
                ];
            }
            $distribution[] = [
                'label' => 'Uncategorised',
                'count' => count($categoryArticles['uncategorised']),
                'selections' => $selections,
            ];
        }

        return $distribution;
    }

    private function completedAssessments(): Builder
    {
        // PredictionController persists a result only after successful service validation.
        // Drafts and service failures never produce prediction_results rows. Require a
        // matching owner's health record and a valid saved result; expose only aggregates.
        return PredictionResult::query()->whereHas('user', fn (Builder $query) => $query->where('role', 'user'))
            ->whereHas('healthRecord', fn (Builder $query) => $query->whereColumn('health_records.user_id', 'prediction_results.user_id'))
            ->whereNotNull('assessment_date')->whereIn('predicted_outcome', [0, 1])
            ->whereBetween('probability_of_outcome_1', [0, 1]);
    }
}
