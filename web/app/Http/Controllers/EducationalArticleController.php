<?php

namespace App\Http\Controllers;

use App\Models\EducationalArticle;
use App\Models\User;
use App\Services\ArticleEditor;
use App\Services\YouTubeVideoMetadata;
use App\Support\DisplayTime;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
        $filters = $this->validatedListingFilters($request);
        $articles = EducationalArticle::query()
            ->when($filters['search'] !== '', fn (Builder $query) => $query->whereRaw('LOWER(title) LIKE ?', ['%'.mb_strtolower($filters['search']).'%']))
            ->when($filters['status'] === 'draft', fn (Builder $query) => $query->whereNull('published_at'))
            ->when($filters['status'] === 'published', fn (Builder $query) => $query->whereNotNull('published_at'));

        if ($filters['category'] !== '') {
            $this->filterByPreferenceGroup($articles, $filters['category'], $filters['preference'] ?: null);
        }

        if ($filters['from'] !== '' || $filters['to'] !== '') {
            $column = $filters['date_basis'];
            if ($column === 'published_at') {
                $articles->whereNotNull('published_at');
            }
            if ($filters['from'] !== '') {
                $articles->where($column, '>=', DisplayTime::localDayStartUtc($filters['from']));
            }
            if ($filters['to'] !== '') {
                $articles->where($column, '<', DisplayTime::localDayEndExclusiveUtc($filters['to']));
            }
        }

        $queryFilters = $this->queryFilters($filters);

        return view('admin.articles.index', [
            'articles' => $articles->orderByDesc('created_at')->orderByDesc('id')->paginate(10)->appends($queryFilters),
            'filters' => $filters,
            'listingQuery' => $queryFilters,
            'preferenceGroups' => EducationalArticle::preferenceGroups(),
        ]);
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
        $publishing = $request->input('intent') === 'publish';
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

        try {
            $article->fill($data)->forceFill(['published_at' => $publishing ? now() : null])->save();
        } catch (QueryException $exception) {
            report($exception);

            return back()->withInput()->withErrors([
                'save' => 'The article could not be saved. Your entries are kept below. Try again; if this continues, ask your administrator to check the article migration and database connection.',
            ]);
        }

        return $publishing
            ? redirect()->route('admin.articles.index', $listingQuery)->with('status', 'Article published.')
            : redirect()->route('admin.articles.edit', ['article' => $article, ...$listingQuery])->with('status', 'Draft saved. Choose Publish only when the article is ready.');
    }

    public function publish(Request $request, EducationalArticle $article, ArticleEditor $editor, YouTubeVideoMetadata $videoMetadata): RedirectResponse
    {
        $listingQuery = $this->queryFilters($this->validatedListingFilters($request));
        // The index action publishes saved content; the editor submits current inputs via store/update.
        $editor->rejectImages($request->all());
        $data = [
            ...$article->only(['title', 'summary', 'body', 'takeaways', 'practical_example', 'youtube_urls', 'youtube_titles']),
            'preference_categories' => array_keys($article->article_preferences ?? []),
            'article_preferences' => $article->article_preferences ?? [],
            'references' => $article->referenceEntries(),
        ];
        $data['youtube_titles'] = $videoMetadata->resolveTitles($data['youtube_urls'] ?? [], $data['youtube_titles'] ?? []);
        $validator = $editor->validator($data, true, $article);
        if ($validator->fails()) {
            return redirect()->route('admin.articles.edit', ['article' => $article, ...$listingQuery])->withErrors($validator);
        }

        $article->forceFill(['published_at' => now()])->save();

        return redirect()->route('admin.articles.index', $listingQuery)->with('status', 'Article published.');
    }

    public function unpublish(Request $request, EducationalArticle $article, ArticleEditor $editor): RedirectResponse
    {
        $listingQuery = $this->queryFilters($this->validatedListingFilters($request));
        $editor->rejectImages($request->all());
        $article->forceFill(['published_at' => null])->save();

        return redirect()->route('admin.articles.index', $listingQuery)->with('status', 'Article unpublished and hidden from readers.');
    }

    /** @return array<string, mixed> */
    private function validatedListingFilters(Request $request): array
    {
        $groups = EducationalArticle::preferenceGroups();
        $validator = Validator::make($request->query(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'category' => ['sometimes', 'nullable', 'string', Rule::in(array_keys($groups))],
            'preference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'string', Rule::in(['all', 'draft', 'published'])],
            'date_basis' => ['sometimes', 'string', Rule::in(['created_at', 'updated_at', 'published_at'])],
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
