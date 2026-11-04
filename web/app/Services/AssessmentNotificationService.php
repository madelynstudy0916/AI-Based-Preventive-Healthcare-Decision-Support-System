<?php

namespace App\Services;

use App\Models\HealthRecord;
use App\Models\PredictionResult;
use App\Models\User;
use App\Support\DisplayTime;

class AssessmentNotificationService
{
    public function assessmentCompleted(
        PredictionResult $prediction,
        bool $includesAlert,
        float $threshold,
    ): bool {
        $record = $prediction->healthRecord;
        $user = $prediction->user;
        $actionUrl = route('health-reports.index', [
            'start_date' => DisplayTime::format($record->assessment_date, 'Y-m-d'),
            'end_date' => DisplayTime::format($record->assessment_date, 'Y-m-d'),
        ]);
        if ($prediction->isCdc()) {
            $actionUrl = route('prediction.show', $prediction->id);
            $includesAlert = false;
        }

        $message = $includesAlert
            ? 'This alert appeared because this assessment’s prototype model score met the training-selected threshold for the Pima dataset’s positive outcome. This is not a diagnosis or a clinically validated risk category. Consider discussing the result with a qualified healthcare professional.'
            : 'Your health assessment has been saved. Open your report to review its result.';

        return $this->createOnce(
            $user,
            $record,
            $prediction,
            'assessment_completed',
            "assessment-completed:{$prediction->id}",
            [
                'title' => $includesAlert
                    ? 'Assessment completed: higher estimated likelihood alert'
                    : 'Assessment completed',
                'message' => $message,
                'action_url' => $actionUrl,
                'data' => [
                    'health_record_id' => $record->id,
                    'prediction_result_id' => $prediction->id,
                    'higher_estimated_likelihood' => $includesAlert,
                    'probability' => $includesAlert ? $prediction->probability_of_outcome_1 : null,
                    'threshold' => $includesAlert ? $threshold : null,
                ],
            ],
        );
    }

    public function reminder(User $user, HealthRecord $lastRecord, int $intervalNumber, int $intervalDays): bool
    {
        return $this->createOnce(
            $user,
            null,
            null,
            'health_update_reminder',
            "health-update-reminder:{$lastRecord->id}:{$intervalDays}:{$intervalNumber}",
            [
                'title' => 'Health update reminder',
                'message' => 'Review your saved health information and add any updates available to you. No new tests are required.',
                'action_url' => route('health-records.create'),
                'data' => [
                    'last_health_record_id' => $lastRecord->id,
                    'interval_number' => $intervalNumber,
                    'interval_days' => $intervalDays,
                ],
            ],
        );
    }

    private function createOnce(
        User $user,
        ?HealthRecord $record,
        ?PredictionResult $prediction,
        string $type,
        string $key,
        array $attributes,
    ): bool {
        return $user->inAppNotifications()->firstOrCreate(
            ['deduplication_key' => $key],
            [
                'health_record_id' => $record?->id,
                'prediction_result_id' => $prediction?->id,
                'type' => $type,
                ...$attributes,
            ],
        )->wasRecentlyCreated;
    }
}
