<?php

namespace App\Services;

use App\Models\EducationalArticle;
use App\Models\NotificationDelivery;
use App\Models\PredictionResult;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class RoutineNotificationPolicy
{
    public const TIMEZONE = 'Asia/Kuala_Lumpur';

    public const FOLLOW_UP_DELAY_DAYS = 7;

    public const EVENT_WINDOW_DAYS = 7;

    public static function optedIn(User $user, string $preference, CarbonInterface $at): bool
    {
        $activation = $user->getAttribute($preference.'_at');

        return (bool) $user->is_active && ! $user->isAdmin() && $user->hasVerifiedEmail()
            && (bool) $user->getAttribute($preference)
            && $activation !== null && $activation->lte($at);
    }

    public static function dailyDate(User $user, CarbonInterface $at): ?string
    {
        if (! self::optedIn($user, 'daily_activity_reminders_enabled', $at)
            || ! preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $user->daily_activity_reminder_time ?? '')) {
            return null;
        }
        $local = CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE);
        $due = $local->startOfDay()->setTimeFromTimeString($user->daily_activity_reminder_time);

        return $due->lte($at) && $user->daily_activity_reminders_enabled_at->lte($due)
            ? $local->format('Y-m-d') : null;
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    public static function previousMonth(CarbonInterface $at): array
    {
        $end = CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE)->startOfMonth();

        return [$end->subMonth(), $end];
    }

    public static function publicationKey(EducationalArticle $article): string
    {
        return 'article:'.$article->id.':published:'.$article->published_at->copy()->utc()->format('YmdHis_u');
    }

    public static function followUpDue(User $user, PredictionResult $prediction, CarbonInterface $at): bool
    {
        $assessed = $prediction->assessment_date;
        $record = $prediction->healthRecord;

        return (int) $prediction->user_id === (int) $user->id
            && $record !== null && (int) $record->user_id === (int) $user->id
            && self::optedIn($user, 'assessment_followups_enabled', $at)
            && $assessed !== null && $assessed->gte($user->assessment_followups_enabled_at)
            && $prediction->isCdc()
            && $prediction->predicted_outcome === 1
            && is_string($prediction->model_version) && $prediction->model_version !== ''
            && ! $prediction->hasTestOrDemoVersion()
            && $assessed->copy()->addDays(self::FOLLOW_UP_DELAY_DAYS)->lte($at)
            && $assessed->copy()->addDays(self::FOLLOW_UP_DELAY_DAYS + self::EVENT_WINDOW_DAYS)->gt($at);
    }

    public static function available(User $user, NotificationDelivery $delivery, NotificationDeliveryStore $store, CarbonInterface $at): bool
    {
        if (! $store->sourceIsAvailable($user, $delivery->source_type, $delivery->source_id)) {
            return false;
        }
        if ($delivery->type === 'daily_activity_reminder' && str_starts_with($delivery->deduplication_key, 'day:')) {
            return $delivery->deduplication_key === 'day:'.self::dailyDate($user, $at);
        }
        if ($delivery->type === 'monthly_health_summary' && str_starts_with($delivery->deduplication_key, 'month:')) {
            [$start] = self::previousMonth($at);

            return self::optedIn($user, 'monthly_summaries_enabled', $at)
                && $user->monthly_summaries_enabled_at->lte($start)
                && $delivery->deduplication_key === 'month:'.$start->format('Y-m');
        }
        if ($delivery->type === 'education_update' && str_contains($delivery->deduplication_key, ':published:')) {
            $article = $store->article((int) $user->id, (int) $delivery->source_id);

            return $article !== null && self::educationPublicationIsEligible($user, $article, $at)
                && $delivery->deduplication_key === self::publicationKey($article);
        }
        if ($delivery->type === 'assessment_follow_up') {
            $prediction = $store->prediction((int) $user->id, (int) $delivery->source_id);

            return $delivery->source_type === 'prediction_result' && $prediction !== null
                && $delivery->deduplication_key === 'prediction:'.$prediction->id.':follow-up'
                && self::followUpDue($user, $prediction, $at);
        }

        // Preserve the Phase 2 generic event API; generators always use the canonical keys above.
        return true;
    }

    public static function educationPublicationIsEligible(
        User $user,
        EducationalArticle $article,
        CarbonInterface $at,
    ): bool {
        $notBefore = config('notifications.education_delivery_not_before');
        if (! self::optedIn($user, 'education_notifications_enabled', $at)
            || $article->published_at === null
            || ! is_string($notBefore)
            || trim($notBefore) === '') {
            return false;
        }

        $cutoff = CarbonImmutable::parse($notBefore);

        return $article->published_at->gte($user->education_notifications_enabled_at)
            && $article->published_at->gte($cutoff)
            && $article->published_at->lte($at)
            && $article->published_at->gt(CarbonImmutable::instance($at)->subDays(self::EVENT_WINDOW_DAYS));
    }
}
