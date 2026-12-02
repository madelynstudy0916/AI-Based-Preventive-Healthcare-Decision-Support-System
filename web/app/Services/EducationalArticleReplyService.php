<?php

namespace App\Services;

use App\Mail\EducationalArticleReplyMail;
use App\Models\ArticleFeedbackReplyDelivery;
use App\Models\EducationalArticle;
use App\Models\EducationalArticleReview;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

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
        [$created, $deliveryId] = DB::transaction(function () use ($review, $admin, $response): array {
            $article = EducationalArticle::query()->whereKey($review->educational_article_id)->lockForUpdate()->first();
            if ($article === null) {
                throw ValidationException::withMessages(['reply' => 'This article is no longer available. No response was sent.']);
            }

            $lockedReview = EducationalArticleReview::query()
                ->whereKey($review->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReview->admin_response !== null || $lockedReview->admin_replied_at !== null) {
                return [false, null];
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
                return [false, null];
            }

            $recipient = User::query()->findOrFail($lockedReview->user_id);
            $articleId = $lockedReview->educational_article_id;
            $articleTitle = $article->title;
            $safeArticleTitle = filled($articleTitle) ? trim((string) $articleTitle) : 'CarePulse education article';
            $recipient->inAppNotifications()->firstOrCreate(
                ['deduplication_key' => "article-feedback-reply:{$lockedReview->id}"],
                [
                    'type' => 'article_feedback_replied',
                    'title' => 'CarePulse replied to your article feedback',
                    'message' => 'An administrator has replied to your feedback on “'.$safeArticleTitle.'”.',
                    'action_url' => route('education.private-feedback.show', $lockedReview->id),
                    'data' => [
                        'educational_article_id' => $articleId,
                        'educational_article_review_id' => $lockedReview->id,
                    ],
                ],
            );

            $eligible = $this->emailEligible($recipient)
                && $lockedReview->educationalArticle()->exists();
            $emailDelivery = ArticleFeedbackReplyDelivery::query()->firstOrCreate(
                ['review_id' => $lockedReview->id],
                [
                    'user_id' => $recipient->id,
                    'email_state' => $eligible ? 'pending' : 'cancelled',
                    'failure_code' => $eligible ? null : 'recipient_ineligible',
                ],
            );

            return [true, $emailDelivery->email_state === 'pending' ? (int) $emailDelivery->id : null];
        }, attempts: 3);

        if ($deliveryId !== null) {
            try {
                $this->deliverEmail($deliveryId);
            } catch (Throwable $exception) {
                Log::warning('Article feedback reply email delivery could not be completed.', [
                    'review_id' => $review->id,
                    'exception' => $exception::class,
                ]);
                $this->markDeliveryFailed($deliveryId, 'delivery_setup_failed');
            }
        }

        return $created;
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

    public function processPendingEmails(int $limit = 100): int
    {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('Use an article feedback email batch limit between 1 and 500.');
        }

        $ids = ArticleFeedbackReplyDelivery::query()
            ->where(function ($query): void {
                $query->where(function ($query): void {
                    $query->whereIn('email_state', ['pending', 'retryable'])
                        ->where(function ($query): void {
                            $query->whereNull('next_attempt_at')
                                ->orWhere('next_attempt_at', '<=', now())
                                ->orWhere('created_at', '<=', now()->subHours(ArticleFeedbackReplyDelivery::EMAIL_LIFETIME_HOURS));
                        });
                })->orWhere(function ($query): void {
                    $query->where('email_state', 'sending')
                        ->where(function ($query): void {
                            $query->whereNull('email_last_attempt_at')
                                ->orWhere('email_last_attempt_at', '<=', now()->subMinutes(ArticleFeedbackReplyDelivery::RESERVATION_MINUTES));
                        });
                });
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($ids as $id) {
            $this->deliverEmail((int) $id);
        }

        return $ids->count();
    }

    private function deliverEmail(int $deliveryId): void
    {
        $reservation = DB::transaction(function () use ($deliveryId): ?array {
            $delivery = ArticleFeedbackReplyDelivery::query()->whereKey($deliveryId)->lockForUpdate()->firstOrFail();
            if ($delivery->email_state === 'sending') {
                $started = $delivery->email_last_attempt_at;
                if ($started === null || $started->lte(now()->subMinutes(ArticleFeedbackReplyDelivery::RESERVATION_MINUTES))) {
                    $delivery->fill([
                        'email_state' => 'uncertain',
                        'email_failed_at' => now(),
                        'failure_code' => 'interrupted',
                        'next_attempt_at' => null,
                    ])->save();
                }

                return null;
            }
            if (! in_array($delivery->email_state, ['pending', 'retryable'], true)) {
                return null;
            }
            if ($delivery->created_at === null
                || $delivery->created_at->lte(now()->subHours(ArticleFeedbackReplyDelivery::EMAIL_LIFETIME_HOURS))) {
                $delivery->fill([
                    'email_state' => 'expired',
                    'email_failed_at' => now(),
                    'failure_code' => 'event_expired',
                    'next_attempt_at' => null,
                ])->save();

                return null;
            }
            if ($delivery->next_attempt_at !== null && $delivery->next_attempt_at->gt(now())) {
                return null;
            }
            if ($delivery->email_attempts >= ArticleFeedbackReplyDelivery::MAX_EMAIL_ATTEMPTS) {
                $delivery->fill([
                    'email_state' => 'failed',
                    'email_failed_at' => now(),
                    'failure_code' => 'attempt_limit',
                    'next_attempt_at' => null,
                ])->save();

                return null;
            }

            $review = EducationalArticleReview::query()->whereKey($delivery->review_id)->lockForUpdate()->first();
            $recipient = $review === null ? null : User::query()->find($review->user_id);
            if (! $this->replyIsAvailable($review, $recipient, (int) $delivery->user_id)) {
                $delivery->fill([
                    'email_state' => 'cancelled',
                    'failure_code' => 'source_unavailable',
                    'next_attempt_at' => null,
                ])->save();

                return null;
            }

            $delivery->fill([
                'email_state' => 'sending',
                'email_attempts' => $delivery->email_attempts + 1,
                'email_last_attempt_at' => now(),
                'next_attempt_at' => null,
                'failure_code' => null,
            ])->save();

            return [
                'delivery_id' => (int) $delivery->id,
                'attempt' => (int) $delivery->email_attempts,
                'review_id' => (int) $review->id,
                'user_id' => (int) $delivery->user_id,
                'email' => $recipient->email,
            ];
        });

        if ($reservation === null) {
            return;
        }

        try {
            $mail = $this->prepareEmail($reservation['review_id']);
        } catch (Throwable $exception) {
            $retry = $reservation['attempt'] < ArticleFeedbackReplyDelivery::MAX_EMAIL_ATTEMPTS;
            $nextAttemptAt = $retry
                ? now()->addMinutes($reservation['attempt'] === 1 ? 5 : 30)
                : null;
            $this->finishEmail(
                $reservation,
                $retry ? 'retryable' : 'failed',
                $retry ? 'preparation_failed' : 'preparation_exhausted',
                $nextAttemptAt,
            );
            Log::warning('Article feedback reply email preparation failed.', [
                'review_id' => $reservation['review_id'],
                'exception' => $exception::class,
            ]);

            return;
        }

        $ready = DB::transaction(function () use ($reservation): bool {
            $delivery = ArticleFeedbackReplyDelivery::query()->whereKey($reservation['delivery_id'])->lockForUpdate()->firstOrFail();
            if ($delivery->email_state !== 'sending' || $delivery->email_attempts !== $reservation['attempt']) {
                return false;
            }

            $review = EducationalArticleReview::query()->whereKey($reservation['review_id'])->lockForUpdate()->first();
            $recipient = $review === null ? null : User::query()->find($review->user_id);
            if (! $this->replyIsAvailable($review, $recipient, $reservation['user_id'])
                || $recipient->email !== $reservation['email']) {
                $delivery->fill([
                    'email_state' => 'cancelled',
                    'failure_code' => 'source_or_recipient_changed',
                    'next_attempt_at' => null,
                ])->save();

                return false;
            }

            return true;
        });

        if (! $ready) {
            return;
        }

        try {
            Mail::to($reservation['email'])->send($mail);
        } catch (Throwable $exception) {
            $this->finishEmail($reservation, 'uncertain', 'transport_uncertain');
            Log::warning('Article feedback reply email transport outcome is uncertain.', [
                'review_id' => $reservation['review_id'],
                'exception' => $exception::class,
            ]);

            return;
        }

        try {
            $this->finishEmail($reservation, 'sent', null);
        } catch (Throwable $exception) {
            Log::error('Could not record article feedback reply email acceptance.', [
                'review_id' => $reservation['review_id'],
                'exception' => $exception::class,
            ]);
        }
    }

    protected function prepareEmail(int $reviewId): EducationalArticleReplyMail
    {
        $review = EducationalArticleReview::query()
            ->with('educationalArticle')
            ->find($reviewId);
        $articleTitle = $review?->educationalArticle?->title;
        $safeArticleTitle = filled($articleTitle) ? trim((string) $articleTitle) : 'CarePulse education article';
        $mail = new EducationalArticleReplyMail(
            route('education.private-feedback.show', $reviewId),
            $safeArticleTitle,
        );
        $mail->render();

        return $mail;
    }

    private function finishEmail(
        array $reservation,
        string $state,
        ?string $failureCode,
        ?CarbonInterface $nextAttemptAt = null,
    ): void {
        DB::transaction(function () use ($reservation, $state, $failureCode, $nextAttemptAt): void {
            $delivery = ArticleFeedbackReplyDelivery::query()->whereKey($reservation['delivery_id'])
                ->lockForUpdate()->firstOrFail();
            if ($delivery->email_state !== 'sending' || $delivery->email_attempts !== $reservation['attempt']) {
                return;
            }

            $delivery->fill([
                'email_state' => $state,
                'email_sent_at' => $state === 'sent' ? now() : null,
                'email_failed_at' => $state === 'sent' ? null : now(),
                'failure_code' => $failureCode,
                'next_attempt_at' => $nextAttemptAt,
            ])->save();
        });
    }

    private function markDeliveryFailed(int $deliveryId, string $failureCode): void
    {
        try {
            ArticleFeedbackReplyDelivery::query()->whereKey($deliveryId)
                ->whereIn('email_state', ['pending', 'sending'])
                ->update([
                    'email_state' => 'failed',
                    'email_failed_at' => now(),
                    'failure_code' => $failureCode,
                    'updated_at' => now(),
                ]);
        } catch (Throwable $exception) {
            Log::error('Could not record an article feedback reply email failure.', [
                'delivery_id' => $deliveryId,
                'exception' => $exception::class,
            ]);
        }
    }

    private function replyIsAvailable(
        ?EducationalArticleReview $review,
        ?User $recipient,
        ?int $expectedUserId = null,
    ): bool {
        return $review !== null && ($expectedUserId === null || (int) $review->user_id === $expectedUserId)
            && $this->emailEligible($recipient)
            && $review->admin_response !== null && $review->admin_replied_at !== null
            && $review->educationalArticle()->exists();
    }

    private function emailEligible(?User $recipient): bool
    {
        return $recipient !== null && (bool) $recipient->is_active && ! $recipient->isAdmin()
            && $recipient->hasVerifiedEmail() && filled($recipient->email);
    }
}
