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
        // Include stored draft classifications so their zero published counts remain visible.
        $classificationCounts = EducationalArticle::query()->selectRaw(
            'category, target_preference, SUM(CASE WHEN published_at IS NOT NULL THEN 1 ELSE 0 END) AS published',
        )->groupBy('category', 'target_preference')->orderBy('category')->orderBy('target_preference')->get();
        $categoryCounts = $classificationCounts->groupBy('category')
            ->map(fn (Collection $rows): int => (int) $rows->sum('published'))->filter();
        $contentDistribution = $this->contentDistribution($classificationCounts);
        // Category definitions belong to the existing article model, not a category table.
        $categories = collect(EducationalArticle::CATEGORIES)->map(
            fn (string $label, string $key): array => ['label' => $label, 'count' => (int) ($categoryCounts[$key] ?? 0)],
        );
        foreach ($categoryCounts as $key => $count) {
            if (! array_key_exists($key, EducationalArticle::CATEGORIES)) {
                $categories->put($key, ['label' => $key === '' ? 'Uncategorised' : $key, 'count' => (int) $count]);
            }
        }

        // A bounded SQL check for missing required text and publication details.
        // Optional media and URL validity remain covered by the article editor's validation.
        $missing = EducationalArticle::query()->where(function (Builder $query): void {
            foreach (['title', 'summary', 'body', 'source_name', 'source_url'] as $column) {
                $query->orWhereNull($column)->orWhereRaw("TRIM({$column}) = ''");
            }
            $query->orWhereNull('reviewed_at')->orWhereNull('category')
                ->orWhereNotIn('category', array_keys(EducationalArticle::CATEGORIES));
        })->count();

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
            'recentArticles' => EducationalArticle::query()->orderByDesc('updated_at')->orderByDesc('id')
                ->limit(5)->get(['id', 'title', 'category', 'published_at', 'updated_at']),
        ];
    }

    private function contentDistribution(Collection $counts): array
    {
        $groups = $counts->groupBy('category');
        $labels = collect(EducationalArticle::CATEGORIES);
        foreach ($groups->keys() as $key) {
            if (! $labels->has($key)) {
                $labels->put($key, $key === '' ? 'Uncategorised' : $key);
            }
        }

        return $labels->map(function (string $label, string $key) use ($groups): array {
            $options = EducationalArticle::preferenceOptionsForCategory($key);
            $selections = collect(['all' => ['key' => null, 'label' => 'All users with any preference', 'count' => 0]]);
            foreach ($options as $value => $name) {
                $selections->put('selection:'.$value, ['key' => $value, 'label' => $name, 'count' => 0]);
            }
            $rows = $groups->get($key, collect());
            foreach ($rows as $row) {
                $value = $row->target_preference;
                $id = $value === null ? 'all' : 'selection:'.$value;
                $selection = $selections->get($id, [
                    'key' => $value, 'label' => $value === '' ? 'Unspecified selection (empty value)' : $value, 'count' => 0,
                ]);
                $selection['count'] += (int) $row->published;
                $selections->put($id, $selection);
            }

            return ['label' => $label, 'count' => (int) $rows->sum('published'), 'selections' => $selections->values()->all()];
        })->sortByDesc('count')->values()->all();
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
