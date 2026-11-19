<?php

namespace App\Http\Controllers;

use App\Models\EducationalArticle;
use App\Models\EducationalArticleReview;
use App\Services\EducationalArticleReplyService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EducationalArticleReviewController extends Controller
{
    public function store(Request $request, EducationalArticle $article): RedirectResponse|JsonResponse
    {
        abort_unless($article->isPublished(), 404);

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'feedback_text' => ['nullable', 'string', 'max:1000'],
        ]);
        $feedback = trim($data['feedback_text'] ?? '');

        $reviews = $request->user()->educationalArticleReviews();

        if ($reviews->where('educational_article_id', $article->id)->exists()) {
            return $this->duplicateReviewResponse($request, $article);
        }

        try {
            $review = $reviews->create([
                'educational_article_id' => $article->id,
                'rating' => $data['rating'],
                'feedback_text' => $feedback !== '' ? $feedback : null,
                'reviewed_at' => null,
            ]);
        } catch (QueryException $exception) {
            if (! $this->isDuplicateReviewException($exception)) {
                throw $exception;
            }

            return $this->duplicateReviewResponse($request, $article);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Thank you for reviewing this article. Your review has been submitted successfully.',
                'review' => [
                    'rating' => $review->rating,
                    'feedback_text' => $review->feedback_text,
                    'created_at' => $review->created_at->toIso8601String(),
                ],
            ], 201);
        }

        return redirect()->route('education.show', $article)->with('review_status', 'Thank you for reviewing this article. Your review has been submitted successfully.');
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'article' => ['nullable', 'integer', Rule::exists('educational_articles', 'id')],
            'status' => ['nullable', Rule::in(['pending', 'reviewed'])],
            'reply_status' => ['nullable', Rule::in(['not_replied', 'replied'])],
        ]);

        $query = EducationalArticleReview::query()->with(['educationalArticle', 'user']);
        if (! empty($filters['article'])) {
            $query->where('educational_article_id', $filters['article']);
        }
        if (($filters['status'] ?? null) === 'pending') {
            $query->whereNull('reviewed_at');
        } elseif (($filters['status'] ?? null) === 'reviewed') {
            $query->whereNotNull('reviewed_at');
        }
        if (($filters['reply_status'] ?? null) === 'not_replied') {
            $query->whereNull('admin_replied_at');
        } elseif (($filters['reply_status'] ?? null) === 'replied') {
            $query->whereNotNull('admin_replied_at');
        }

        $reviews = $query->latest()->paginate(20)->withQueryString();
        $reviewCount = EducationalArticleReview::count();
        $averageRating = EducationalArticleReview::avg('rating');
        $writtenFeedbackCount = EducationalArticleReview::whereNotNull('feedback_text')->where('feedback_text', '<>', '')->count();
        $pendingCount = EducationalArticleReview::whereNull('reviewed_at')->count();
        $articles = EducationalArticle::query()->orderBy('title')->get(['id', 'title']);
        $selectedArticle = ! empty($filters['article'])
            ? EducationalArticle::withCount('reviews')->withAvg('reviews', 'rating')->find($filters['article'])
            : null;

        return view('admin.article-feedback.index', compact(
            'reviews', 'reviewCount', 'averageRating', 'writtenFeedbackCount', 'pendingCount', 'articles', 'selectedArticle', 'filters',
        ));
    }

    public function show(EducationalArticleReview $review): View
    {
        $review->load(['educationalArticle', 'user', 'adminReplier']);

        return view('admin.article-feedback.show', [
            'review' => $review,
            'templates' => EducationalArticleReplyService::TEMPLATES,
            'maxReplyLength' => EducationalArticleReplyService::MAX_REPLY_LENGTH,
        ]);
    }

    public function reply(Request $request, EducationalArticleReview $review, EducationalArticleReplyService $replies): RedirectResponse
    {
        $data = $request->validate([
            'template' => ['required', Rule::in(array_keys(EducationalArticleReplyService::TEMPLATES))],
            'reply_text' => ['required', 'string', 'max:'.EducationalArticleReplyService::MAX_REPLY_LENGTH],
            'safety_acknowledged' => ['accepted'],
            'send_confirmed' => ['accepted'],
        ], [
            'reply_text.required' => 'Write a reply before sending it.',
            'safety_acknowledged.accepted' => 'Confirm that the reply is general and educational before sending.',
            'send_confirmed.accepted' => 'Confirm before sending the one-time response.',
        ]);

        $replyText = trim($data['reply_text']);
        if ($replyText === '') {
            return back()->withInput()->withErrors(['reply_text' => 'Write a reply before sending it.']);
        }

        try {
            $sent = $replies->send($review, $request->user(), $replyText);
        } catch (QueryException $exception) {
            if ($replies->isDuplicateReplyException($exception)) {
                return back()->withInput()->withErrors(['reply' => 'A response has already been sent for this review.']);
            }

            report($exception);

            return back()->withInput()->withErrors([
                'reply' => 'The response could not be saved. No notification was sent. Please try again or contact support.',
            ]);
        }

        if (! $sent) {
            return back()->withInput()->withErrors(['reply' => 'A response has already been sent for this review.']);
        }

        return redirect()->route('admin.article-feedback.show', $review)
            ->with('status', 'The private response was sent to the review author.');
    }

    public function markReviewed(EducationalArticleReview $review): RedirectResponse
    {
        $review->forceFill(['reviewed_at' => now()])->save();

        return back()->with('status', 'Feedback marked as reviewed.');
    }

    private function duplicateReviewResponse(Request $request, EducationalArticle $article): RedirectResponse|JsonResponse
    {
        $message = 'You have already reviewed this article. Each user can submit only one review per article.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'already_submitted' => true], 409);
        }

        return redirect()->route('education.show', $article)->withErrors([
            'review' => $message,
        ], 'review');
    }

    private function isDuplicateReviewException(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        if ($sqlState === '23505') {
            return true;
        }

        $message = strtolower($exception->getMessage());

        return $sqlState === '23000'
            && str_contains($message, 'educational_article_reviews')
            && str_contains($message, 'educational_article_id')
            && str_contains($message, 'user_id')
            && str_contains($message, 'unique');
    }
}
