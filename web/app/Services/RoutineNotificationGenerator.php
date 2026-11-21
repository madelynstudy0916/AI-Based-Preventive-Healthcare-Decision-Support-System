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
        return $this->generateType($user, $at, 'daily_activity_reminder');
    }

    public function monthly(User $user, ?CarbonInterface $at = null): array
    {
        return $this->generateType($user, $at, 'monthly_health_summary');
    }

    public function followUps(User $user, ?CarbonInterface $at = null): array
    {
        return $this->generateType($user, $at, 'assessment_follow_up');
    }

    public function education(User $user, ?CarbonInterface $at = null): array
    {
        return $this->generateType($user, $at, 'education_update');
    }

    /** Read-only eligibility candidates; intentionally usable before activation. */
    public function preview(User $user, ?CarbonInterface $at = null, ?string $type = null): array
    {
        $at = CarbonImmutable::instance($at ?? now());
        if (! $user->is_active || $user->isAdmin() || ! $user->hasVerifiedEmail()) {
            return [];
        }
        $events = [];
        if ($type === null || $type === 'daily_activity_reminder') {
            $date = RoutineNotificationPolicy::dailyDate($user, $at);
            if ($date !== null) {
                $events[] = ['type' => 'daily_activity_reminder', 'key' => 'day:'.$date, 'sourceType' => null, 'sourceId' => null];
            }
        }
        if ($type === null || $type === 'monthly_health_summary') {
            [$start] = RoutineNotificationPolicy::previousMonth($at);
            if (RoutineNotificationPolicy::optedIn($user, 'monthly_summaries_enabled', $at) && $user->monthly_summaries_enabled_at->lte($start)) {
                $events[] = ['type' => 'monthly_health_summary', 'key' => 'month:'.$start->format('Y-m'), 'sourceType' => null, 'sourceId' => null];
            }
        }
        if (($type === null || $type === 'assessment_follow_up') && RoutineNotificationPolicy::optedIn($user, 'assessment_followups_enabled', $at)) {
            foreach ($this->store->followUpPredictions((int) $user->id, $at) as $prediction) {
                if (RoutineNotificationPolicy::followUpDue($user, $prediction, $at) && $this->store->recordedHigherLikelihood((int) $user->id, $prediction)) {
                    $events[] = ['type' => 'assessment_follow_up', 'key' => 'prediction:'.$prediction->id.':follow-up', 'sourceType' => 'prediction_result', 'sourceId' => (int) $prediction->id];
                }
            }
        }
        if (($type === null || $type === 'education_update') && RoutineNotificationPolicy::optedIn($user, 'education_notifications_enabled', $at)) {
            foreach ($this->store->articles((int) $user->id) as $article) {
                if ($article->published_at->gte($user->education_notifications_enabled_at) && $article->published_at->lte($at)
                    && $article->published_at->gt($at->subDays(RoutineNotificationPolicy::EVENT_WINDOW_DAYS))) {
                    $events[] = ['type' => 'education_update', 'key' => RoutineNotificationPolicy::publicationKey($article), 'sourceType' => 'educational_article', 'sourceId' => (int) $article->id];
                }
            }
        }

        return $events;
    }

    private function generateType(User $user, ?CarbonInterface $at, string $type): array
    {
        return $this->generate($user, $at, fn (User $fresh, CarbonImmutable $clock) => array_map(
            fn (array $event) => $this->delivery->create($fresh, ...$event), $this->preview($fresh, $clock, $type),
        ));
    }

    private function generate(User $user, ?CarbonInterface $at, Closure $operation): array
    {
        if (! config('notifications.routine_delivery_enabled', false)) {
            return [];
        }
        $at = CarbonImmutable::instance($at ?? now());

        // User-first locking, including nested delivery creation. No mail is invoked here.
        return $this->store->forUser((int) $user->id, function (User $fresh) use ($at, $operation): array {
            if (! $fresh->is_active || $fresh->isAdmin() || ! $fresh->hasVerifiedEmail()) {
                return [];
            }

            return array_values(array_filter($operation($fresh, $at)));
        });
    }
}
