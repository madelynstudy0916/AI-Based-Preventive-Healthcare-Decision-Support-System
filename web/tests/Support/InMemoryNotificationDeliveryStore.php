<?php

namespace Tests\Support;

use App\Models\EducationalArticle;
use App\Models\InAppNotification;
use App\Models\NotificationDelivery;
use App\Models\PredictionResult;
use App\Models\User;
use App\Services\NotificationDeliveryStore;
use App\Support\NotificationContent;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// A persistence fake for service tests. It makes no claim about PostgreSQL locks or constraints.
class InMemoryNotificationDeliveryStore extends NotificationDeliveryStore
{
    public array $users = [];

    public array $deliveries = [];

    public array $notifications = [];

    public array $allowedSources = [];

    public array $legacyEmailDates = [];

    public array $legacyDeliveries = [];

    public bool $ledgerAvailable = true;

    public function hasLedger(): bool
    {
        return $this->ledgerAvailable;
    }

    public function routineUsers(?int $userId, int $after, int $limit): Collection
    {
        return collect($this->users)->filter(fn ($user) => $user->is_active && $user->hasVerifiedEmail() && ! $user->isAdmin()
            && (int) $user->id > $after && ($userId === null || (int) $user->id === $userId))->sortBy('id')->take($limit)->values();
    }

    public function user(int $userId): ?User
    {
        return $this->users[$userId] ?? null;
    }

    public function pendingEmailDeliveries(?int $userId, int $after, int $limit): Collection
    {
        return collect($this->deliveries)->filter(function ($row) use ($userId, $after) {
            if ((int) $row->id <= $after || ($userId !== null && (int) $row->user_id !== $userId)) {
                return false;
            }
            if (in_array($row->email_state, ['pending', 'retryable'], true)) {
                return $row->next_attempt_at === null || $row->next_attempt_at->lte(now())
                    || $row->created_at->lte(now()->subHours(24));
            }

            return $row->email_state === 'sending' && ($row->email_last_attempt_at === null
                || $row->email_last_attempt_at->lte(now()->subMinutes(15)) || $row->email_slot_date === null
                || $row->email_slot_date->format('Y-m-d') < now()->setTimezone('Asia/Kuala_Lumpur')->toDateString());
        })->sortBy('id')->take($limit)->values();
    }

    public array $records = [];

    public array $predictions = [];

    public array $articles = [];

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
        if ($sourceType === 'prediction_result') {
            $prediction = $this->prediction((int) $user->id, (int) $sourceId);

            return $prediction !== null && $prediction->healthRecord !== null
                && (int) $prediction->healthRecord->user_id === (int) $user->id;
        }
        if ($sourceType === 'educational_article' && isset($this->articles[$sourceId])) {
            return $this->article((int) $user->id, (int) $sourceId) !== null;
        }

        return $sourceType === null && $sourceId === null
            || in_array($user->id.':'.$sourceType.':'.$sourceId, $this->allowedSources, true);
    }

    public function monthlyRecords(int $userId, CarbonInterface $start, CarbonInterface $end): Collection
    {
        return collect($this->records)->filter(fn ($record) => (int) $record->user_id === $userId
            && $record->assessment_date !== null && $record->assessment_date->gte($start) && $record->assessment_date->lt($end))
            ->map(function ($record) use ($userId, $start, $end) {
                $record = clone $record;
                $record->setRelation('predictionResults', collect($this->predictions)->filter(fn ($prediction) => (int) $prediction->user_id === $userId
                    && (int) $prediction->health_record_id === (int) $record->id
                    && $prediction->assessment_date !== null && $prediction->assessment_date->gte($start) && $prediction->assessment_date->lt($end))->values());

                return $record;
            })->values();
    }

    public function prediction(int $userId, int $predictionId): ?PredictionResult
    {
        $prediction = $this->predictions[$predictionId] ?? null;
        if ($prediction === null || (int) $prediction->user_id !== $userId) {
            return null;
        }
        $prediction = clone $prediction;
        $record = $this->records[$prediction->health_record_id] ?? null;
        $prediction->setRelation('healthRecord', $record !== null && (int) $record->user_id === $userId ? $record : null);

        return $prediction;
    }

    public function followUpPredictions(int $userId, CarbonInterface $at): Collection
    {
        return collect($this->predictions)->filter(fn ($prediction) => (int) $prediction->user_id === $userId)
            ->map(fn ($prediction) => $this->prediction($userId, (int) $prediction->id))->values();
    }

    public function articles(int $userId): Collection
    {
        $user = $this->users[$userId];

        return collect($this->articles)->filter(fn ($article) => $article->isPublished()
            && ($this->matchesPreference($article, $user, 'food_pattern', 'diet', $user->food_pattern)
                || $this->matchesPreference($article, $user, 'movement_interest', 'activity', $user->movement_interest)))->values();
    }

    public function article(int $userId, int $articleId): ?EducationalArticle
    {
        return $this->articles($userId)->first(fn ($article) => (int) $article->id === $articleId);
    }

    public function emailSlotTaken(User $user, string $localDate, ?int $exceptLegacyDelivery = null): bool
    {
        foreach ($this->legacyDeliveries as $row) {
            if ((int) $row->user_id !== (int) $user->id || (int) $row->id === $exceptLegacyDelivery) {
                continue;
            }
            $sent = $row->email_sent_at;
            $attempted = $row->email_last_attempt_at ?? $row->updated_at ?? $row->created_at;
            if (($sent !== null && Carbon::parse($sent)->setTimezone('Asia/Kuala_Lumpur')->toDateString() === $localDate)
                || ((int) $row->email_attempts > 0 && ! in_array($row->email_last_error, self::RELEASED_LEGACY_ATTEMPTS, true)
                    && Carbon::parse($attempted)->setTimezone('Asia/Kuala_Lumpur')->toDateString() === $localDate)) {
                return true;
            }
        }

        return in_array($user->id.':'.$localDate, $this->legacyEmailDates, true);
    }

    private function matchesPreference(
        EducationalArticle $article,
        User $user,
        string $group,
        string $legacyCategory,
        ?string $preference,
    ): bool {
        $articlePreferences = $article->article_preferences;
        if (is_array($articlePreferences) && array_key_exists($group, $articlePreferences)) {
            return $preference !== null
                && is_array($articlePreferences[$group])
                && in_array($preference, $articlePreferences[$group], true);
        }

        return $article->category === $legacyCategory
            && ($article->target_preference === null
                || ($preference !== null && $article->target_preference === $preference));
    }
}
