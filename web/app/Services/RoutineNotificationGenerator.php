<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;

class RoutineNotificationGenerator
{
    public function __construct(
        private readonly NotificationDeliveryStore $store,
        private readonly NotificationDeliveryService $delivery,
    ) {}

    public function daily(User $user, ?CarbonInterface $at = null): array
    {
        return $this->generate($user, $at, function (User $fresh, CarbonImmutable $at): array {
            $date = RoutineNotificationPolicy::dailyDate($fresh, $at);

            return $date === null ? [] : [$this->delivery->create($fresh, 'daily_activity_reminder', 'day:'.$date)];
        });
    }

    public function monthly(User $user, ?CarbonInterface $at = null): array
    {
        return $this->generate($user, $at, function (User $fresh, CarbonImmutable $at): array {
            [$start] = RoutineNotificationPolicy::previousMonth($at);
            if (! RoutineNotificationPolicy::optedIn($fresh, 'monthly_summaries_enabled', $at)
                || $fresh->monthly_summaries_enabled_at->gt($start)) {
                return [];
            }

            return [$this->delivery->create($fresh, 'monthly_health_summary', 'month:'.$start->format('Y-m'))];
        });
    }

    public function followUps(User $user, ?CarbonInterface $at = null): array
    {
        return $this->generate($user, $at, function (User $fresh, CarbonImmutable $at): array {
            if (! RoutineNotificationPolicy::optedIn($fresh, 'assessment_followups_enabled', $at)) {
                return [];
            }
            $deliveries = [];
            foreach ($this->store->followUpPredictions((int) $fresh->id, $at) as $prediction) {
                if (RoutineNotificationPolicy::followUpDue($fresh, $prediction, $at)
                    && $this->store->recordedHigherLikelihood((int) $fresh->id, $prediction)) {
                    $deliveries[] = $this->delivery->create($fresh, 'assessment_follow_up', 'prediction:'.$prediction->id.':follow-up', 'prediction_result', (int) $prediction->id);
                }
            }

            return $deliveries;
        });
    }

    public function education(User $user, ?CarbonInterface $at = null): array
    {
        return $this->generate($user, $at, function (User $fresh, CarbonImmutable $at): array {
            if (! RoutineNotificationPolicy::optedIn($fresh, 'education_notifications_enabled', $at)) {
                return [];
            }
            $deliveries = [];
            foreach ($this->store->articles((int) $fresh->id) as $article) {
                if ($article->published_at->gte($fresh->education_notifications_enabled_at)
                    && $article->published_at->lte($at)
                    && $article->published_at->gt($at->subDays(RoutineNotificationPolicy::EVENT_WINDOW_DAYS))) {
                    $deliveries[] = $this->delivery->create($fresh, 'education_update', RoutineNotificationPolicy::publicationKey($article), 'educational_article', (int) $article->id);
                }
            }

            return $deliveries;
        });
    }

    private function generate(User $user, ?CarbonInterface $at, Closure $operation): array
    {
        if (! config('notifications.routine_delivery_enabled', false)) {
            return [];
        }
        $at = CarbonImmutable::instance($at ?? now());

        // User-first locking, including nested delivery creation. No mail is invoked here.
        return $this->store->forUser((int) $user->id, function (User $fresh) use ($at, $operation): array {
            if ($fresh->role === 'admin' || ! $fresh->hasVerifiedEmail()) {
                return [];
            }

            return array_values(array_filter($operation($fresh, $at)));
        });
    }
}
