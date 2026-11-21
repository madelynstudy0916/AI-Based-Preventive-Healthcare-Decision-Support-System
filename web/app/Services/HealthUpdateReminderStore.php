<?php

namespace App\Services;

use App\Models\HealthRecord;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use stdClass;

class HealthUpdateReminderStore
{
    public function users(?int $userId): iterable
    {
        return User::query()->where('health_update_reminders_enabled', true)->where('is_active', true)
            ->whereNotIn('role', [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN])
            ->whereNotNull('email_verified_at')->whereHas('healthRecords')
            ->when($userId !== null, fn ($query) => $query->whereKey($userId))->lazyById(100);
    }

    public function latestRecord(int $userId): ?HealthRecord
    {
        return HealthRecord::query()->where('user_id', $userId)->whereNotNull('health_information_submitted_at')
            ->orderByDesc('health_information_submitted_at')->orderBy('id')->first();
    }

    public function delivery(User $user, HealthRecord $record, int $interval, int $cycle, CarbonInterface $at): stdClass
    {
        $key = ['user_id' => $user->id, 'health_record_id' => $record->id, 'interval_days' => $interval, 'cycle_number' => $cycle];
        DB::table('health_update_reminder_deliveries')->insertOrIgnore([
            ...$key, 'email_attempts' => 0, 'created_at' => $at, 'updated_at' => $at,
        ]);

        return DB::table('health_update_reminder_deliveries')->where($key)->lockForUpdate()->firstOrFail();
    }

    public function find(int $userId, int $deliveryId): stdClass
    {
        return DB::table('health_update_reminder_deliveries')->where('user_id', $userId)
            ->where('id', $deliveryId)->lockForUpdate()->firstOrFail();
    }

    public function update(int $deliveryId, array $attributes): void
    {
        DB::table('health_update_reminder_deliveries')->where('id', $deliveryId)
            ->update([...$attributes, 'updated_at' => now()]);
    }

    public function oldNotificationExists(User $user, HealthRecord $record, int $cycle): bool
    {
        return $user->inAppNotifications()->where('deduplication_key', "health-update-reminder:{$record->id}:{$cycle}")->exists();
    }
}
