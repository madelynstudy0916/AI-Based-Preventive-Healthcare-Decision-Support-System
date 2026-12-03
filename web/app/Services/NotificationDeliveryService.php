<?php

namespace App\Services;

use App\Mail\RoutineNotificationMail;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Support\NotificationContent;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use LogicException;
use Throwable;

class NotificationDeliveryService
{
    private const TYPES = [
        'daily_activity_reminder' => ['daily_activity_reminders_enabled', 'Your CarePulse activity reminder'],
        'monthly_health_summary' => ['monthly_summaries_enabled', 'Your CarePulse monthly review'],
        'education_update' => ['education_notifications_enabled', 'New CarePulse article'],
        'assessment_follow_up' => ['assessment_followups_enabled', 'Your CarePulse follow-up reminder'],
    ];

    public function __construct(private readonly NotificationDeliveryStore $store) {}

    public function create(User $user, string $type, string $key, ?string $sourceType = null, ?int $sourceId = null): ?NotificationDelivery
    {
        if (! config('notifications.routine_delivery_enabled', false)) {
            return null;
        }

        if (! isset(self::TYPES[$type]) || ! preg_match('/\A[A-Za-z0-9:_-]{1,190}\z/', $key)) {
            throw new InvalidArgumentException('Use a supported routine notification type and a stable event identifier.');
        }
        if (($sourceType === null) !== ($sourceId === null)
            || ($sourceType !== null && (! in_array($sourceType, ['health_record', 'educational_article', 'prediction_result'], true) || $sourceId < 1))) {
            throw new InvalidArgumentException('Use a supported source type and positive source identifier together.');
        }

        return $this->store->forUser((int) $user->id, function (User $freshUser) use ($type, $key, $sourceType, $sourceId) {
            $event = new NotificationDelivery(['user_id' => $freshUser->id, 'type' => $type,
                'deduplication_key' => $key, 'source_type' => $sourceType, 'source_id' => $sourceId]);
            if (! $this->eligible($freshUser, $type) || ! $this->store->deliveryIsAvailable($freshUser, $event)) {
                return null;
            }

            $delivery = $this->store->firstOrCreate($freshUser, $type, $key, $sourceType, $sourceId);
            if ($delivery->source_type !== $sourceType || $delivery->source_id !== $sourceId) {
                throw new InvalidArgumentException('A delivery event identifier cannot be reused for a different source.');
            }
            if ($delivery->in_app_state !== 'created') {
                $notification = $this->store->createInApp($freshUser, $delivery, $this->contentFor($delivery));
                $delivery->fill([
                    'in_app_notification_id' => $notification->id,
                    'in_app_state' => 'created',
                    'in_app_created_at' => now(),
                ]);
                $this->store->save($delivery);
            }

            return $delivery;
        });
    }

    public function sendEmail(User $user, int $deliveryId): string
    {
        if (! config('notifications.routine_delivery_enabled', false) || ! config('notifications.routine_email_enabled', false)) {
            return 'disabled';
        }
        if ($this->store->inTransaction()) {
            throw new LogicException('Call routine email delivery outside database transactions.');
        }

        $reservation = $this->store->forUser((int) $user->id, function (User $freshUser) use ($deliveryId) {
            $delivery = $this->store->find($freshUser, $deliveryId);
            if ($delivery->email_state === 'sending') {
                // A lost process may have reached SMTP. Never automatically reclaim its send.
                if ($this->reservationExpired($delivery)) {
                    return $this->interrupt($delivery);
                }

                return $delivery->email_state;
            }
            if ($delivery->type === 'assessment_follow_up' && $delivery->email_state === 'in_app_only') {
                $delivery->email_state = 'pending';
                $this->store->save($delivery);
            }
            if (! in_array($delivery->email_state, ['pending', 'retryable'], true)) {
                return $delivery->email_state;
            }
            if (! $this->eligible($freshUser, $delivery->type)) {
                return $this->cancel($delivery);
            }
            // Bound pending work without generating a stale-email backlog.
            if ($delivery->created_at === null || $delivery->created_at->lte(now()->subHours(NotificationDelivery::EMAIL_LIFETIME_HOURS))) {
                $delivery->fill(['email_state' => 'expired', 'email_slot_date' => null, 'next_attempt_at' => null, 'failure_code' => 'event_expired']);
                $this->store->save($delivery);

                return 'expired';
            }
            if (! $this->store->deliveryIsAvailable($freshUser, $delivery)) {
                return $this->cancel($delivery);
            }
            if ($delivery->email_attempts >= NotificationDelivery::MAX_EMAIL_ATTEMPTS) {
                $delivery->fill(['email_state' => 'failed', 'failure_code' => 'attempt_limit', 'next_attempt_at' => null, 'email_slot_date' => null]);
                $this->store->save($delivery);

                return 'failed';
            }
            if (! $delivery->canAttemptEmail(now())) {
                return 'deferred';
            }

            $date = now()->setTimezone(config('app.display_timezone'))->format('Y-m-d');
            $delivery->fill([
                'email_state' => 'sending',
                'email_attempts' => $delivery->email_attempts + 1,
                'email_last_attempt_at' => now(),
                'email_slot_date' => $date,
                'next_attempt_at' => null,
                'failure_code' => null,
            ]);
            $this->store->save($delivery);

            return [clone $delivery, $freshUser->email];
        });

        if (is_string($reservation)) {
            return $reservation;
        }
        [$delivery, $email] = $reservation;

        // Rendering is the only automatically retryable stage; transport has not been called.
        try {
            $mail = $this->prepareEmail($delivery);
        } catch (Throwable) {
            return $this->finish($user, $delivery, 'preparation_failed');
        }

        // Recheck opt-out/source removal after rendering and immediately before transport.
        $blockedState = $this->store->forUser((int) $user->id, function (User $freshUser) use ($delivery, $email) {
            $current = $this->store->find($freshUser, $delivery->id);
            if ($current->email_state !== 'sending' || $current->email_attempts !== $delivery->email_attempts) {
                return $current->email_state;
            }
            // A slow or resumed worker cannot send using an old lease or yesterday's slot.
            if ($this->reservationExpired($current)) {
                return $this->interrupt($current);
            }
            if (! config('notifications.routine_delivery_enabled', false) || ! config('notifications.routine_email_enabled', false)) {
                return $this->cancel($current, 'delivery_disabled');
            }
            if ($freshUser->email !== $email || ! $this->eligible($freshUser, $current->type)
                || ! $this->store->deliveryIsAvailable($freshUser, $current)) {
                return $this->cancel($current);
            }

            return null;
        });
        if ($blockedState !== null) {
            return $blockedState;
        }

        // SMTP runs outside every store transaction. A crash leaves a durable 'sending' record.
        try {
            Mail::to($email)->send($mail);
        } catch (Throwable) {
            return $this->finish($user, $delivery, 'transport_uncertain');
        }

        // A tracking failure after acceptance must propagate; it must never retry SMTP here.
        return $this->finish($user, $delivery, null);
    }

    protected function contentFor(NotificationDelivery $delivery): NotificationContent
    {
        $content = (new RoutineNotificationContentFactory($this->store))->forDelivery($delivery);
        if ($content !== null) {
            return $content;
        }

        // Preserve the notification-centre fallback for noncanonical infrastructure events.
        return new NotificationContent(
            self::TYPES[$delivery->type][1],
            'Open CarePulse to review your notifications.',
            route('notifications.index'),
        );
    }

    protected function prepareEmail(NotificationDelivery $delivery): RoutineNotificationMail
    {
        $content = $this->contentFor($delivery);
        $mail = new RoutineNotificationMail(
            $content->actionUrl,
            $content->subject ?? $content->title,
            $content->title,
            $content->message,
            $content->actionLabel ?? 'Open CarePulse',
            $content->preferenceUrl,
        );
        $mail->render();

        return $mail;
    }

    private function eligible(User $user, string $type): bool
    {
        return isset(self::TYPES[$type]) && (bool) $user->is_active && ! $user->isAdmin()
            && $user->hasVerifiedEmail() && (bool) $user->getAttribute(self::TYPES[$type][0]);
    }

    private function reservationExpired(NotificationDelivery $delivery): bool
    {
        return $delivery->email_last_attempt_at === null
            || $delivery->email_last_attempt_at->lte(now()->subMinutes(NotificationDelivery::RESERVATION_MINUTES))
            || $delivery->email_slot_date?->format('Y-m-d') !== now()->setTimezone(config('app.display_timezone'))->format('Y-m-d');
    }

    private function interrupt(NotificationDelivery $delivery): string
    {
        $delivery->fill(['email_state' => 'uncertain', 'failure_code' => 'interrupted', 'email_failed_at' => now(), 'next_attempt_at' => null]);
        $this->store->save($delivery);

        return 'uncertain';
    }

    private function cancel(NotificationDelivery $delivery, string $reason = 'not_eligible'): string
    {
        $delivery->fill(['email_state' => 'cancelled', 'email_slot_date' => null, 'next_attempt_at' => null, 'failure_code' => $reason]);
        $this->store->save($delivery);

        return 'cancelled';
    }

    private function finish(User $user, NotificationDelivery $attempt, ?string $failure): string
    {
        return $this->store->forUser((int) $user->id, function (User $freshUser) use ($attempt, $failure) {
            $delivery = $this->store->find($freshUser, $attempt->id);
            if ($delivery->email_state !== 'sending' || $delivery->email_attempts !== $attempt->email_attempts) {
                return $delivery->email_state;
            }
            if ($failure === null) {
                $delivery->fill(['email_state' => 'sent', 'email_sent_at' => now(), 'failure_code' => null]);
            } elseif ($failure === 'transport_uncertain') {
                $delivery->fill(['email_state' => 'uncertain', 'email_failed_at' => now(), 'failure_code' => $failure]);
            } else {
                $retry = $delivery->email_attempts < NotificationDelivery::MAX_EMAIL_ATTEMPTS;
                $delivery->fill([
                    'email_state' => $retry ? 'retryable' : 'failed',
                    'email_failed_at' => now(),
                    'failure_code' => 'preparation_failed',
                    'email_slot_date' => null,
                    'next_attempt_at' => $retry ? now()->addMinutes($delivery->email_attempts === 1 ? 5 : 30) : null,
                ]);
            }
            $this->store->save($delivery);

            return $delivery->email_state;
        });
    }
}
