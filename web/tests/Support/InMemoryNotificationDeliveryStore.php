<?php

namespace Tests\Support;

use App\Models\InAppNotification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\NotificationDeliveryStore;
use App\Support\NotificationContent;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;

// A persistence fake for service tests. It makes no claim about PostgreSQL locks or constraints.
class InMemoryNotificationDeliveryStore extends NotificationDeliveryStore
{
    public array $users = [];

    public array $deliveries = [];

    public array $notifications = [];

    public array $allowedSources = [];

    public array $legacyEmailDates = [];

    public int $operations = 0;

    public int $transactions = 0;

    public bool $outerTransaction = false;

    public ?Closure $beforeSave = null;

    public function inTransaction(): bool
    {
        return $this->outerTransaction || $this->transactions > 0;
    }

    public function forUser(int $userId, Closure $operation): mixed
    {
        $this->operations++;
        $this->transactions++;
        try {
            return $operation($this->users[$userId]);
        } finally {
            $this->transactions--;
        }
    }

    public function firstOrCreate(User $user, string $type, string $key, ?string $sourceType, ?int $sourceId): NotificationDelivery
    {
        foreach ($this->deliveries as $delivery) {
            if ($delivery->user_id === $user->id && $delivery->type === $type && $delivery->deduplication_key === $key) {
                return clone $delivery;
            }
        }
        $delivery = new NotificationDelivery;
        $delivery->setDateFormat('Y-m-d H:i:s');
        $delivery->forceFill([
            'id' => count($this->deliveries) + 1,
            'user_id' => $user->id, 'type' => $type, 'deduplication_key' => $key,
            'source_type' => $sourceType, 'source_id' => $sourceId,
            'in_app_state' => 'pending', 'email_state' => 'pending', 'email_attempts' => 0,
            'created_at' => now(),
        ]);
        $this->save($delivery);

        return $delivery;
    }

    public function find(User $user, int $deliveryId): NotificationDelivery
    {
        $delivery = $this->deliveries[$deliveryId] ?? null;
        if ($delivery === null || $delivery->user_id !== $user->id) {
            throw new ModelNotFoundException;
        }

        return clone $delivery;
    }

    public function save(NotificationDelivery $delivery): void
    {
        if ($this->beforeSave !== null) {
            ($this->beforeSave)($delivery);
        }
        $this->deliveries[$delivery->id] = clone $delivery;
    }

    public function createInApp(User $user, NotificationDelivery $delivery, NotificationContent $content): InAppNotification
    {
        $key = $user->id.':'.$delivery->inAppKey();
        if (! isset($this->notifications[$key])) {
            $notification = new InAppNotification;
            $notification->forceFill([
                'id' => count($this->notifications) + 1, 'user_id' => $user->id,
                'title' => $content->title, 'message' => $content->message, 'action_url' => $content->actionUrl,
            ]);
            $this->notifications[$key] = $notification;
        }

        return $this->notifications[$key];
    }

    public function sourceIsAvailable(User $user, ?string $sourceType, ?int $sourceId): bool
    {
        return $sourceType === null && $sourceId === null
            || in_array($user->id.':'.$sourceType.':'.$sourceId, $this->allowedSources, true);
    }

    public function emailSlotTaken(User $user, string $localDate): bool
    {
        foreach ($this->deliveries as $delivery) {
            if ($delivery->user_id === $user->id && $delivery->email_slot_date?->format('Y-m-d') === $localDate) {
                return true;
            }
        }

        return in_array($user->id.':'.$localDate, $this->legacyEmailDates, true);
    }
}
