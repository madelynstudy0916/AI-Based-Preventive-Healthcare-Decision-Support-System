<?php

namespace App\Services;

use App\Models\HealthRecord;
use App\Models\User;

class AssessmentNotificationService
{
    public function assessmentCompleted(User $user, HealthRecord $record): bool
    {
        $actionUrl = route('health-reports.index', [
            'start_date' => $record->assessment_date->toDateString(),
            'end_date' => $record->assessment_date->toDateString(),
        ]);

        return $this->createOnce($user, $record, 'assessment_completed', "assessment-completed:{$record->id}", [
            'title' => 'Assessment completed',
            'message' => 'Your health assessment has been saved. Open your report to review its result.',
            'action_url' => $actionUrl,
            'data' => ['health_record_id' => $record->id],
        ]);
    }

    public function higherEstimatedLikelihood(
        User $user,
        HealthRecord $record,
        float $probability,
        float $threshold,
    ): bool {
        $actionUrl = route('health-reports.index', [
            'start_date' => $record->assessment_date->toDateString(),
            'end_date' => $record->assessment_date->toDateString(),
        ]);

        return $this->createOnce($user, $record, 'higher_estimated_likelihood', "higher-likelihood:{$record->id}", [
            'title' => 'Higher estimated likelihood alert',
            'message' => 'This alert appeared because this assessment’s prototype model score met the training-selected threshold for the Pima dataset’s positive outcome. This is not a diagnosis or a clinically validated risk category. Consider discussing the result with a qualified healthcare professional.',
            'action_url' => $actionUrl,
            'data' => [
                'health_record_id' => $record->id,
                'probability' => $probability,
                'threshold' => $threshold,
            ],
        ]);
    }

    public function reminder(User $user, HealthRecord $lastRecord, int $intervalNumber, int $intervalDays): bool
    {
        return $this->createOnce(
            $user,
            null,
            'health_update_reminder',
            "health-update-reminder:{$lastRecord->id}:{$intervalNumber}",
            [
                'title' => 'Health update reminder',
                'message' => "It has been {$intervalDays} days since your last saved health record. You can add an update whenever appropriate.",
                'action_url' => route('prediction.create'),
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
        string $type,
        string $key,
        array $attributes,
    ): bool {
        return $user->inAppNotifications()->firstOrCreate(
            ['deduplication_key' => $key],
            [
                'health_record_id' => $record?->id,
                'type' => $type,
                ...$attributes,
            ],
        )->wasRecentlyCreated;
    }
}
