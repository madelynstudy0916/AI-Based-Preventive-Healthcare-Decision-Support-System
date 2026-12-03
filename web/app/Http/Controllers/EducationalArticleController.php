<?php

namespace App\Http\Controllers;

use App\Models\ArticleFeedbackReplyDelivery;
use App\Models\EducationalArticle;
use App\Models\InAppNotification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\ArticleEditor;
use App\Services\ArticlePublicationService;
use App\Services\YouTubeVideoMetadata;
use App\Support\DisplayTime;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class EducationalArticleController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('education.index', [
            'articles' => EducationalArticle::published()->withCount('reviews')->withAvg('reviews', 'rating')->latest('published_at')->paginate(10),
            'dietArticles' => EducationalArticle::published()->withCount('reviews')->withAvg('reviews', 'rating')->forPreference('diet', $user->food_pattern)->latest('published_at')->limit(6)->get(),
            'activityArticles' => EducationalArticle::published()->withCount('reviews')->withAvg('reviews', 'rating')->forPreference('activity', $user->movement_interest)->latest('published_at')->limit(6)->get(),
            'foodPattern' => $user->food_pattern,
            'movementInterest' => $user->movement_interest,
            'foodPatternLabel' => User::FOOD_PATTERNS[$user->food_pattern ?? 'no_preference'],
            'movementInterestLabel' => User::MOVEMENT_INTERESTS[$user->movement_interest ?? 'no_preference'],
        ]);
    }

    public function show(Request $request, int $article): View|RedirectResponse
    {
        $isAdminPreview = $request->routeIs('admin.education.*');
        $articleRecord = EducationalArticle::find($article);

        if ($articleRecord === null) {
            abort_if($isAdminPreview || ! $this->hasReplyNotificationForArticle($request, $article), 404);

            return view('education.private-feedback-unavailable');
        }

        if (! $articleRecord->isPublished()) {
            abort_if($isAdminPreview || ! $this->hasReplyNotificationForArticle($request, $articleRecord->id), 404);

            $myReview = $request->user()->educationalArticleReviews()
                ->where('educational_article_id', $articleRecord->id)
                ->whereNotNull('admin_response')
                ->first();

            if ($myReview !== null) {
                return redirect()->route('education.private-feedback.show', $myReview->id);
            }

            return view('education.private-feedback-unavailable');
        }

        $article = EducationalArticle::published()
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->findOrFail($articleRecord->id);

        $myReview = $request->routeIs('education.*')
            ? $request->user()->educationalArticleReviews()->where('educational_article_id', $article->id)->first()
            : null;

        $relatedArticles = EducationalArticle::relatedTo($article)
            ->select(['id', 'title', 'summary', 'category', 'target_preference', 'article_preferences'])
            ->limit(3)
            ->get();

        return view('education.show', compact('article', 'myReview', 'relatedArticles'));
    }

    public function download(Request $request, int $article): Response
    {
        $article = EducationalArticle::published()->findOrFail($article);
        $pdf = Pdf::loadView('education.pdf', ['article' => $article, 'sections' => $article->readingSections()])
            ->setPaper('a4')->setOption('isRemoteEnabled', false);
        $pdf->render();
        $font = $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $pdf->getDomPDF()->getCanvas()->page_text(42, 807, 'CarePulse Health Education | Page {PAGE_NUM} of {PAGE_COUNT}', $font, 8, [0.35, 0.40, 0.39]);
        $filename = Str::slug(Str::limit($article->title, 100, '')) ?: 'article-'.$article->id;

        return $pdf->download($filename.'.pdf');
    }

    private function hasReplyNotificationForArticle(Request $request, int $articleId): bool
    {
        return $request->user()->inAppNotifications()
            ->where('type', 'article_feedback_replied')
            ->whereJsonContains('data->educational_article_id', $articleId)
            ->exists();
    }

    public function manage(Request $request): View
    {
        if ($request->query->has('focus_article')) {
            $focusId = Validator::make($request->query(), [
                'focus_article' => ['required', 'integer', 'min:1'],
            ])->validate()['focus_article'];

            $articles = EducationalArticle::query()
                ->whereKey($focusId)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(10, ['*'], 'page', 1);
            abort_if($articles->isEmpty(), 404);

            return view('admin.articles.index', [
                'articles' => $articles,
                'filters' => [
                    'search' => '', 'category' => '', 'preference' => '', 'status' => 'all',
                    'date_basis' => 'updated_at', 'from' => '', 'to' => '',
                ],
                'listingQuery' => [],
                'preferenceGroups' => EducationalArticle::preferenceGroups(),
                'focusArticleId' => (int) $focusId,
            ]);
        }

        $filters = $this->validatedListingFilters($request);
        $queryFilters = $this->queryFilters($filters);

        return view('admin.articles.index', [
            'articles' => $this->filteredArticles($filters)->orderByDesc('created_at')->orderByDesc('id')->paginate(10)->appends($queryFilters),
            'filters' => $filters,
            'listingQuery' => $queryFilters,
            'preferenceGroups' => EducationalArticle::preferenceGroups(),
            'focusArticleId' => null,
        ]);
    }

    private function filteredArticles(array $filters): Builder
    {
        $articles = EducationalArticle::query()
            ->when($filters['search'] !== '', fn (Builder $query) => $query->whereRaw('LOWER(title) LIKE ?', ['%'.mb_strtolower($filters['search']).'%']))
            ->when($filters['status'] === 'draft', fn (Builder $query) => $query->whereNull('published_at')->whereNull('scheduled_at'))
            ->when($filters['status'] === 'published', fn (Builder $query) => $query->whereNotNull('published_at'));
        if ($filters['status'] === 'scheduled') {
            $articles->scheduled();
        }

        if ($filters['category'] !== '') {
            $this->filterByPreferenceGroup($articles, $filters['category'], $filters['preference'] ?: null);
        }

        if ($filters['from'] !== '' || $filters['to'] !== '') {
            $column = $filters['date_basis'];
            if ($column === 'published_at') {
                $articles->whereNotNull('published_at');
            } elseif ($column === 'scheduled_at') {
                $articles->whereNull('published_at')->whereNotNull('scheduled_at');
            }
            if ($filters['from'] !== '') {
                $articles->where($column, '>=', DisplayTime::localDayStartUtc($filters['from']));
            }
            if ($filters['to'] !== '') {
                $articles->where($column, '<', DisplayTime::localDayEndExclusiveUtc($filters['to']));
            }
        }

        return $articles;
    }

    public function create(): View
    {
        return view('admin.articles.create', ['preferenceGroups' => EducationalArticle::preferenceGroups()]);
    }

    public function edit(Request $request, EducationalArticle $article): View
    {
        return view('admin.articles.edit', [
            'article' => $article,
            'preferenceGroups' => EducationalArticle::preferenceGroups(),
            'listingQuery' => $this->queryFilters($this->validatedListingFilters($request)),
        ]);
    }

    public function store(Request $request, ArticleEditor $editor, YouTubeVideoMetadata $videoMetadata): RedirectResponse
    {
        return $this->save($request, new EducationalArticle, $editor, $videoMetadata);
    }

    public function update(Request $request, EducationalArticle $article, ArticleEditor $editor, YouTubeVideoMetadata $videoMetadata): RedirectResponse
    {
        return $this->save($request, $article, $editor, $videoMetadata);
    }

    public function youtubeTitle(Request $request, YouTubeVideoMetadata $videoMetadata): JsonResponse
    {
        $data = $request->validate(['url' => ['required', 'string', 'url:http,https', 'max:2048']]);
        if ((new EducationalArticle)->youtubeVideoId($data['url']) === null) {
            return response()->json(['title' => null, 'message' => 'Enter a valid YouTube video link.'], 422);
        }

        return response()->json(['title' => $videoMetadata->titleFor($data['url'])]);
    }

    private function save(Request $request, EducationalArticle $article, ArticleEditor $editor, YouTubeVideoMetadata $videoMetadata): RedirectResponse
    {
        $listingQuery = $this->queryFilters($this->validatedListingFilters($request));
        $intent = $request->input('intent', 'draft');
        $publishing = in_array($intent, ['publish', 'schedule'], true);
        $input = $request->all();
        $videoValidator = Validator::make($input, [
            'youtube_urls' => ['nullable', 'array', 'list', 'max:3'],
            'youtube_urls.*' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'youtube_titles' => ['nullable', 'array', 'list', 'max:3'],
            'youtube_titles.*' => ['nullable', 'string', 'max:300'],
        ]);
        if ($videoValidator->fails()) {
            $data = $editor->validate($input, $publishing, $article->exists ? $article : null);
        } else {
            $videoInput = $videoValidator->validated();
            $input['youtube_titles'] = $videoMetadata->resolveTitles(
                $videoInput['youtube_urls'] ?? [],
                $videoInput['youtube_titles'] ?? [],
            );
            $data = $editor->validate($input, $publishing, $article->exists ? $article : null);
        }

        $scheduledAt = null;
        if ($intent === 'schedule') {
            $scheduleValidator = Validator::make($input, [
                'scheduled_at' => ['required', 'date_format:Y-m-d\TH:i'],
            ], [
                'scheduled_at.required' => 'Choose a Malaysia-time date and time for publication.',
                'scheduled_at.date_format' => 'Enter a valid publication date and time.',
            ]);
            $scheduleValidator->after(function ($validator) use ($input): void {
                if (! is_string($input['scheduled_at'] ?? null) || $validator->errors()->has('scheduled_at')) {
                    return;
                }

                try {
                    if (DisplayTime::localToUtc($input['scheduled_at']) <= now()) {
                        $validator->errors()->add('scheduled_at', 'Choose a publication time in the future.');
                    }
                } catch (\InvalidArgumentException) {
                    $validator->errors()->add('scheduled_at', 'Enter a valid publication date and time.');
                }
            });
            $scheduleInput = $scheduleValidator->validate();
            $scheduledAt = DisplayTime::localToUtc($scheduleInput['scheduled_at']);
        }

        try {
            [$savedArticle, $wasPublished] = DB::transaction(function () use ($article, $data, $intent, $scheduledAt): array {
                $record = $article->exists
                    ? EducationalArticle::query()->whereKey($article->getKey())->lockForUpdate()->firstOrFail()
                    : new EducationalArticle;

                if ($intent === 'schedule' && $record->isPublished()) {
                    throw ValidationException::withMessages([
                        'intent' => 'Future revisions cannot be scheduled for an already published article.',
                    ]);
                }

                $wasPublished = $record->isPublished();
                $record->fill($data);

                if ($intent === 'schedule') {
                    $record->forceFill(['published_at' => null, 'scheduled_at' => $scheduledAt]);
                } elseif ($intent === 'publish') {
                    $record->forceFill([
                        'published_at' => $wasPublished ? $record->getOriginal('published_at') : now(),
                        'scheduled_at' => $record->scheduled_at,
                    ]);
                } else {
                    $record->forceFill(['published_at' => null, 'scheduled_at' => null]);
                }

                $record->save();

                return [$record, $wasPublished];
            });
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->errors());
        } catch (QueryException $exception) {
            report($exception);

            return back()->withInput()->withErrors([
                'save' => 'The article could not be saved. Your entries are kept below. Try again; if this continues, ask your administrator to check the article migration and database connection.',
            ]);
        }

        if ($intent === 'schedule') {
            return redirect()->route('admin.articles.edit', ['article' => $savedArticle, ...$listingQuery])
                ->with('status', 'Article scheduled for '.DisplayTime::format($scheduledAt, 'j M Y, g:i A').' MYT.');
        }

        if ($intent === 'publish') {
            return redirect()->route('admin.articles.index', $listingQuery)
                ->with('status', $wasPublished
                    ? 'Article updates saved. Its original publication time is unchanged.'
                    : 'Article published.');
        }

        return redirect()->route('admin.articles.edit', ['article' => $savedArticle, ...$listingQuery])
            ->with('status', 'Draft saved. Choose Publish only when the article is ready.');
    }

    public function publish(Request $request, EducationalArticle $article, ArticleEditor $editor, YouTubeVideoMetadata $videoMetadata, ArticlePublicationService $publication): RedirectResponse
    {
        $listingQuery = $this->queryFilters($this->validatedListingFilters($request));
        $editor->rejectImages($request->all());
        $titles = $videoMetadata->resolveTitles($article->youtube_urls ?? [], $article->youtube_titles ?? []);

        try {
            $published = $publication->publishNow((int) $article->getKey(), now(), $titles);
        } catch (ValidationException $exception) {
            return redirect()->route('admin.articles.edit', ['article' => $article, ...$listingQuery])->withErrors($exception->errors());
        }

        return redirect()->route('admin.articles.index', $listingQuery)
            ->with('status', $published ? 'Article published.' : 'Article is already published.');
    }

    public function unpublish(Request $request, EducationalArticle $article, ArticleEditor $editor): RedirectResponse
    {
        $listingQuery = $this->queryFilters($this->validatedListingFilters($request));
        $editor->rejectImages($request->all());
        DB::transaction(function () use ($article): void {
            $record = EducationalArticle::query()->whereKey($article->getKey())->lockForUpdate()->firstOrFail();
            $record->forceFill(['published_at' => null, 'scheduled_at' => null])->save();
        });

        return redirect()->route('admin.articles.index', $listingQuery)->with('status', 'Article unpublished and hidden from readers.');
    }

    public function cancelSchedule(Request $request, EducationalArticle $article, ArticleEditor $editor): RedirectResponse
    {
        $listingQuery = $this->queryFilters($this->validatedListingFilters($request));
        $editor->rejectImages($request->all());
        $cancelled = DB::transaction(function () use ($article): bool {
            $record = EducationalArticle::query()->whereKey($article->getKey())->lockForUpdate()->firstOrFail();
            if (! $record->isScheduled()) {
                return false;
            }

            $record->forceFill(['scheduled_at' => null])->save();

            return true;
        });

        return redirect()->route('admin.articles.index', $listingQuery)->with(
            'status',
            $cancelled ? 'Schedule cancelled. The article remains unpublished.' : 'This article no longer has a pending schedule.',
        );
    }

    public function destroy(Request $request, int $article): RedirectResponse
    {
        $filters = $this->validatedListingFilters($request);
        $pagination = Validator::make($request->query(), ['page' => ['sometimes', 'integer', 'min:1']])->validate();
        $listingQuery = $this->queryFilters($filters);

        try {
            $deleted = DB::transaction(function () use ($article): bool {
                $record = EducationalArticle::withTrashed()->whereKey($article)->lockForUpdate()->firstOrFail();
                if ($record->trashed()) {
                    return false;
                }

                $record->forceFill(['scheduled_at' => null])->save();
                $record->delete();

                ArticleFeedbackReplyDelivery::query()
                    ->whereHas('review', fn (Builder $query) => $query->where('educational_article_id', $article))
                    ->whereIn('email_state', ['pending', 'retryable'])
                    ->update(['email_state' => 'cancelled', 'next_attempt_at' => null, 'failure_code' => 'article_deleted']);

                $deliveries = NotificationDelivery::query()
                    ->where('source_type', 'educational_article')->where('source_id', $article);
                (clone $deliveries)->whereIn('email_state', ['pending', 'retryable'])
                    ->update(['email_state' => 'cancelled', 'next_attempt_at' => null, 'email_slot_date' => null, 'failure_code' => 'article_deleted']);

                // Keep notification history, with an available destination for existing article links.
                InAppNotification::query()->where(function (Builder $query) use ($deliveries, $article): void {
                    $query->whereIn('id', (clone $deliveries)->select('in_app_notification_id'))
                        ->orWhere('action_url', route('education.show', $article));
                })->update(['action_url' => route('education.index')]);

                return true;
            }, attempts: 3);
        } catch (QueryException $exception) {
            report($exception);

            return redirect()->route('admin.articles.index', [...$listingQuery, 'page' => $pagination['page'] ?? 1])
                ->withErrors(['delete' => 'The article could not be deleted. Please try again.']);
        }

        $page = min((int) ($pagination['page'] ?? 1), max(1, (int) ceil($this->filteredArticles($filters)->count() / 10)));

        return redirect()->route('admin.articles.index', [...$listingQuery, ...($page > 1 ? ['page' => $page] : [])])
            ->with('status', $deleted
                ? 'Article deleted. It is no longer available to readers and any scheduled publication has been cancelled.'
                : 'This article has already been deleted.');
    }

    /** @return array<string, mixed> */
    private function validatedListingFilters(Request $request): array
    {
        $groups = EducationalArticle::preferenceGroups();
        $validator = Validator::make($request->query(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'category' => ['sometimes', 'nullable', 'string', Rule::in(array_keys($groups))],
            'preference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'string', Rule::in(['all', 'draft', 'published', 'scheduled'])],
            'date_basis' => ['sometimes', 'string', Rule::in(['created_at', 'updated_at', 'published_at', 'scheduled_at'])],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);
        if ($validator->fails()) {
            abort(422, $validator->errors()->first());
        }
        $validated = $validator->validated();

        if (filled($validated['from'] ?? null) && filled($validated['to'] ?? null) && $validated['to'] < $validated['from']) {
            abort(422, 'The end date must be on or after the start date.');
        }

        $category = $validated['category'] ?? '';
        $preference = $validated['preference'] ?? '';
        if ($preference !== '') {
            [$preferenceGroup, $preferenceKey] = array_pad(explode(':', $preference, 2), 2, '');
            if (
                ! isset($groups[$preferenceGroup]['options'][$preferenceKey])
                || ($category !== '' && $preferenceGroup !== $category)
            ) {
                $preference = '';
            } else {
                $category = $category === '' ? $preferenceGroup : $category;
            }
        }

        return [
            'search' => trim($validated['search'] ?? ''),
            'category' => $category,
            'preference' => $preference,
            'status' => $validated['status'] ?? 'all',
            'date_basis' => $validated['date_basis'] ?? 'updated_at',
            'from' => $validated['from'] ?? '',
            'to' => $validated['to'] ?? '',
        ];
    }

    private function filterByPreferenceGroup(Builder $query, string $group, ?string $preference): void
    {
        $legacyCategory = match ($group) {
            'movement_interest' => 'activity',
            'food_pattern' => 'diet',
            default => null,
        };

        if ($preference !== null && $legacyCategory !== null) {
            $query->where(fn (Builder $builder) => $builder->forPreference($legacyCategory, substr($preference, strlen($group) + 1)));

            return;
        }

        if ($preference !== null) {
            $value = substr($preference, strlen($group) + 1);
            $query->whereJsonContains('article_preferences->'.$group, $value);

            return;
        }

        $query->where(function (Builder $builder) use ($group, $legacyCategory): void {
            $builder->whereJsonContainsKey('article_preferences->'.$group);
            if ($legacyCategory !== null) {
                $builder->orWhere(function (Builder $legacy) use ($legacyCategory, $group): void {
                    $legacy->where('category', $legacyCategory)
                        ->where(fn (Builder $fallback) => $fallback->whereNull('article_preferences')
                            ->orWhereJsonDoesntContainKey('article_preferences->'.$group));
                });
            }
        });
    }

    /** @return array<string, string> */
    private function queryFilters(array $filters): array
    {
        return array_filter([
            'search' => $filters['search'],
            'category' => $filters['category'],
            'preference' => $filters['preference'],
            'status' => $filters['status'] === 'all' ? '' : $filters['status'],
            'date_basis' => $filters['date_basis'] === 'updated_at' ? '' : $filters['date_basis'],
            'from' => $filters['from'],
            'to' => $filters['to'],
        ], fn (string $value): bool => $value !== '');
    }
}
