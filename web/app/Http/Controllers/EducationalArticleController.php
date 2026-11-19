<?php

namespace App\Http\Controllers;

use App\Models\EducationalArticle;
use App\Models\User;
use App\Services\ArticleEditor;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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

        return view('education.show', compact('article', 'myReview'));
    }

    private function hasReplyNotificationForArticle(Request $request, int $articleId): bool
    {
        return $request->user()->inAppNotifications()
            ->where('type', 'article_feedback_replied')
            ->whereJsonContains('data->educational_article_id', $articleId)
            ->exists();
    }

    public function manage(): View
    {
        return view('admin.articles.index', ['articles' => EducationalArticle::latest()->paginate(10)]);
    }

    public function create(): View
    {
        return view('admin.articles.create', ['preferenceGroups' => EducationalArticle::preferenceGroups()]);
    }

    public function edit(EducationalArticle $article): View
    {
        return view('admin.articles.edit', [
            'article' => $article,
            'preferenceGroups' => EducationalArticle::preferenceGroups(),
        ]);
    }

    public function store(Request $request, ArticleEditor $editor): RedirectResponse
    {
        return $this->save($request, new EducationalArticle, $editor);
    }

    public function update(Request $request, EducationalArticle $article, ArticleEditor $editor): RedirectResponse
    {
        return $this->save($request, $article, $editor);
    }

    private function save(Request $request, EducationalArticle $article, ArticleEditor $editor): RedirectResponse
    {
        $publishing = $request->input('intent') === 'publish';
        $data = $editor->validate($request->all(), $publishing);

        try {
            $article->fill($data)->forceFill(['published_at' => $publishing ? now() : null])->save();
        } catch (QueryException $exception) {
            report($exception);

            return back()->withInput()->withErrors([
                'save' => 'The article could not be saved. Your entries are kept below. Try again; if this continues, ask your administrator to check the article migration and database connection.',
            ]);
        }

        return $publishing
            ? redirect()->route('admin.articles.index')->with('status', 'Article published.')
            : redirect()->route('admin.articles.edit', $article)->with('status', 'Draft saved. Choose Publish only when the article is ready.');
    }

    public function publish(Request $request, EducationalArticle $article, ArticleEditor $editor): RedirectResponse
    {
        // The index action publishes saved content; the editor submits current inputs via store/update.
        $editor->rejectImages($request->all());
        $data = [
            ...$article->only(['title', 'summary', 'body', 'takeaways', 'practical_example', 'youtube_urls']),
            'preference_categories' => array_keys($article->article_preferences ?? []),
            'article_preferences' => $article->article_preferences ?? [],
            'references' => $article->referenceEntries(),
        ];
        $validator = $editor->validator($data, true);
        if ($validator->fails()) {
            return redirect()->route('admin.articles.edit', $article)->withErrors($validator);
        }

        $article->forceFill(['published_at' => now()])->save();

        return redirect()->route('admin.articles.index')->with('status', 'Article published.');
    }

    public function unpublish(Request $request, EducationalArticle $article, ArticleEditor $editor): RedirectResponse
    {
        $editor->rejectImages($request->all());
        $article->forceFill(['published_at' => null])->save();

        return redirect()->route('admin.articles.index')->with('status', 'Article unpublished and hidden from readers.');
    }
}
