<?php

namespace App\Services;

use App\Models\EducationalArticleReview;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class EducationalArticleReplyService
{
    public const MAX_REPLY_LENGTH = 2000;

    /** @var array<string, array{label: string, content: string}> */
    public const TEMPLATES = [
        'appreciation' => [
            'label' => 'Appreciation',
            'content' => 'Thank you for sharing your feedback. We appreciate you taking the time to help us improve our health education content.',
        ],
        'suggestion_received' => [
            'label' => 'Suggestion Received',
            'content' => 'Thank you for your suggestion. We have recorded it for consideration as we review and improve our educational content.',
        ],
        'content_concern' => [
            'label' => 'Content Concern',
            'content' => 'Thank you for bringing this concern to our attention. Our Education Team will review the content and make any appropriate updates.',
        ],
        'general_health_enquiry' => [
            'label' => 'General Health Enquiry',
            'content' => 'Thank you for your question. CarePulse provides general educational information only; for advice about your personal health, please consult a qualified healthcare professional.',
        ],
        'custom' => [
            'label' => 'Custom Reply',
            'content' => '',
        ],
    ];

    /**
     * Saves one official response and its notification atomically.
     *
     * Returns false if another request has already replied to this review.
     * The recipient is always resolved from the persisted review row.
     */
    public function send(EducationalArticleReview $review, User $admin, string $response): bool
    {
        return DB::transaction(function () use ($review, $admin, $response): bool {
            $lockedReview = EducationalArticleReview::query()
                ->whereKey($review->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReview->admin_response !== null || $lockedReview->admin_replied_at !== null) {
                return false;
            }

            $now = now();
            $updated = EducationalArticleReview::query()
                ->whereKey($lockedReview->id)
                ->whereNull('admin_response')
                ->whereNull('admin_replied_at')
                ->update([
                    'admin_response' => $response,
                    'admin_replied_by' => $admin->id,
                    'admin_replied_at' => $now,
                    'reviewed_at' => $lockedReview->reviewed_at ?? $now,
                ]);

            if ($updated !== 1) {
                return false;
            }

            $recipient = User::query()->findOrFail($lockedReview->user_id);
            $articleId = $lockedReview->educational_article_id;
            $recipient->inAppNotifications()->firstOrCreate(
                ['deduplication_key' => "article-feedback-reply:{$lockedReview->id}"],
                [
                    'type' => 'article_feedback_replied',
                    'title' => 'New Response to Your Article Feedback',
                    'message' => 'The CarePulse Education Team has responded to your article feedback.',
                    'action_url' => route('education.private-feedback.show', $lockedReview->id),
                    'data' => [
                        'educational_article_id' => $articleId,
                        'educational_article_review_id' => $lockedReview->id,
                    ],
                ],
            );

            return true;
        }, attempts: 3);
    }

    public function isDuplicateReplyException(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $message = strtolower($exception->getMessage());

        return in_array($sqlState, ['23505', '23000'], true)
            && str_contains($message, 'in_app_notifications')
            && (str_contains($message, 'deduplication_key') || str_contains($message, 'user_id_deduplication_key'))
            && str_contains($message, 'unique');
    }
}
