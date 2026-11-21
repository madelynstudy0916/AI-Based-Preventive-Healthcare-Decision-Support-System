<?php

namespace App\Services;

use App\Models\EducationalArticleReview;

class EducationalArticleReviewSummary
{
    public function get(): array
    {
        $summary = EducationalArticleReview::query()->selectRaw(
            'COUNT(*) AS review_count,
            AVG(rating) AS average_rating,
            COUNT(DISTINCT educational_article_id) AS articles_reviewed,
            SUM(CASE WHEN feedback_text IS NOT NULL AND feedback_text <> ? THEN 1 ELSE 0 END) AS written_feedback_count,
            SUM(CASE WHEN reviewed_at IS NULL THEN 1 ELSE 0 END) AS pending_count',
            [''],
        )->first();

        return [
            'reviewCount' => (int) $summary->review_count,
            'averageRating' => $summary->average_rating === null ? null : (float) $summary->average_rating,
            'articlesReviewed' => (int) $summary->articles_reviewed,
            'writtenFeedbackCount' => (int) $summary->written_feedback_count,
            'pendingCount' => (int) $summary->pending_count,
        ];
    }
}
