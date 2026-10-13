<?php

namespace App\Http\Controllers;

use App\Models\EducationalArticle;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EducationalArticleController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $articles = EducationalArticle::published()
            ->latest('published_at')
            ->paginate(10);
        $dietArticles = EducationalArticle::published()
            ->forPreference('diet', $user->food_pattern)
            ->latest('published_at')
            ->limit(6)
            ->get();
        $activityArticles = EducationalArticle::published()
            ->forPreference('activity', $user->movement_interest)
            ->latest('published_at')
            ->limit(6)
            ->get();

        return view('education.index', [
            'articles' => $articles,
            'dietArticles' => $dietArticles,
            'activityArticles' => $activityArticles,
            'foodPattern' => $user->food_pattern,
            'movementInterest' => $user->movement_interest,
            'foodPatternLabel' => User::FOOD_PATTERNS[$user->food_pattern ?? 'no_preference'],
            'movementInterestLabel' => User::MOVEMENT_INTERESTS[$user->movement_interest ?? 'no_preference'],
        ]);
    }

    public function show(EducationalArticle $article): View
    {
        $article = EducationalArticle::published()->findOrFail($article->id);

        return view('education.show', compact('article'));
    }

    public function manage(): View
    {
        $articles = EducationalArticle::query()
            ->latest()
            ->paginate(10);

        return view('admin.articles.index', compact('articles'));
    }

    public function create(): View
    {
        return view('admin.articles.create', $this->formOptions());
    }

    public function store(Request $request): RedirectResponse
    {
        EducationalArticle::create($this->validatedArticle($request));

        return redirect()
            ->route('admin.articles.index')
            ->with('status', 'Article saved as a draft.');
    }

    public function edit(EducationalArticle $article): View
    {
        return view('admin.articles.edit', [
            'article' => $article,
            ...$this->formOptions(),
        ]);
    }

    public function update(Request $request, EducationalArticle $article): RedirectResponse
    {
        $article->update($this->validatedArticle($request));

        return redirect()
            ->route('admin.articles.index')
            ->with('status', 'Article updated.');
    }

    public function publish(EducationalArticle $article): RedirectResponse
    {
        $article->forceFill(['published_at' => now()])->save();

        return redirect()
            ->route('admin.articles.index')
            ->with('status', 'Article published.');
    }

    public function unpublish(EducationalArticle $article): RedirectResponse
    {
        $article->forceFill(['published_at' => null])->save();

        return redirect()
            ->route('admin.articles.index')
            ->with('status', 'Article unpublished and hidden from readers.');
    }

    /**
     * @return array{title: string, summary: string, body: string, category: string, target_preference: ?string}
     */
    private function validatedArticle(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'summary' => ['required', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:50000'],
            'category' => ['required', 'string', Rule::in(array_keys(EducationalArticle::CATEGORIES))],
            'target_preference' => [
                'nullable',
                'string',
                Rule::in(array_merge(
                    array_keys(User::FOOD_PATTERNS),
                    array_keys(User::MOVEMENT_INTERESTS),
                )),
            ],
        ]);

        $allowedPreferences = $validated['category'] === 'diet'
            ? User::FOOD_PATTERNS
            : User::MOVEMENT_INTERESTS;

        $targetPreference = $validated['target_preference'] ?? null;
        if ($targetPreference !== null && ! array_key_exists($targetPreference, $allowedPreferences)) {
            throw ValidationException::withMessages([
                'target_preference' => 'Choose a preference that matches the selected article category.',
            ]);
        }

        return [...$validated, 'target_preference' => $targetPreference];
    }

    /**
     * @return array{
     *     categories: array<string, string>,
     *     foodPatterns: array<string, string>,
     *     movementInterests: array<string, string>
     * }
     */
    private function formOptions(): array
    {
        return [
            'categories' => EducationalArticle::CATEGORIES,
            'foodPatterns' => User::FOOD_PATTERNS,
            'movementInterests' => User::MOVEMENT_INTERESTS,
        ];
    }
}
