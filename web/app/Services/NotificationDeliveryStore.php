<?php

namespace App\Services;

use App\Models\EducationalArticle;
use App\Models\HealthRecord;
use App\Models\InAppNotification;
use App\Models\NotificationDelivery;
use App\Models\PredictionResult;
use App\Models\User;
use App\Support\DisplayTime;
use App\Support\NotificationContent;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

class NotificationDeliveryStore
{
    public const RELEASED_LEGACY_ATTEMPTS = ['preparation_failed', 'preparation_exhausted', 'cancelled_before_transport'];

    private ?bool $ledgerExists = null;

    public function hasLedger(): bool
    {
        // Metadata errors propagate; never fail open if ledger availability is unknown.
        return $this->ledgerExists ??= Schema::hasTable('notification_deliveries');
    }

    public function routineUsers(?int $userId, int $after, int $limit): Collection
    {
        return User::query()->where('is_active', true)->whereNotNull('email_verified_at')
            ->whereNotIn('role', [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN])
            ->when($userId !== null, fn ($query) => $query->whereKey($userId))
            ->where('id', '>', $after)->orderBy('id')->limit($limit)->get();
    }

    public function user(int $userId): ?User
    {
        return User::query()->find($userId);
    }

    public function pendingEmailDeliveries(?int $userId, int $after, int $limit): Collection
    {
        return NotificationDelivery::query()->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
            ->where('id', '>', $after)
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->whereIn('email_state', ['pending', 'retryable'])
                    ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now())
                        ->orWhere('created_at', '<=', now()->subHours(NotificationDelivery::EMAIL_LIFETIME_HOURS))))
                ->orWhere(fn ($query) => $query->where('email_state', 'sending')
                    ->where(fn ($query) => $query->whereNull('email_last_attempt_at')
                        ->orWhere('email_last_attempt_at', '<=', now()->subMinutes(NotificationDelivery::RESERVATION_MINUTES))
                        ->orWhereNull('email_slot_date')->orWhere('email_slot_date', '<', now()->setTimezone(RoutineNotificationPolicy::TIMEZONE)->toDateString()))))
            ->orderBy('id')->limit($limit)->get();
    }

    public function inTransaction(): bool
    {
        return DB::transactionLevel() > 0;
    }

    public function forUser(int $userId, Closure $operation): mixed
    {
        return DB::transaction(function () use ($userId, $operation) {
            if (DB::getDriverName() === 'pgsql') {
                $isolation = DB::selectOne('SHOW transaction_isolation');
                self::assertReservationIsolation($isolation->transaction_isolation ?? null);
            }
            $user = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();

            return $operation($user);
        });
    }

    public static function assertReservationIsolation(?string $isolation): void
    {
        // Row locking without a user-row update is insufficient with an older transaction snapshot.
        if ($isolation !== 'read committed') {
            throw new LogicException('Routine notification reservations require PostgreSQL READ COMMITTED isolation.');
        }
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

    public function createInApp(User $user, NotificationDelivery $delivery, NotificationContent $content): InAppNotification
    {
        return $user->inAppNotifications()->firstOrCreate([
            'deduplication_key' => $delivery->inAppKey(),
        ], [
            'type' => $delivery->type,
            'title' => $content->title,
            'message' => $content->message,
            'action_url' => $content->actionUrl,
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
        if ($sourceType === 'prediction_result') {
            $prediction = $this->prediction((int) $user->id, (int) $sourceId);

            return $prediction !== null && $this->recordedHigherLikelihood((int) $user->id, $prediction);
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

    public function deliveryIsAvailable(User $user, NotificationDelivery $delivery): bool
    {
        return RoutineNotificationPolicy::available($user, $delivery, $this, now());
    }

    public function monthlyRecords(int $userId, CarbonInterface $start, CarbonInterface $end): Collection
    {
        return HealthRecord::query()->where('user_id', $userId)
            ->where('assessment_date', '>=', CarbonImmutable::instance($start)->utc())
            ->where('assessment_date', '<', CarbonImmutable::instance($end)->utc())
            ->with(['predictionResults' => fn ($query) => $query->where('user_id', $userId)
                ->where('assessment_date', '>=', CarbonImmutable::instance($start)->utc())
                ->where('assessment_date', '<', CarbonImmutable::instance($end)->utc())])
            ->orderBy('assessment_date')->orderBy('id')->get();
    }

    public function prediction(int $userId, int $predictionId): ?PredictionResult
    {
        return PredictionResult::query()->where('user_id', $userId)->whereKey($predictionId)
            ->with(['healthRecord' => fn ($query) => $query->where('user_id', $userId)])->first();
    }

    public function followUpPredictions(int $userId, CarbonInterface $at): Collection
    {
        return PredictionResult::query()->where('user_id', $userId)
            ->where('assessment_date', '>', CarbonImmutable::instance($at)->subDays(RoutineNotificationPolicy::FOLLOW_UP_DELAY_DAYS + RoutineNotificationPolicy::EVENT_WINDOW_DAYS)->utc())
            ->where('assessment_date', '<=', CarbonImmutable::instance($at)->subDays(RoutineNotificationPolicy::FOLLOW_UP_DELAY_DAYS)->utc())
            ->with(['healthRecord' => fn ($query) => $query->where('user_id', $userId)])
            ->orderBy('id')->get();
    }

    public function recordedHigherLikelihood(int $userId, PredictionResult $prediction): bool
    {
        if ((int) $prediction->user_id !== $userId || $prediction->healthRecord === null
            || (int) $prediction->healthRecord->user_id !== $userId) {
            return false;
        }

        return InAppNotification::query()->where('user_id', $userId)
            ->where('prediction_result_id', $prediction->id)->where('type', 'assessment_completed')
            ->where('data->higher_estimated_likelihood', true)->exists();
    }

    public function articles(int $userId): Collection
    {
        return $this->matchingArticles(User::query()->findOrFail($userId))->orderBy('id')->get();
    }

    public function article(int $userId, int $articleId): ?EducationalArticle
    {
        return $this->matchingArticles(User::query()->findOrFail($userId))->whereKey($articleId)->first();
    }

    private function matchingArticles(User $user): Builder
    {
        return EducationalArticle::published()->where(fn ($query) => $query
            ->where(fn ($query) => $query->forPreference('diet', $user->food_pattern))
            ->orWhere(fn ($query) => $query->forPreference('activity', $user->movement_interest)));
    }

    public function emailSlotTaken(User $user, string $localDate, ?int $exceptLegacyDelivery = null): bool
    {
        if ($this->hasLedger() && NotificationDelivery::query()->where('user_id', $user->id)->where('email_slot_date', $localDate)->exists()) {
            return true;
        }

        $start = DisplayTime::localDayStartUtc($localDate);
        $end = DisplayTime::localDayEndExclusiveUtc($localDate);

        // BOTH paths call this under the same user lock. Ambiguous attempts reserve their day.
        return DB::table('health_update_reminder_deliveries')->where('user_id', $user->id)
            ->when($exceptLegacyDelivery !== null, fn ($query) => $query->where('id', '<>', $exceptLegacyDelivery))
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('email_sent_at', '>=', $start)->where('email_sent_at', '<', $end))
                ->orWhere(fn ($query) => $query->where('email_attempts', '>', 0)
                    ->whereRaw('COALESCE(email_last_attempt_at, updated_at, created_at) >= ?', [$start])
                    ->whereRaw('COALESCE(email_last_attempt_at, updated_at, created_at) < ?', [$end])
                    ->where(fn ($query) => $query->whereNull('email_last_error')->orWhereNotIn('email_last_error', self::RELEASED_LEGACY_ATTEMPTS))))->exists();
    }
}
