<?php

namespace App\Services;

use App\Mail\AssessmentReadyMail;
use App\Mail\HealthUpdateReminderMail;
use App\Models\PredictionResult;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class EmailDeliveryService
{
    public function assessmentReady(
        PredictionResult $prediction,
    ): void {
        $user = $prediction->user;
        $record = $prediction->healthRecord;
        $attemptedAt = now();

        try {
            $created = DB::table('assessment_email_deliveries')->insertOrIgnore([
                'prediction_result_id' => $prediction->id,
                'user_id' => $user->id,
                'attempted_at' => $attemptedAt,
                'created_at' => $attemptedAt,
                'updated_at' => $attemptedAt,
            ]);
        } catch (Throwable $exception) {
            Log::warning('Could not reserve an assessment email delivery.', [
                'prediction_result_id' => $prediction->id,
                'exception' => $exception::class,
            ]);

            return;
        }

        if ($created === 0) {
            return;
        }

        try {
            $reportUrl = route('health-reports.index', [
                'start_date' => $record->assessment_date->toDateString(),
                'end_date' => $record->assessment_date->toDateString(),
            ]);
            Mail::to($user->email)->send(new AssessmentReadyMail($reportUrl));

            DB::table('assessment_email_deliveries')
                ->where('prediction_result_id', $prediction->id)
                ->update(['sent_at' => now(), 'updated_at' => now()]);
        } catch (Throwable $exception) {
            try {
                DB::table('assessment_email_deliveries')
                    ->where('prediction_result_id', $prediction->id)
                    ->update(['failed_at' => now(), 'updated_at' => now()]);
            } catch (Throwable $recordingException) {
                Log::error('Could not record an assessment email delivery failure.', [
                    'prediction_result_id' => $prediction->id,
                    'exception' => $recordingException::class,
                ]);
            }

            Log::warning('Assessment email delivery failed.', [
                'prediction_result_id' => $prediction->id,
                'exception' => $exception::class,
            ]);
        }
    }

    public function healthUpdateReminder(User $user): void
    {
        try {
            Mail::to($user->email)->send(new HealthUpdateReminderMail(route('login')));
        } catch (Throwable $exception) {
            Log::warning('Health-update reminder email delivery failed.', [
                'user_id' => $user->id,
                'exception' => $exception::class,
            ]);
        }
    }
}
