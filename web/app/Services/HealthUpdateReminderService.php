<?php

namespace App\Services;

use App\Models\HealthRecord;
use App\Models\User;
use App\Support\DisplayTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class HealthUpdateReminderService
{
    public function __construct(
        private readonly AssessmentNotificationService $notifications,
        private readonly EmailDeliveryService $emailDelivery,
    ) {}

    /**
     * @return Collection<int, array{user: User, record: HealthRecord, interval_days: int, cycle: int, due_at: Carbon}>
     */
    public function dueReminders(?Carbon $at = null, ?int $userId = null): Collection
    {
        $at ??= now();
        $due = collect();

        User::query()
            ->where('health_update_reminders_enabled', true)
            ->whereNotNull('email_verified_at')
            ->whereHas('healthRecords')
            ->when($userId !== null, fn ($query) => $query->whereKey($userId))
            ->chunkById(100, function ($users) use ($at, $due): void {
                foreach ($users as $user) {
                    $record = $this->latestHealthRecord($user->id);
                    if ($record === null) {
                        continue;
                    }

                    $cycle = $this->dueCycle($user, $record, $at);
                    if ($cycle === null) {
                        continue;
                    }

                    $interval = (int) $user->health_update_reminder_interval_days;
                    $due->push([
                        'user' => $user,
                        'record' => $record,
                        'interval_days' => $interval,
                        'cycle' => $cycle,
                        'due_at' => $record->health_information_submitted_at
                            ->copy()
                            ->addDays($interval * $cycle),
                    ]);
                }
            });

        return $due;
    }

    public function processDueReminders(?Carbon $at = null, ?int $userId = null): int
    {
        $at ??= now();
        $processed = 0;

        foreach ($this->dueReminders($at, $userId) as $due) {
            if ($this->processUser($due['user']->id, $at)) {
                $processed++;
            }
        }

        return $processed;
    }

    private function processUser(int $userId, Carbon $at): bool
    {
        return DB::transaction(function () use ($userId, $at): bool {
            $user = User::query()->whereKey($userId)->lockForUpdate()->first();
            if (! $this->isEligible($user)) {
                return false;
            }

            $record = $this->latestHealthRecord($user->id);
            if ($record === null) {
                return false;
            }

            $cycle = $this->dueCycle($user, $record, $at);
            if ($cycle === null) {
                return false;
            }

            $interval = (int) $user->health_update_reminder_interval_days;
            $now = $at->copy();
            $key = [
                'user_id' => $user->id,
                'health_record_id' => $record->id,
                'interval_days' => $interval,
                'cycle_number' => $cycle,
            ];

            DB::table('health_update_reminder_deliveries')->insertOrIgnore([
                ...$key,
                'email_attempts' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $delivery = DB::table('health_update_reminder_deliveries')
                ->where($key)
                ->lockForUpdate()
                ->first();

            if ($delivery === null || ! $this->cycleIsStillDue($user->id, $record->id, $interval, $cycle, $now)) {
                return false;
            }

            $legacyKey = "health-update-reminder:{$record->id}:{$cycle}";
            $oldNotificationExists = $user->inAppNotifications()
                ->where('deduplication_key', $legacyKey)
                ->exists();

            if ($oldNotificationExists) {
                DB::table('health_update_reminder_deliveries')
                    ->where('id', $delivery->id)
                    ->update([
                        'in_app_created_at' => $delivery->in_app_created_at ?? $now,
                        'email_sent_at' => $delivery->email_sent_at ?? $now,
                        'updated_at' => $now,
                    ]);

                return true;
            }

            $this->notifications->reminder($user, $record, $cycle, $interval);
            DB::table('health_update_reminder_deliveries')
                ->where('id', $delivery->id)
                ->whereNull('in_app_created_at')
                ->update(['in_app_created_at' => $now, 'updated_at' => $now]);

            $user->refresh();
            if (
                ! $this->isEligible($user)
                || ! $this->cycleIsStillDue($user->id, $record->id, $interval, $cycle, $now)
            ) {
                return true;
            }

            $delivery = DB::table('health_update_reminder_deliveries')
                ->where('id', $delivery->id)
                ->lockForUpdate()
                ->first();

            if ($delivery === null || $delivery->email_sent_at !== null) {
                return true;
            }

            if ($this->anotherRoutineEmailWasSentToday($user->id, $delivery->id, $now)) {
                return true;
            }

            $attempt = (int) $delivery->email_attempts + 1;
            DB::table('health_update_reminder_deliveries')
                ->where('id', $delivery->id)
                ->update([
                    'email_attempts' => $attempt,
                    'email_last_attempt_at' => $now,
                    'updated_at' => $now,
                ]);

            try {
                $this->emailDelivery->healthUpdateReminder($user);
            } catch (Throwable $exception) {
                DB::table('health_update_reminder_deliveries')
                    ->where('id', $delivery->id)
                    ->update([
                        'email_failed_at' => $now,
                        'email_last_error' => $exception::class,
                        'updated_at' => $now,
                    ]);

                Log::warning('Health-update reminder email delivery failed.', [
                    'user_id' => $user->id,
                    'delivery_id' => $delivery->id,
                    'exception' => $exception::class,
                ]);

                return true;
            }

            DB::table('health_update_reminder_deliveries')
                ->where('id', $delivery->id)
                ->update([
                    'email_sent_at' => $now,
                    'updated_at' => $now,
                ]);

            return true;
        });
    }

    private function cycleIsStillDue(
        int $userId,
        int $recordId,
        int $interval,
        int $cycle,
        Carbon $at,
    ): bool {
        $user = User::query()->find($userId);
        $record = $this->latestHealthRecord($userId);

        return $this->isEligible($user)
            && $record?->id === $recordId
            && (int) $user->health_update_reminder_interval_days === $interval
            && $this->dueCycle($user, $record, $at) === $cycle;
    }

    private function isEligible(?User $user): bool
    {
        return $user !== null
            && $user->health_update_reminders_enabled
            && $user->email_verified_at !== null
            && in_array(
                (int) $user->health_update_reminder_interval_days,
                User::HEALTH_UPDATE_REMINDER_INTERVALS,
                true,
            );
    }

    private function latestHealthRecord(int $userId): ?HealthRecord
    {
        return HealthRecord::query()
            ->where('user_id', $userId)
            ->whereNotNull('health_information_submitted_at')
            ->orderByDesc('health_information_submitted_at')
            ->orderBy('id')
            ->first();
    }

    private function dueCycle(User $user, HealthRecord $record, Carbon $at): ?int
    {
        if (! $this->isEligible($user) || $record->created_at->gt($at)) {
            return null;
        }

        $submittedAt = $record->health_information_submitted_at;
        if ($submittedAt === null) {
            return null;
        }

        $intervalSeconds = (int) $user->health_update_reminder_interval_days * 86400;
        $elapsedSeconds = $submittedAt->diffInSeconds($at, false);
        $cycle = intdiv((int) $elapsedSeconds, $intervalSeconds);

        return $cycle > 0 ? $cycle : null;
    }

    private function anotherRoutineEmailWasSentToday(int $userId, int $deliveryId, Carbon $at): bool
    {
        $localDate = $at->copy()
            ->setTimezone(config('app.display_timezone'))
            ->format('Y-m-d');
        $startOfLocalDay = DisplayTime::localDayStartUtc($localDate);
        $endOfLocalDay = DisplayTime::localDayEndExclusiveUtc($localDate);

        return DB::table('health_update_reminder_deliveries')
            ->where('user_id', $userId)
            ->where('id', '<>', $deliveryId)
            ->whereNotNull('email_sent_at')
            ->where('email_sent_at', '>=', $startOfLocalDay)
            ->where('email_sent_at', '<', $endOfLocalDay)
            ->exists();
    }
}
