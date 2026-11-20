<?php

namespace Tests\Support;

use App\Models\HealthRecord;
use App\Models\User;
use App\Services\HealthUpdateReminderStore;
use Carbon\CarbonInterface;
use Closure;
use stdClass;

class InMemoryHealthUpdateReminderStore extends HealthUpdateReminderStore
{
    public bool $oldNoticeExists = false;

    public ?Closure $beforeUpdate = null;

    public function __construct(private readonly InMemoryNotificationDeliveryStore $shared) {}

    public function users(?int $userId): iterable
    {
        return array_filter($this->shared->users, fn ($user) => $user->is_active && ! $user->isAdmin()
            && ($userId === null || (int) $user->id === $userId));
    }

    public function latestRecord(int $userId): ?HealthRecord
    {
        return collect($this->shared->records)->filter(fn ($record) => (int) $record->user_id === $userId && $record->health_information_submitted_at !== null)
            ->sortBy([['health_information_submitted_at', 'desc'], ['id', 'asc']])->first();
    }

    public function delivery(User $user, HealthRecord $record, int $interval, int $cycle, CarbonInterface $at): stdClass
    {
        foreach ($this->shared->legacyDeliveries as $row) {
            if ((int) $row->user_id === (int) $user->id && (int) $row->health_record_id === (int) $record->id
                && (int) $row->interval_days === $interval && (int) $row->cycle_number === $cycle) {
                return clone $row;
            }
        }
        $row = (object) ['id' => count($this->shared->legacyDeliveries) + 1, 'user_id' => $user->id,
            'health_record_id' => $record->id, 'interval_days' => $interval, 'cycle_number' => $cycle,
            'in_app_created_at' => null, 'email_attempts' => 0, 'email_last_attempt_at' => null,
            'email_failed_at' => null, 'email_last_error' => null, 'email_sent_at' => null,
            'created_at' => $at->format('Y-m-d H:i:s'), 'updated_at' => $at->format('Y-m-d H:i:s')];
        $this->shared->legacyDeliveries[$row->id] = clone $row;

        return $row;
    }

    public function find(int $userId, int $deliveryId): stdClass
    {
        $row = $this->shared->legacyDeliveries[$deliveryId];
        if ((int) $row->user_id !== $userId) {
            throw new \RuntimeException('Unowned legacy delivery.');
        }

        return clone $row;
    }

    public function update(int $deliveryId, array $attributes): void
    {
        if ($this->beforeUpdate !== null) {
            ($this->beforeUpdate)($attributes);
        }
        $row = $this->shared->legacyDeliveries[$deliveryId];
        foreach ($attributes as $key => $value) {
            $row->$key = $value instanceof CarbonInterface ? $value->format('Y-m-d H:i:s') : $value;
        }
        $row->updated_at = now()->format('Y-m-d H:i:s');
    }

    public function oldNotificationExists(User $user, HealthRecord $record, int $cycle): bool
    {
        return $this->oldNoticeExists;
    }
}
