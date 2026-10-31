<?php

namespace App\Services;

use App\Models\EducationalArticle;
use App\Models\HealthRecord;
use App\Models\InAppNotification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Support\DisplayTime;
use Closure;
use Illuminate\Support\Facades\DB;

class NotificationDeliveryStore
{
    public function inTransaction(): bool
    {
        return DB::transactionLevel() > 0;
    }

    public function forUser(int $userId, Closure $operation): mixed
    {
        return DB::transaction(function () use ($userId, $operation) {
            $user = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();

            return $operation($user);
        });
    }

    public function firstOrCreate(User $user, string $type, string $key, ?string $sourceType, ?int $sourceId): NotificationDelivery
    {
        return NotificationDelivery::query()->firstOrCreate([
            'user_id' => $user->id,
            'type' => $type,
            'deduplication_key' => $key,
        ], [
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'in_app_state' => 'pending',
            'email_state' => 'pending',
            'email_attempts' => 0,
        ]);
    }

    public function find(User $user, int $deliveryId): NotificationDelivery
    {
        return NotificationDelivery::query()
            ->where('user_id', $user->id)->whereKey($deliveryId)->lockForUpdate()->firstOrFail();
    }

    public function save(NotificationDelivery $delivery): void
    {
        $delivery->save();
    }

    public function createInApp(User $user, NotificationDelivery $delivery, string $title): InAppNotification
    {
        return $user->inAppNotifications()->firstOrCreate([
            'deduplication_key' => $delivery->inAppKey(),
        ], [
            'type' => $delivery->type,
            'title' => $title,
            'message' => 'Open CarePulse to review your saved information and notification preferences.',
            'action_url' => route('profile.preferences.edit'),
            'data' => ['notification_delivery_id' => $delivery->id],
            // prediction_result_id deliberately remains NULL; its existing unique constraint is preserved.
        ]);
    }

    public function sourceIsAvailable(User $user, ?string $sourceType, ?int $sourceId): bool
    {
        if ($sourceType === null && $sourceId === null) {
            return true;
        }

        if ($sourceType === 'health_record') {
            return HealthRecord::query()->where('user_id', $user->id)->whereKey($sourceId)->exists();
        }
        if ($sourceType !== 'educational_article') {
            return false;
        }

        $article = EducationalArticle::published()->find($sourceId, ['id', 'category']);
        if ($article === null) {
            return false;
        }

        return EducationalArticle::published()
            ->forPreference($article->category, $article->category === 'diet' ? $user->food_pattern : $user->movement_interest)
            ->whereKey($sourceId)->exists();
    }

    public function emailSlotTaken(User $user, string $localDate): bool
    {
        if (NotificationDelivery::query()->where('user_id', $user->id)->whereDate('email_slot_date', $localDate)->exists()) {
            return true;
        }

        // Read-only compatibility check. Legacy reminders do not yet read the new ledger.
        return DB::table('health_update_reminder_deliveries')->where('user_id', $user->id)
            ->where('email_sent_at', '>=', DisplayTime::localDayStartUtc($localDate))
            ->where('email_sent_at', '<', DisplayTime::localDayEndExclusiveUtc($localDate))->exists();
    }
}
