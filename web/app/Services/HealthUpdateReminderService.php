<?php

namespace App\Services;

use App\Mail\HealthUpdateReminderMail;
use App\Models\HealthRecord;
use App\Models\NotificationDelivery;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use LogicException;
use stdClass;
use Throwable;

class HealthUpdateReminderService
{
    public function __construct(
        private readonly AssessmentNotificationService $notifications,
        private readonly EmailDeliveryService $emailDelivery,
        private readonly NotificationDeliveryStore $emails,
        private readonly HealthUpdateReminderStore $store,
    ) {}

    /** @return Collection<int, array{user: User, record: HealthRecord, interval_days: int, cycle: int, due_at: Carbon}> */
    public function dueReminders(?Carbon $at = null, ?int $userId = null): Collection
    {
        $at ??= now();
        $due = collect();
        foreach ($this->store->users($userId) as $user) {
            $record = $this->store->latestRecord((int) $user->id);
            $cycle = $record === null ? null : $this->dueCycle($user, $record, $at);
            if ($cycle !== null) {
                $interval = (int) $user->health_update_reminder_interval_days;
                $due->push(['user' => $user, 'record' => $record, 'interval_days' => $interval, 'cycle' => $cycle,
                    'due_at' => $record->health_information_submitted_at->copy()->addDays($interval * $cycle)]);
            }
        }

        return $due;
    }

    public function processDueReminders(?Carbon $at = null, ?int $userId = null): int
    {
        if ($this->emails->inTransaction()) {
            throw new LogicException('Call health-update delivery outside database transactions.');
        }
        $at ??= now();
        $processed = 0;
        foreach ($this->dueReminders($at, $userId) as $due) {
            $reserved = $this->reserve((int) $due['user']->id, $at);
            if ($reserved === false) {
                continue;
            }
            $processed++;
            if (is_array($reserved)) {
                $this->send(...$reserved);
            }
        }

        return $processed;
    }

    private function reserve(int $userId, Carbon $at): array|bool
    {
        return $this->emails->forUser($userId, function (User $user) use ($at): array|bool {
            $record = $this->store->latestRecord((int) $user->id);
            $cycle = $record === null ? null : $this->dueCycle($user, $record, $at);
            if ($cycle === null) {
                return false;
            }
            $interval = (int) $user->health_update_reminder_interval_days;
            $delivery = $this->store->delivery($user, $record, $interval, $cycle, now());
            if ($this->store->oldNotificationExists($user, $record, $cycle)) {
                // Preserve historical compatibility; never resend an imported old notice.
                $this->store->update($delivery->id, ['in_app_created_at' => $delivery->in_app_created_at ?? now(),
                    'email_sent_at' => $delivery->email_sent_at ?? now()]);

                return true;
            }
            $this->notifications->reminder($user, $record, $cycle, $interval);
            if ($delivery->in_app_created_at === null) {
                $this->store->update($delivery->id, ['in_app_created_at' => now()]);
            }
            if ($delivery->email_sent_at !== null || ! $this->retryIsSafe($delivery)) {
                return true;
            }
            $date = now()->setTimezone(RoutineNotificationPolicy::TIMEZONE)->format('Y-m-d');
            if ($this->emails->emailSlotTaken($user, $date, (int) $delivery->id)) {
                return true;
            }
            $this->store->update($delivery->id, ['email_attempts' => (int) $delivery->email_attempts + 1,
                'email_last_attempt_at' => now(), 'email_last_error' => null]);
            $delivery = $this->store->find((int) $user->id, (int) $delivery->id);

            // This transaction commits the attempt before rendering or SMTP starts.
            return [clone $user, clone $delivery];
        });
    }

    private function retryIsSafe(stdClass $delivery): bool
    {
        if ((int) $delivery->email_attempts === 0) {
            return true;
        }
        // Old exception-class failures are ambiguous too. Only known pre-transport failures retry.
        if ($delivery->email_last_error !== 'preparation_failed' || $delivery->email_last_attempt_at === null
            || (int) $delivery->email_attempts >= NotificationDelivery::MAX_EMAIL_ATTEMPTS) {
            return false;
        }
        $delay = (int) $delivery->email_attempts === 1 ? 5 : 30;

        return Carbon::parse($delivery->email_last_attempt_at)->addMinutes($delay)->lte(now());
    }

    protected function prepareEmail(): void
    {
        (new HealthUpdateReminderMail(
            route('health-records.create'),
            route('profile.preferences.edit'),
        ))->render();
    }

    private function send(User $recipient, stdClass $attempt): void
    {
        try {
            $this->prepareEmail();
        } catch (Throwable) {
            $this->finish($recipient, $attempt, 'preparation_failed');

            return;
        }
        $ready = $this->emails->forUser((int) $recipient->id, function (User $user) use ($recipient, $attempt): bool {
            $current = $this->store->find((int) $user->id, (int) $attempt->id);
            if (! $this->ownsAttempt($current, $attempt)) {
                return false;
            }
            $started = $current->email_last_attempt_at === null ? null : Carbon::parse($current->email_last_attempt_at);
            if ($started === null || $started->lte(now()->subMinutes(NotificationDelivery::RESERVATION_MINUTES))
                || $started->copy()->setTimezone(RoutineNotificationPolicy::TIMEZONE)->toDateString() !== now()->setTimezone(RoutineNotificationPolicy::TIMEZONE)->toDateString()) {
                $this->store->update($current->id, ['email_last_error' => 'transport_uncertain', 'email_failed_at' => now()]);

                return false;
            }
            $latest = $this->store->latestRecord((int) $user->id);
            if ($user->email !== $recipient->email || $latest === null || (int) $latest->id !== (int) $current->health_record_id
                || (int) $user->health_update_reminder_interval_days !== (int) $current->interval_days
                || $this->dueCycle($user, $latest, now()) !== (int) $current->cycle_number) {
                $this->store->update($current->id, ['email_last_error' => 'cancelled_before_transport', 'email_failed_at' => now()]);

                return false;
            }

            return true;
        });
        if (! $ready) {
            return;
        }
        try {
            // Keep the existing mail class/content, outside every database transaction.
            $this->emailDelivery->healthUpdateReminder($recipient);
        } catch (Throwable) {
            $this->finish($recipient, $attempt, 'transport_uncertain');

            return;
        }
        // Failure to record SMTP acceptance propagates, leaving a non-retryable durable attempt.
        $this->finish($recipient, $attempt, null);
    }

    private function ownsAttempt(stdClass $current, stdClass $attempt): bool
    {
        return $current->email_sent_at === null && $current->email_last_error === null
            && (int) $current->email_attempts === (int) $attempt->email_attempts;
    }

    private function finish(User $user, stdClass $attempt, ?string $failure): void
    {
        $this->emails->forUser((int) $user->id, function (User $fresh) use ($attempt, $failure): void {
            $current = $this->store->find((int) $fresh->id, $attempt->id);
            if (! $this->ownsAttempt($current, $attempt)) {
                return;
            }
            if ($failure === null) {
                $this->store->update($current->id, ['email_sent_at' => now(), 'email_last_error' => null]);
            } else {
                $code = $failure === 'preparation_failed' && (int) $current->email_attempts >= NotificationDelivery::MAX_EMAIL_ATTEMPTS
                    ? 'preparation_exhausted' : $failure;
                $this->store->update($current->id, ['email_failed_at' => now(), 'email_last_error' => $code]);
            }
        });
    }

    private function isEligible(User $user): bool
    {
        return (bool) $user->is_active && ! $user->isAdmin()
            && $user->health_update_reminders_enabled && $user->hasVerifiedEmail()
            && in_array((int) $user->health_update_reminder_interval_days, User::HEALTH_UPDATE_REMINDER_INTERVALS, true);
    }

    private function dueCycle(User $user, HealthRecord $record, Carbon $at): ?int
    {
        if (! $this->isEligible($user) || $record->created_at->gt($at) || $record->health_information_submitted_at === null) {
            return null;
        }
        $elapsedSeconds = $record->health_information_submitted_at->diffInSeconds($at, false);
        $cycle = intdiv((int) $elapsedSeconds, (int) $user->health_update_reminder_interval_days * 86400);

        return $cycle > 0 ? $cycle : null;
    }
}
