<?php

namespace App\Http\Controllers;

use App\Models\EducationalArticle;
use App\Support\DisplayTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class AdminArticleCalendarController extends Controller
{
    public function index(): View
    {
        return view('admin.articles.calendar', [
            'today' => now()->setTimezone(config('app.display_timezone'))->format('Y-m-d'),
        ]);
    }

    public function events(Request $request): JsonResponse
    {
        $input = Validator::make($request->query(), [
            'date' => ['required', 'date_format:Y-m-d'],
            'view' => ['required', 'in:month,week'],
            'status' => ['required', 'in:all,published,scheduled'],
        ])->validate();

        [$start, $end] = $this->range($input['date'], $input['view']);
        $startUtc = DisplayTime::localDayStartUtc($start->format('Y-m-d'));
        $endUtc = DisplayTime::localDayEndExclusiveUtc($end->format('Y-m-d'));
        $events = collect();

        if ($input['status'] !== 'scheduled') {
            $events = $events->concat(
                EducationalArticle::published()
                    ->where('published_at', '>=', $startUtc)
                    ->where('published_at', '<', $endUtc)
                    ->orderBy('published_at')
                    ->orderBy('id')
                    ->get()
                    ->map(fn (EducationalArticle $article): array => $this->event($article, 'published')),
            );
        }

        if ($input['status'] !== 'published') {
            $events = $events->concat(
                EducationalArticle::scheduled()
                    ->where('scheduled_at', '>=', $startUtc)
                    ->where('scheduled_at', '<', $endUtc)
                    ->orderBy('scheduled_at')
                    ->orderBy('id')
                    ->get()
                    ->map(fn (EducationalArticle $article): array => $this->event($article, 'scheduled')),
            );
        }

        return response()->json([
            'events' => $events->sortBy(fn (array $event): string => $event['dateTime'])->values(),
            'timezone' => config('app.display_timezone'),
            'from' => $start->format('Y-m-d'),
            'to' => $end->format('Y-m-d'),
        ]);
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function range(string $date, string $view): array
    {
        $timezone = config('app.display_timezone');
        $anchor = CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);

        if ($view === 'week') {
            return [$anchor->startOfWeek(CarbonImmutable::MONDAY), $anchor->endOfWeek(CarbonImmutable::SUNDAY)];
        }

        return [$anchor->startOfMonth(), $anchor->endOfMonth()];
    }

    /** @return array<string, mixed> */
    private function event(EducationalArticle $article, string $status): array
    {
        $published = $status === 'published';
        $time = DisplayTime::local($published ? $article->published_at : $article->scheduled_at);

        return [
            'key' => $status.'-'.$article->getKey(),
            'articleId' => $article->getKey(),
            'title' => $article->title,
            'status' => $status,
            'date' => $time->format('Y-m-d'),
            'dateLabel' => $time->format('j M Y'),
            'time' => $time->format('g:i A'),
            'dateTime' => $time->format('Y-m-d\TH:i:sP'),
            'categories' => $article->listingPreferenceMetadata()['main_categories'],
            'editUrl' => route('admin.articles.edit', $article),
            'manageUrl' => route('admin.articles.index', ['focus_article' => $article->getKey()]).'#article-'.$article->getKey(),
        ];
    }
}
