<?php

namespace App\Services;

use App\Models\EducationalArticle;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Support\NotificationContent;
use Carbon\CarbonImmutable;

class RoutineNotificationContentFactory
{
    public function __construct(private readonly NotificationDeliveryStore $store) {}

    public function forDelivery(NotificationDelivery $delivery): ?NotificationContent
    {
        if ($delivery->type === 'daily_activity_reminder' && str_starts_with($delivery->deduplication_key, 'day:')) {
            return new NotificationContent(
                'Your CarePulse activity reminder',
                'This is your activity reminder for today. Make time for an activity you enjoy, at a level that suits your ability and comfort.',
                route('home'),
                'Your CarePulse activity reminder',
                'Open CarePulse',
                route('profile.preferences.edit'),
            );
        }
        if ($delivery->type === 'monthly_health_summary'
            && preg_match('/\Amonth:(\d{4})-(0[1-9]|1[0-2])\z/', $delivery->deduplication_key, $matches)) {
            $start = CarbonImmutable::create((int) $matches[1], (int) $matches[2], 1, 0, 0, 0, RoutineNotificationPolicy::TIMEZONE);
            $end = $start->addMonth();
            $month = $start->format('F Y');
            $message = 'Take a moment to review your saved health information for '.$month.'. Open CarePulse to see your available records and trends.';

            return new NotificationContent(
                'Monthly review: '.$month,
                $message,
                route('health-reports.index', [
                    'start_date' => $start->format('Y-m-d'), 'end_date' => $end->subDay()->format('Y-m-d'),
                ]),
                'Your CarePulse monthly review: '.$month,
                'View monthly review',
                route('profile.preferences.edit'),
            );
        }
        if ($delivery->type === 'assessment_follow_up') {
            $prediction = $this->store->prediction((int) $delivery->user_id, (int) $delivery->source_id);
            $date = $prediction?->assessment_date?->copy()->setTimezone(RoutineNotificationPolicy::TIMEZONE)->format('Y-m-d');

            return new NotificationContent(
                'Your CarePulse follow-up reminder',
                'It is time for your scheduled CarePulse check-in. Review your previous assessment and update any information that has changed.',
                $date === null ? route('notifications.index') : route('health-reports.index', ['start_date' => $date, 'end_date' => $date]),
                'Your CarePulse follow-up reminder',
                'Open my check-in',
                route('profile.preferences.edit'),
            );
        }
        if ($delivery->type === 'education_update' && str_contains($delivery->deduplication_key, ':published:')) {
            $article = $this->store->article((int) $delivery->user_id, (int) $delivery->source_id);
            $title = filled($article?->title) ? trim((string) $article->title) : 'CarePulse education update';
            $matchExplanation = $article === null
                ? 'This article was selected based on your saved interests.'
                : $this->matchingExplanation((int) $delivery->user_id, $article);

            return new NotificationContent(
                'New CarePulse article: '.$title,
                'A newly published article, “'.$title.'”, matches your saved interests. '.$matchExplanation,
                route('education.show', ['article' => $delivery->source_id]),
                'New CarePulse article: '.$title,
                'Read article',
                route('profile.preferences.edit'),
            );
        }

        return null;
    }

    private function matchingExplanation(int $userId, EducationalArticle $article): string
    {
        $user = $this->store->user($userId);
        if ($user === null) {
            return 'This article was selected based on your saved interests.';
        }

        $preferences = $article->article_preferences;
        $matches = [];

        if (is_array($preferences)
            && array_key_exists('movement_interest', $preferences)
            && is_array($preferences['movement_interest'])
            && $user->movement_interest !== null
            && $user->movement_interest !== 'no_preference'
            && in_array($user->movement_interest, $preferences['movement_interest'], true)) {
            $matches[] = User::MOVEMENT_INTERESTS[$user->movement_interest] ?? $user->movement_interest;
        } elseif ($article->category === 'activity'
            && ($article->target_preference === null || $article->target_preference === $user->movement_interest)
            && $user->movement_interest !== null
            && $user->movement_interest !== 'no_preference'
            && (! is_array($preferences) || ! array_key_exists('movement_interest', $preferences))) {
            $matches[] = User::MOVEMENT_INTERESTS[$user->movement_interest] ?? $user->movement_interest;
        }

        if (is_array($preferences)
            && array_key_exists('food_pattern', $preferences)
            && is_array($preferences['food_pattern'])
            && $user->food_pattern !== null
            && $user->food_pattern !== 'no_preference'
            && in_array($user->food_pattern, $preferences['food_pattern'], true)) {
            $matches[] = User::FOOD_PATTERNS[$user->food_pattern] ?? $user->food_pattern;
        } elseif ($article->category === 'diet'
            && ($article->target_preference === null || $article->target_preference === $user->food_pattern)
            && $user->food_pattern !== null
            && $user->food_pattern !== 'no_preference'
            && (! is_array($preferences) || ! array_key_exists('food_pattern', $preferences))) {
            $matches[] = User::FOOD_PATTERNS[$user->food_pattern] ?? $user->food_pattern;
        }

        if ($matches === []) {
            return 'This article was selected based on your saved interests.';
        }

        return 'Matched interests: '.implode(' and ', array_unique($matches)).'.';
    }
}
