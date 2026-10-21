<?php

namespace Tests\Feature;

use App\Mail\HealthUpdateReminderMail;
use App\Models\HealthRecord;
use App\Models\PredictionResult;
use App\Models\User;
use App\Services\AssessmentNotificationService;
use App\Support\DisplayTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    private const MEASUREMENTS = [
        'pregnancies' => 2,
        'glucose' => 120,
        'blood_pressure' => 70,
        'skin_thickness' => 20,
        'insulin' => 80,
        'bmi' => 25.5,
        'diabetes_pedigree_function' => 0.5,
        'age' => 35,
        'measured_at' => '2026-06-12T14:30',
    ];

    public function test_assessment_notification_is_linked_and_deduplicated_per_prediction_result(): void
    {
        $user = User::factory()->create();
        $record = $this->createRecord($user);
        $prediction = $this->createPredictionResult($user, $record);
        $notifications = app(AssessmentNotificationService::class);

        $notifications->assessmentCompleted($prediction, true, 0.291);
        $notifications->assessmentCompleted($prediction, true, 0.291);

        $this->assertDatabaseCount('in_app_notifications', 1);
        $this->assertDatabaseHas('in_app_notifications', [
            'user_id' => $user->id,
            'health_record_id' => $record->id,
            'prediction_result_id' => $prediction->id,
            'type' => 'assessment_completed',
            'deduplication_key' => "assessment-completed:{$prediction->id}",
        ]);
        $notification = $user->inAppNotifications()->firstOrFail();
        $this->assertStringContainsString('higher estimated likelihood', strtolower($notification->title));
        $this->assertStringContainsString('not a diagnosis', $notification->message);
        $this->assertSame($prediction->id, $notification->predictionResult->id);
    }

    public function test_user_can_see_unread_status_mark_their_notification_read_and_cannot_mark_another_users_item(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $record = $this->createRecord($owner);
        $prediction = $this->createPredictionResult($owner, $record);
        app(AssessmentNotificationService::class)->assessmentCompleted($prediction, false, 0.291);
        $notification = $owner->inAppNotifications()->firstOrFail();

        $this->actingAs($owner)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('1 unread notification(s)')
            ->assertSee('Unread')
            ->assertSee('Assessment completed')
            ->assertSee(route('health-reports.index', [
                'start_date' => DisplayTime::format($record->assessment_date, 'Y-m-d'),
                'end_date' => DisplayTime::format($record->assessment_date, 'Y-m-d'),
            ]));

        $this->actingAs($otherUser)
            ->patch(route('notifications.read', $notification))
            ->assertNotFound();
        $this->assertNull($notification->fresh()->read_at);

        $this->actingAs($owner)
            ->patch(route('notifications.read', $notification))
            ->assertRedirect(route('notifications.index'));
        $this->assertNotNull($notification->fresh()->read_at);

        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('0 unread notification(s)')
            ->assertSee('Read');
    }

    public function test_higher_likelihood_notification_requires_selected_score_to_meet_threshold_and_evaluation_gate(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        Http::fake(['127.0.0.1:5001/predict' => $this->predictionResponse(0.29)]);

        $this->actingAs($user)->post('/prediction', self::MEASUREMENTS)->assertRedirect();
        $this->assertDatabaseCount('in_app_notifications', 1);
        $notification = $user->inAppNotifications()->firstOrFail();
        $this->assertFalse($notification->data['higher_estimated_likelihood']);
        $this->assertStringNotContainsString('higher estimated likelihood', strtolower($notification->title));

        $evaluationPath = config('model_evaluation.results_path');
        $original = file_get_contents($evaluationPath);
        $evaluation = json_decode($original, true, 512, JSON_THROW_ON_ERROR);
        $evaluation['held_out_test']['alert_eligible'] = false;
        $temporaryPath = tempnam(sys_get_temp_dir(), 'model-selection-');
        $this->assertNotFalse($temporaryPath);
        file_put_contents($temporaryPath, json_encode($evaluation, JSON_THROW_ON_ERROR));
        config(['model_evaluation.results_path' => $temporaryPath]);

        try {
            Http::fake(['127.0.0.1:5001/predict' => $this->predictionResponse(0.9)]);
            $this->actingAs(User::factory()->create())->post('/prediction', self::MEASUREMENTS)->assertRedirect();
            $this->assertDatabaseCount('health_records', 2);
            $this->assertDatabaseCount('in_app_notifications', 2);
            $this->assertDatabaseMissing('in_app_notifications', ['title' => 'Assessment completed: higher estimated likelihood alert']);
        } finally {
            unlink($temporaryPath);
        }
    }

    public function test_reminders_are_opt_in_and_repeat_only_once_per_30_day_interval(): void
    {
        Mail::fake();
        $user = User::factory()->create(['health_update_reminders_enabled' => true]);
        $now = Carbon::parse('2026-10-14 12:00:00');
        Carbon::setTestNow($now->copy()->subDays(31));
        $record = $this->createRecord($user);
        Carbon::setTestNow($now);

        try {
            $this->artisan('health-reminders:send')
                ->expectsOutput('Processed 1 due health-update reminder cycle(s).')
                ->assertExitCode(0);
            $this->artisan('health-reminders:send')
                ->expectsOutput('Processed 1 due health-update reminder cycle(s).')
                ->assertExitCode(0);
            $this->assertDatabaseCount('in_app_notifications', 1);
            $this->assertDatabaseHas('in_app_notifications', [
                'user_id' => $user->id,
                'health_record_id' => null,
                'type' => 'health_update_reminder',
                'deduplication_key' => "health-update-reminder:{$record->id}:30:1",
            ]);
            Mail::assertSent(HealthUpdateReminderMail::class, fn ($mail) => $mail->hasTo($user->email)
                && $mail->recordEntryUrl === route('health-records.create'));
            Mail::assertSentTimes(HealthUpdateReminderMail::class, 1);

            Carbon::setTestNow($now->copy()->addDays(30));
            $this->artisan('health-reminders:send')
                ->expectsOutput('Processed 1 due health-update reminder cycle(s).')
                ->assertExitCode(0);
            $this->assertDatabaseCount('in_app_notifications', 2);
            $this->assertDatabaseHas('in_app_notifications', [
                'deduplication_key' => "health-update-reminder:{$record->id}:30:2",
            ]);
            Mail::assertSentTimes(HealthUpdateReminderMail::class, 2);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_disabled_reminders_are_not_created_and_interval_is_user_selected(): void
    {
        Mail::fake();
        $user = User::factory()->create(['health_update_reminders_enabled' => false]);
        $now = Carbon::parse('2026-10-14 12:00:00');
        Carbon::setTestNow($now->copy()->subDays(9));
        $this->createRecord($user);
        $enabledUser = User::factory()->create([
            'health_update_reminders_enabled' => true,
            'health_update_reminder_interval_days' => 7,
        ]);
        $this->createRecord($enabledUser);
        Carbon::setTestNow($now);

        try {
            $this->artisan('health-reminders:send')
                ->expectsOutput('Processed 1 due health-update reminder cycle(s).')
                ->assertExitCode(0);
            $this->assertDatabaseCount('in_app_notifications', 1);
            $this->assertDatabaseHas('in_app_notifications', [
                'user_id' => $enabledUser->id,
                'type' => 'health_update_reminder',
            ]);
            $this->assertDatabaseMissing('in_app_notifications', [
                'user_id' => $user->id,
                'type' => 'health_update_reminder',
            ]);
            Mail::assertSent(HealthUpdateReminderMail::class, fn ($mail) => $mail->hasTo($enabledUser->email));
            Mail::assertNotSent(HealthUpdateReminderMail::class, fn ($mail) => $mail->hasTo($user->email));
        } finally {
            Carbon::setTestNow();
        }
    }

    private function createRecord(User $user): HealthRecord
    {
        return $user->healthRecords()->create([
            'assessment_date' => now(),
            'health_information_submitted_at' => now(),
            'measured_at' => now(),
            ...array_diff_key(self::MEASUREMENTS, ['measured_at' => true]),
        ]);
    }

    private function createPredictionResult(User $user, HealthRecord $record): PredictionResult
    {
        return $user->predictionResults()->create([
            'health_record_id' => $record->id,
            'assessment_date' => $record->assessment_date,
            'model_name' => 'logistic_regression',
            'model_version' => 'test-1',
            'predicted_outcome' => 1,
            'probability_of_outcome_1' => 0.8,
        ]);
    }

    private function predictionResponse(float $probability): array
    {
        return [
            'predictions' => [
                'logistic_regression' => [
                    'predicted_outcome' => (int) ($probability >= 0.291435),
                    'probability_of_outcome_1' => $probability,
                ],
            ],
        ];
    }
}
