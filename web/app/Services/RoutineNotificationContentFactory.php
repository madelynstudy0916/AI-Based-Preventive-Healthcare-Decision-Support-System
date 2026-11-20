<?php

namespace App\Services;

use App\Models\NotificationDelivery;
use App\Support\NotificationContent;
use Carbon\CarbonImmutable;

class RoutineNotificationContentFactory
{
    public function __construct(private readonly NotificationDeliveryStore $store) {}

    public function forDelivery(NotificationDelivery $delivery): ?NotificationContent
    {
        if ($delivery->type === 'daily_activity_reminder' && str_starts_with($delivery->deduplication_key, 'day:')) {
            return new NotificationContent('Daily activity reminder',
                'Make time for some everyday movement when it suits you. Choose an activity that feels comfortable for you.', route('home'));
        }
        if ($delivery->type === 'monthly_health_summary'
            && preg_match('/\Amonth:(\d{4})-(0[1-9]|1[0-2])\z/', $delivery->deduplication_key, $matches)) {
            $start = CarbonImmutable::create((int) $matches[1], (int) $matches[2], 1, 0, 0, 0, RoutineNotificationPolicy::TIMEZONE);
            $end = $start->addMonth();
            $records = $this->store->monthlyRecords((int) $delivery->user_id, $start, $end);
            $predictions = $records->sum(fn ($record) => $record->predictionResults->count());
            $message = $start->format('F Y').': '.$records->count().' saved health record(s) and '.$predictions.' assessment result(s).';
            if ($records->isEmpty()) {
                $message .= ' No saved information was available for this month.';
            } elseif ($records->count() < 2) {
                $message .= ' There is not enough history to compare records.';
            }
            $incomplete = $records->contains(function ($record): bool {
                foreach (['pregnancies', 'glucose', 'blood_pressure', 'skin_thickness', 'insulin', 'bmi', 'diabetes_pedigree_function', 'age'] as $field) {
                    $value = $record->getAttribute($field);
                    if (! is_numeric($value) || ! is_finite((float) $value)
                        || (float) $value < 0 || ($field !== 'pregnancies' && (float) $value === 0.0)) {
                        return true;
                    }
                }

                return false;
            });
            if ($incomplete) {
                $message .= ' Some measurements are missing or unavailable.';
            }
            $message .= ' These records do not confirm improvement or deterioration. Open your report to review the available information.';

            return new NotificationContent('Monthly health summary', $message, route('health-reports.index', [
                'start_date' => $start->format('Y-m-d'), 'end_date' => $end->subDay()->format('Y-m-d'),
            ]));
        }
        if ($delivery->type === 'assessment_follow_up') {
            $prediction = $this->store->prediction((int) $delivery->user_id, (int) $delivery->source_id);
            $date = $prediction?->assessment_date?->copy()->setTimezone(RoutineNotificationPolicy::TIMEZONE)->format('Y-m-d');

            return new NotificationContent('Review your saved assessment',
                'Take a moment to review your earlier assessment. Its higher estimated likelihood alert is not a diagnosis. Consider discussing the result with a qualified healthcare professional.',
                $date === null ? route('notifications.index') : route('health-reports.index', ['start_date' => $date, 'end_date' => $date]));
        }
        if ($delivery->type === 'education_update' && str_contains($delivery->deduplication_key, ':published:')) {
            return new NotificationContent('Health education update',
                'A published general health education article matches your saved interests. Open CarePulse to read it.',
                route('education.show', ['article' => $delivery->source_id]));
        }

        return null;
    }
}
