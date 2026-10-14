<?php

namespace App\Http\Controllers;

use App\Models\EducationalArticle;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EducationalArticleController extends Controller
{
    private const MAX_ARTICLE_IMAGE_SIZE_KILOBYTES = 10240;

    private const MAX_SUPPORTING_IMAGES = 10;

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
        $article = DB::transaction(function () use ($request): EducationalArticle {
            $article = EducationalArticle::create($this->validatedArticle($request));
            $this->syncMedia($request, $article);

            return $article;
        });

        return redirect()
            ->route('admin.articles.edit', $article)
            ->with('status', 'Draft saved. Review the article and choose Publish only when it is ready.');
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
        DB::transaction(function () use ($request, $article): void {
            $article->update($this->validatedArticle($request, $article));
            $this->syncMedia($request, $article);
            $article->forceFill(['published_at' => null])->save();
        });

        return redirect()
            ->route('admin.articles.edit', $article)
            ->with('status', 'Draft saved. Choose Publish only when the article is ready.');
    }

    public function publish(EducationalArticle $article): RedirectResponse
    {
        $this->validatePublishRequirements($article);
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
     * @return array<string, mixed>
     */
    private function validatedArticle(Request $request, ?EducationalArticle $article = null): array
    {
        $publishingRequirements = $article?->isPublished() ?? false;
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
            'takeaways' => ['nullable', 'array', 'max:3'],
            'takeaways.*' => ['nullable', 'string', 'max:240'],
            'practical_example' => ['nullable', 'string', 'max:2000'],
            'source_name' => [$publishingRequirements ? 'required' : 'nullable', 'string', 'max:180'],
            'source_url' => [$publishingRequirements ? 'required' : 'nullable', 'url:http,https', 'max:2048'],
            'reviewed_at' => [$publishingRequirements ? 'required' : 'nullable', 'date'],
            'cover_image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.self::MAX_ARTICLE_IMAGE_SIZE_KILOBYTES,
            ],
            'cover_image_alt' => ['nullable', 'string', 'max:250'],
            'remove_cover_image' => ['nullable', 'boolean'],
            'supporting_images' => ['nullable', 'array', 'max:'.self::MAX_SUPPORTING_IMAGES],
            'supporting_images.*' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.self::MAX_ARTICLE_IMAGE_SIZE_KILOBYTES,
            ],
            'supporting_image_alts' => ['nullable', 'array', 'max:'.self::MAX_SUPPORTING_IMAGES],
            'supporting_image_alts.*' => ['nullable', 'string', 'max:250'],
            'existing_supporting_image_alts' => ['nullable', 'array', 'max:'.self::MAX_SUPPORTING_IMAGES],
            'existing_supporting_image_alts.*' => ['nullable', 'string', 'max:250'],
            'remove_supporting_images' => ['nullable', 'array', 'max:'.self::MAX_SUPPORTING_IMAGES],
            'remove_supporting_images.*' => ['integer', 'min:0'],
            'youtube_urls' => ['nullable', 'array', 'max:3'],
            'youtube_urls.*' => ['nullable', 'string', 'url:http,https', 'max:2048'],
        ]);

        $this->validateYoutubeUrls($validated['youtube_urls'] ?? []);
        $this->validateImageAlts($request, $validated, $article);
        $this->validateSupportingImageCount($request, $article);

        $allowedPreferences = $validated['category'] === 'diet'
            ? User::FOOD_PATTERNS
            : User::MOVEMENT_INTERESTS;

        $targetPreference = $validated['target_preference'] ?? null;
        if ($targetPreference !== null && ! array_key_exists($targetPreference, $allowedPreferences)) {
            throw ValidationException::withMessages([
                'target_preference' => 'Choose a preference that matches the selected article category.',
            ]);
        }

        $data = [
            ...$validated,
            'target_preference' => $targetPreference,
            'takeaways' => array_values(array_filter(
                $validated['takeaways'] ?? $article?->takeaways ?? [],
                static fn ($value): bool => is_string($value) && trim($value) !== '',
            )),
            'youtube_urls' => array_values(array_filter(
                $validated['youtube_urls'] ?? $article?->youtube_urls ?? [],
                static fn ($value): bool => is_string($value) && trim($value) !== '',
            )),
        ];

        unset(
            $data['cover_image'],
            $data['cover_image_alt'],
            $data['remove_cover_image'],
            $data['supporting_images'],
            $data['supporting_image_alts'],
            $data['existing_supporting_image_alts'],
            $data['remove_supporting_images'],
        );

        return $data;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function validateImageAlts(
        Request $request,
        array $validated,
        ?EducationalArticle $article,
    ): void {
        if ($request->hasFile('cover_image') && trim((string) ($validated['cover_image_alt'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'cover_image_alt' => 'Add descriptive alt text for the cover image.',
            ]);
        }

        if (
            $article?->cover_image_path !== null
            && ! $request->boolean('remove_cover_image')
            && ! $request->hasFile('cover_image')
            && trim((string) ($validated['cover_image_alt'] ?? $article->cover_image_alt)) === ''
        ) {
            throw ValidationException::withMessages([
                'cover_image_alt' => 'Add descriptive alt text for the cover image.',
            ]);
        }

        foreach ($this->supportingUploads($request) as $index => $_file) {
            if (trim((string) ($validated['supporting_image_alts'][$index] ?? '')) === '') {
                throw ValidationException::withMessages([
                    "supporting_image_alts.{$index}" => 'Add descriptive alt text for this image.',
                ]);
            }
        }

        $removed = array_map('intval', $request->input('remove_supporting_images', []));
        foreach ($article?->supporting_images ?? [] as $index => $image) {
            if (
                ! in_array($index, $removed, true)
                && trim((string) ($validated['existing_supporting_image_alts'][$index] ?? $image['alt'] ?? '')) === ''
            ) {
                throw ValidationException::withMessages([
                    "existing_supporting_image_alts.{$index}" => 'Add descriptive alt text or remove this image.',
                ]);
            }
        }
    }

    private function validateSupportingImageCount(Request $request, ?EducationalArticle $article): void
    {
        $existing = $article?->supporting_images ?? [];
        $removed = array_map('intval', $request->input('remove_supporting_images', []));
        $remainingCount = count(array_diff(array_keys($existing), $removed));
        $newCount = count($this->supportingUploads($request));

        if ($remainingCount + $newCount > self::MAX_SUPPORTING_IMAGES) {
            throw ValidationException::withMessages([
                'supporting_images' => 'An article can have no more than 10 supporting images.',
            ]);
        }
    }

    /**
     * @param  array<int, mixed>  $urls
     */
    private function validateYoutubeUrls(array $urls): void
    {
        foreach ($urls as $index => $url) {
            if ($url === null || trim((string) $url) === '') {
                continue;
            }

            $parts = parse_url((string) $url);
            $host = strtolower($parts['host'] ?? '');
            $scheme = strtolower($parts['scheme'] ?? '');
            $path = trim($parts['path'] ?? '', '/');
            $videoId = '';

            if (! in_array($scheme, ['http', 'https'], true)) {
                $videoId = '';
            } elseif ($host === 'youtu.be') {
                $videoId = $path;
            } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
                if ($path === 'watch') {
                    parse_str($parts['query'] ?? '', $query);
                    $videoId = $query['v'] ?? '';
                } elseif (preg_match('~^(?:embed|shorts)/([A-Za-z0-9_-]{11})$~', $path, $matches)) {
                    $videoId = $matches[1];
                }
            }

            if (preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId) !== 1) {
                throw ValidationException::withMessages([
                    "youtube_urls.{$index}" => 'Enter a valid YouTube video link.',
                ]);
            }
        }
    }

    private function validatePublishRequirements(EducationalArticle $article): void
    {
        validator($article->only(['source_name', 'source_url', 'reviewed_at']), [
            'source_name' => ['required', 'string', 'max:180'],
            'source_url' => ['required', 'url:http,https', 'max:2048'],
            'reviewed_at' => ['required', 'date'],
        ])->validate();
    }

    private function syncMedia(Request $request, EducationalArticle $article): void
    {
        $disk = Storage::disk('public');
        $pathsToDelete = [];
        $coverPath = $article->cover_image_path;
        $coverAlt = $article->cover_image_alt;
        $newCover = $request->file('cover_image');

        if ($newCover !== null || $request->boolean('remove_cover_image')) {
            if ($coverPath !== null) {
                $pathsToDelete[] = $coverPath;
            }

            $coverPath = null;
            $coverAlt = null;
        } elseif ($coverPath !== null && $request->has('cover_image_alt')) {
            $coverAlt = trim((string) $request->input('cover_image_alt'));
        }

        $images = $article->supporting_images ?? [];
        $updatedImages = [];
        $newPaths = [];
        $removed = array_map('intval', $request->input('remove_supporting_images', []));
        $updatedAlts = $request->input('existing_supporting_image_alts', []);

        foreach ($images as $index => $image) {
            if (in_array($index, $removed, true)) {
                $pathsToDelete[] = $image['path'];

                continue;
            }

            if (array_key_exists($index, $updatedAlts)) {
                $image['alt'] = trim((string) $updatedAlts[$index]);
            }
            $updatedImages[] = $image;
        }

        try {
            if ($newCover !== null) {
                $coverPath = $this->storeArticleImage(
                    $newCover,
                    "educational-articles/{$article->id}/cover",
                    'cover_image',
                );
                $newPaths[] = $coverPath;
                $coverAlt = trim((string) $request->input('cover_image_alt'));
            }

            foreach ($this->supportingUploads($request) as $index => $file) {
                $path = $this->storeArticleImage(
                    $file,
                    "educational-articles/{$article->id}/supporting",
                    "supporting_images.{$index}",
                );
                $newPaths[] = $path;
                $updatedImages[] = [
                    'path' => $path,
                    'alt' => trim((string) $request->input("supporting_image_alts.{$index}")),
                ];
            }
        } catch (\Throwable $exception) {
            if ($newPaths !== [] && ! $disk->delete($newPaths)) {
                throw new \RuntimeException(
                    'An image upload failed and temporary uploaded files could not be cleaned up.',
                    previous: $exception,
                );
            }

            throw $exception;
        }

        $article->forceFill([
            'cover_image_path' => $coverPath,
            'cover_image_alt' => $coverAlt,
            'supporting_images' => $updatedImages,
        ])->save();

        if ($pathsToDelete !== []) {
            if (! $disk->delete($pathsToDelete)) {
                throw new \RuntimeException('One or more article images could not be removed from storage.');
            }
        }
    }

    private function storeArticleImage(
        UploadedFile $file,
        string $directory,
        string $field,
    ): string {
        $path = $file->store($directory, 'public');

        if (! is_string($path)) {
            throw ValidationException::withMessages([
                $field => 'The image could not be saved. Check the server upload directory and try again.',
            ]);
        }

        return $path;
    }

    /**
     * @return array<int|string, UploadedFile>
     */
    private function supportingUploads(Request $request): array
    {
        $files = $request->file('supporting_images', []);

        if (! is_array($files)) {
            return [];
        }

        return array_filter(
            $files,
            static fn ($file): bool => $file instanceof UploadedFile && $file->isValid(),
        );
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
