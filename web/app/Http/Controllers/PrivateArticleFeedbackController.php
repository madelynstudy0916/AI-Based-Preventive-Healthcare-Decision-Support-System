<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PrivateArticleFeedbackController extends Controller
{
    public function show(Request $request, int $reviewId): View|RedirectResponse
    {
        $user = $request->user();
        $notification = $user->inAppNotifications()
            ->where('type', 'article_feedback_replied')
            ->where('deduplication_key', "article-feedback-reply:{$reviewId}")
            ->firstOrFail();
        $review = $user->educationalArticleReviews()
            ->with('educationalArticle')
            ->whereKey($reviewId)
            ->first();

        if ($review === null || $review->educationalArticle === null || $review->admin_response === null) {
            return view('education.private-feedback-unavailable');
        }

        if ($review->educationalArticle->isPublished()) {
            return redirect()->to(route('education.show', $review->educationalArticle).'#my-review-admin-response');
        }

        return view('education.private-feedback', compact('review', 'notification'));
    }

}
