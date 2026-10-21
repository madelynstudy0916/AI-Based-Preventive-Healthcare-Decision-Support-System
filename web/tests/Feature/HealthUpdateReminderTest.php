<?php

namespace Tests\Feature;

use App\Mail\HealthUpdateReminderMail;
use App\Models\HealthRecord;
use App\Models\User;
use App\Services\EmailDeliveryService;
use App\Services\HealthUpdateReminderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Mockery;
use RuntimeException;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class HealthUpdateReminderTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    public function test_reminder_timing_uses_each_users_selected_interval_and_only_sends_when_due(): void
    {
        Mail::fake();
        $now = Carbon::parse('2026-10-21 08:00:00');

        foreach ([7, 14, 30] as $interval) {
            $dueUser = User::factory()->create([
                'health_update_reminders_enabled' => true,
                'health_update_reminder_interval_days' => $interval,
            ]);
            $this->createRecordAt($dueUser, $now->copy()->subDays($interval));

            $notDueUser = User::factory()->create([
                'health_update_reminders_enabled' => true,
                'health_update_reminder_interval_days' => $interval,
            ]);
            $this->createRecordAt($notDueUser, $now->copy()->subDays($interval)->addSecond());
        }

        Carbon::setTestNow($now);
        try {
            $this->artisan('health-reminders:send')
                ->expectsOutput('Processed 3 due health-update reminder cycle(s).')
                ->assertExitCode(0);

            $this->assertDatabaseCount('in_app_notifications', 3);
            $this->assertDatabaseCount('health_update_reminder_deliveries', 3);
            Mail::assertSentTimes(HealthUpdateReminderMail::class, 3);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_dry_run_lists_due_reminders_without_creating_records_or_sending_mail(): void
    {
        Mail::fake();
        $now = Carbon::parse('2026-10-21 08:00:00');
        $user = User::factory()->create([
            'health_update_reminders_enabled' => true,
            'health_update_reminder_interval_days' => 7,
        ]);
        $record = $this->createRecordAt($user, $now->copy()->subDays(7));
        $otherUser = User::factory()->create([
            'health_update_reminders_enabled' => true,
            'health_update_reminder_interval_days' => 7,
        ]);
        $this->createRecordAt($otherUser, $now->copy()->subDays(7));
        Carbon::setTestNow($now);

        try {
            $this->artisan("health-reminders:dry-run --user={$user->id}")
                ->expectsTable(
                    ['User ID', 'Health record ID', 'Interval (days)', 'Cycle', 'Due at'],
                    [[$user->id, $record->id, 7, 1, $now->toDateTimeString()]],
                )
                ->assertExitCode(0);

            $this->assertDatabaseCount('in_app_notifications', 0);
            $this->assertDatabaseCount('health_update_reminder_deliveries', 0);
            Mail::assertNothingOutgoing();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_disabled_unverified_and_recordless_users_are_excluded(): void
    {
        Mail::fake();
        $now = Carbon::parse('2026-10-21 08:00:00');
        $disabled = User::factory()->create([
            'health_update_reminders_enabled' => false,
            'health_update_reminder_interval_days' => 7,
        ]);
        $unverified = User::factory()->unverified()->create([
            'health_update_reminders_enabled' => true,
            'health_update_reminder_interval_days' => 7,
        ]);
        $recordless = User::factory()->create([
            'health_update_reminders_enabled' => true,
            'health_update_reminder_interval_days' => 7,
        ]);

        foreach ([$disabled, $unverified] as $user) {
            $this->createRecordAt($user, $now->copy()->subDays(8));
        }

        Carbon::setTestNow($now);
        try {
            $this->artisan('health-reminders:send')
                ->expectsOutput('Processed 0 due health-update reminder cycle(s).')
                ->assertExitCode(0);

            $this->assertDatabaseCount('in_app_notifications', 0);
            $this->assertDatabaseCount('health_update_reminder_deliveries', 0);
            Mail::assertNothingOutgoing();
            $this->assertFalse($recordless->healthRecords()->exists());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_a_new_health_record_cancels_a_previously_overdue_reminder(): void
    {
        Mail::fake();
        $now = Carbon::parse('2026-10-21 08:00:00');
        $user = User::factory()->create([
            'health_update_reminders_enabled' => true,
            'health_update_reminder_interval_days' => 7,
        ]);
        $oldRecord = $this->createRecordAt($user, $now->copy()->subDays(30));
        $latestRecord = $this->createRecordAt($user, $now->copy()->subDay());
        Carbon::setTestNow($now);

        try {
            $this->artisan('health-reminders:send')
                ->expectsOutput('Processed 0 due health-update reminder cycle(s).')
                ->assertExitCode(0);

            $this->assertDatabaseCount('in_app_notifications', 0);
            $this->assertDatabaseMissing('health_update_reminder_deliveries', [
                'health_record_id' => $oldRecord->id,
            ]);
            $this->assertDatabaseMissing('health_update_reminder_deliveries', [
                'health_record_id' => $latestRecord->id,
            ]);
            Mail::assertNothingOutgoing();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_repeated_scheduler_runs_only_send_once_for_a_reminder_cycle(): void
    {
        Mail::fake();
        $now = Carbon::parse('2026-10-21 08:00:00');
        $user = User::factory()->create([
            'health_update_reminders_enabled' => true,
            'health_update_reminder_interval_days' => 7,
        ]);
        $record = $this->createRecordAt($user, $now->copy()->subDays(14));
        Carbon::setTestNow($now);

        try {
            $this->artisan('health-reminders:send')->assertExitCode(0);
            $this->artisan('health-reminders:send')->assertExitCode(0);

            $this->assertDatabaseCount('in_app_notifications', 1);
            $this->assertDatabaseHas('in_app_notifications', [
                'deduplication_key' => "health-update-reminder:{$record->id}:7:2",
                'action_url' => route('health-records.create'),
            ]);
            $this->assertDatabaseHas('health_update_reminder_deliveries', [
                'user_id' => $user->id,
                'health_record_id' => $record->id,
                'interval_days' => 7,
                'cycle_number' => 2,
                'email_attempts' => 1,
            ]);
            Mail::assertSentTimes(HealthUpdateReminderMail::class, 1);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_failed_email_is_recorded_and_can_retry_without_duplicating_in_app_notice(): void
    {
        $now = Carbon::parse('2026-10-21 08:00:00');
        $user = User::factory()->create([
            'health_update_reminders_enabled' => true,
            'health_update_reminder_interval_days' => 7,
        ]);
        $record = $this->createRecordAt($user, $now->copy()->subDays(7));
        Carbon::setTestNow($now);

        Mail::fake();
        $emailDelivery = Mockery::mock(EmailDeliveryService::class);
        $emailDelivery->shouldReceive('healthUpdateReminder')
            ->once()
            ->andThrow(new RuntimeException('Simulated mail transport failure.'));
        $emailDelivery->shouldReceive('healthUpdateReminder')
            ->once()
            ->andReturnNull();
        $this->app->instance(EmailDeliveryService::class, $emailDelivery);

        try {
            $this->artisan('health-reminders:send')->assertExitCode(0);

            $this->assertDatabaseHas('health_update_reminder_deliveries', [
                'health_record_id' => $record->id,
                'email_attempts' => 1,
                'email_failed_at' => $now->toDateTimeString(),
                'email_sent_at' => null,
                'email_last_error' => RuntimeException::class,
            ]);
            $this->assertDatabaseCount('in_app_notifications', 1);

            $this->artisan('health-reminders:send')->assertExitCode(0);

            $this->assertDatabaseHas('health_update_reminder_deliveries', [
                'health_record_id' => $record->id,
                'email_attempts' => 2,
                'email_sent_at' => $now->toDateTimeString(),
                'email_failed_at' => $now->toDateTimeString(),
            ]);
            $this->assertDatabaseCount('in_app_notifications', 1);
            Mail::assertNothingOutgoing();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_record_only_entry_is_authenticated_and_does_not_run_a_prediction(): void
    {
        Mail::fake();
        $this->get(route('health-records.create'))
            ->assertRedirect(route('login'));
        $this->post(route('health-records.store'), ['glucose' => 101])
            ->assertRedirect(route('login'));

        $user = User::factory()->create();
        $existingAssessment = $user->healthRecords()->create([
            'assessment_date' => now(),
            'measured_at' => now(),
            'health_information_submitted_at' => now(),
            'pregnancies' => 2,
            'glucose' => 120,
            'blood_pressure' => 70,
            'skin_thickness' => 20,
            'insulin' => 80,
            'bmi' => 25.5,
            'diabetes_pedigree_function' => 0.5,
            'age' => 35,
        ]);
        $existingPrediction = $user->predictionResults()->create([
            'health_record_id' => $existingAssessment->id,
            'assessment_date' => $existingAssessment->assessment_date,
            'model_name' => 'logistic_regression',
            'model_version' => 'test-1',
            'predicted_outcome' => 1,
            'probability_of_outcome_1' => 0.8,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-10-21 14:27:00', 'UTC'));
        $this->actingAs($user)
            ->get(route('health-records.create'))
            ->assertOk()
            ->assertSee('leave any field blank')
            ->assertSee('no new laboratory tests or prediction assessment are required');

        $this->post(route('health-records.store'), [
            'glucose' => '101',
            'measured_at' => '2026-10-21T22:27',
        ])->assertRedirect(route('health-records.create'));

        $this->assertDatabaseCount('health_records', 2);
        $this->assertDatabaseHas('health_records', [
            'user_id' => $user->id,
            'glucose' => 101,
            'bmi' => null,
            'measured_at' => '2026-10-21 14:27:00',
        ]);
        $this->assertDatabaseCount('prediction_results', 1);
        $this->assertSame(
            0.8,
            $existingPrediction->fresh()->probability_of_outcome_1,
        );
        $this->assertCount(
            0,
            $user->healthRecords()->latest('id')->firstOrFail()->predictionResults,
        );

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('health-records.create'))
            ->assertRedirect(route('admin.dashboard'));

        Carbon::setTestNow();
    }

    public function test_reminder_migration_allows_partial_values_and_preserves_measured_at_definition(): void
    {
        $columns = collect(DB::select('PRAGMA table_info(health_records)'))
            ->keyBy('name');

        foreach ([
            'pregnancies',
            'glucose',
            'blood_pressure',
            'skin_thickness',
            'insulin',
            'bmi',
            'diabetes_pedigree_function',
            'age',
        ] as $name) {
            $this->assertSame('numeric', strtolower($columns[$name]->type));
            $this->assertSame(0, (int) $columns[$name]->notnull);
        }

        $this->assertSame('datetime', strtolower($columns['measured_at']->type));
        $this->assertSame(0, (int) $columns['measured_at']->notnull);
        $this->assertTrue(collect(Schema::getIndexes('health_records'))
            ->contains(fn (array $index): bool => $index['columns'] === ['measured_at']));
    }

    public function test_health_update_email_contains_no_health_values_or_prediction_content(): void
    {
        Mail::fake();
        $now = Carbon::parse('2026-10-21 08:00:00');
        $user = User::factory()->create([
            'health_update_reminders_enabled' => true,
            'health_update_reminder_interval_days' => 7,
        ]);
        $this->createRecordAt($user, $now->copy()->subDays(7));
        Carbon::setTestNow($now);

        try {
            $this->artisan('health-reminders:send')->assertExitCode(0);

            Mail::assertSent(HealthUpdateReminderMail::class, function (HealthUpdateReminderMail $mail) use ($user): bool {
                $content = $mail->render();

                return $mail->hasTo($user->email)
                    && $mail->recordEntryUrl === route('health-records.create')
                    && str_contains($content, 'do not need to obtain new tests')
                    && ! str_contains($content, 'probability')
                    && ! str_contains($content, 'classification');
            });
        } finally {
            Carbon::setTestNow();
        }
    }

    private function createRecordAt(User $user, Carbon $createdAt): HealthRecord
    {
        Carbon::setTestNow($createdAt);

        return $user->healthRecords()->create([
            'assessment_date' => $createdAt,
            'health_information_submitted_at' => $createdAt,
            'glucose' => 120,
        ]);
    }

    public function test_rerunning_the_same_prediction_does_not_reset_health_update_due_time(): void
    {
        Mail::fake();
        Http::fake([
            '127.0.0.1:5001/predict' => Http::response([
                'predictions' => [
                    'logistic_regression' => [
                        'predicted_outcome' => 0,
                        'probability_of_outcome_1' => 0.1,
                    ],
                ],
            ]),
        ]);
        $user = User::factory()->create([
            'health_update_reminders_enabled' => true,
            'health_update_reminder_interval_days' => 7,
        ]);
        $submittedAt = Carbon::parse('2026-10-01 08:00:00');
        $measurements = [
            'pregnancies' => 2,
            'glucose' => 120,
            'blood_pressure' => 70,
            'skin_thickness' => 20,
            'insulin' => 80,
            'bmi' => 25.5,
            'diabetes_pedigree_function' => 0.5,
            'age' => 35,
            'measured_at' => '2026-10-01T08:00',
        ];
        Carbon::setTestNow($submittedAt);

        try {
            $this->actingAs($user)
                ->post(route('prediction.store'), $measurements)
                ->assertRedirect();
            $originalSubmissionTime = $user->healthRecords()->firstOrFail()
                ->health_information_submitted_at;

            Carbon::setTestNow($submittedAt->copy()->addDays(8));
            $this->actingAs($user)
                ->post(route('prediction.store'), $measurements)
                ->assertRedirect();

            $this->assertDatabaseCount('health_records', 2);
            $this->assertDatabaseCount('prediction_results', 2);
            $this->assertSame(
                $originalSubmissionTime->toDateTimeString(),
                $user->healthRecords()->orderByDesc('id')->firstOrFail()
                    ->health_information_submitted_at->toDateTimeString(),
            );
            $this->assertSame(1, app(HealthUpdateReminderService::class)
                ->dueReminders(now())->count());
        } finally {
            Carbon::setTestNow();
        }
    }
}
