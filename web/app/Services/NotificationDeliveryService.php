<?php

namespace App\Services;

use App\Mail\RoutineNotificationMail;
use App\Models\NotificationDelivery;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use LogicException;
use Throwable;

class NotificationDeliveryService
{
    private const TYPES = [
        'daily_activity_reminder' => ['daily_activity_reminders_enabled', 'Daily activity reminder'],
        'monthly_health_summary' => ['monthly_summaries_enabled', 'Monthly health summary'],
        'education_update' => ['education_notifications_enabled', 'Health education update'],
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
            || ($sourceType !== null && (! in_array($sourceType, ['health_record', 'educational_article'], true) || $sourceId < 1))) {
            throw new InvalidArgumentException('Use a supported source type and positive source identifier together.');
        }

        return $this->store->forUser((int) $user->id, function (User $freshUser) use ($type, $key, $sourceType, $sourceId) {
            if (! $this->eligible($freshUser, $type) || ! $this->store->sourceIsAvailable($freshUser, $sourceType, $sourceId)) {
                return null;
            }

            $delivery = $this->store->firstOrCreate($freshUser, $type, $key, $sourceType, $sourceId);
            if ($delivery->source_type !== $sourceType || $delivery->source_id !== $sourceId) {
                throw new InvalidArgumentException('A delivery event identifier cannot be reused for a different source.');
            }
            if ($delivery->in_app_state !== 'created') {
                $notification = $this->store->createInApp($freshUser, $delivery, self::TYPES[$type][1]);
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
                if ($delivery->email_last_attempt_at === null || $delivery->email_last_attempt_at->lte(now()->subMinutes(15))) {
                    $delivery->fill(['email_state' => 'uncertain', 'failure_code' => 'interrupted', 'email_failed_at' => now()]);
                    $this->store->save($delivery);
                }

                return $delivery->email_state;
            }
            if (! in_array($delivery->email_state, ['pending', 'retryable'], true)) {
                return $delivery->email_state;
            }
            if (! $this->eligible($freshUser, $delivery->type)
                || ! $this->store->sourceIsAvailable($freshUser, $delivery->source_type, $delivery->source_id)) {
                return $this->cancel($delivery);
            }
            if ($delivery->email_attempts >= NotificationDelivery::MAX_EMAIL_ATTEMPTS) {
                $delivery->fill(['email_state' => 'failed', 'failure_code' => 'attempt_limit', 'next_attempt_at' => null]);
                $this->store->save($delivery);

                return 'failed';
            }
            if (! $delivery->canAttemptEmail(now())) {
                return 'deferred';
            }

            $date = now()->setTimezone(config('app.display_timezone'))->format('Y-m-d');
            if ($this->store->emailSlotTaken($freshUser, $date)) {
                return 'rate_limited';
            }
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
            $mail = $this->prepareEmail();
        } catch (Throwable) {
            return $this->finish($user, $delivery, 'preparation_failed');
        }

        // Recheck opt-out/source removal after rendering and immediately before transport.
        $blockedState = $this->store->forUser((int) $user->id, function (User $freshUser) use ($delivery, $email) {
            $current = $this->store->find($freshUser, $delivery->id);
            if ($current->email_state !== 'sending' || $current->email_attempts !== $delivery->email_attempts) {
                return $current->email_state;
            }
            if ($freshUser->email !== $email || ! $this->eligible($freshUser, $current->type)
                || ! $this->store->sourceIsAvailable($freshUser, $current->source_type, $current->source_id)) {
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

    protected function prepareEmail(): RoutineNotificationMail
    {
        $mail = new RoutineNotificationMail(route('notifications.index'));
        $mail->render();

        return $mail;
    }

    private function eligible(User $user, string $type): bool
    {
        return isset(self::TYPES[$type]) && $user->role !== 'admin'
            && $user->hasVerifiedEmail() && (bool) $user->getAttribute(self::TYPES[$type][0]);
    }

    private function cancel(NotificationDelivery $delivery): string
    {
        $delivery->fill(['email_state' => 'cancelled', 'email_slot_date' => null, 'next_attempt_at' => null, 'failure_code' => 'not_eligible']);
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
