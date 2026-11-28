<?php

namespace Tests\Feature;

use App\Mail\AssessmentReadyMail;
use App\Mail\EducationalArticleReplyMail;
use App\Mail\HealthUpdateReminderMail;
use App\Mail\RoutineNotificationMail;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\EmailDeliveryService;
use App\Support\DisplayTime;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithCdcAssessments;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class EmailDeliveryTest extends TestCase
{
    use InteractsWithCdcAssessments, UsesFreshInMemoryDatabase;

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

    public function test_notification_email_subjects_messages_links_and_text_are_consistent(): void
    {
        $assessment = new AssessmentReadyMail('https://carepulse.test/assessment');
        $assessmentRendered = $assessment->render();
        $this->assertSame('Your CarePulse assessment is ready', $assessment->envelope()->subject);
        $this->assertStringContainsString('View assessment', $assessmentRendered);
        $this->assertStringContainsString('preventive guidance available in CarePulse', $assessmentRendered);
        $this->assertStringContainsString('https://carepulse.test/assessment', $assessmentRendered);

        $health = new HealthUpdateReminderMail(
            'https://carepulse.test/health-records/create',
            'https://carepulse.test/profile/preferences',
        );
        $healthRendered = $health->render();
        $this->assertSame('A reminder to update your health information', $health->envelope()->subject);
        $this->assertStringContainsString('Add any new measurements or notes', $healthRendered);
        $this->assertStringContainsString('Add health update', $healthRendered);

        $monthly = new RoutineNotificationMail(
            'https://carepulse.test/reports',
            'Your CarePulse monthly review: October 2026',
            'Monthly review: October 2026',
            'Take a moment to review your saved health information for October 2026. Open CarePulse to see your available records and trends.',
            'View monthly review',
            'https://carepulse.test/profile/preferences',
        );
        $monthlyRendered = $monthly->render();
        $this->assertSame('Your CarePulse monthly review: October 2026', $monthly->envelope()->subject);
        $this->assertStringContainsString('October 2026', $monthlyRendered);
        $this->assertStringContainsString('View monthly review', $monthlyRendered);
        $this->assertStringContainsString('Manage notification preferences', $monthlyRendered);

        $article = new RoutineNotificationMail(
            'https://carepulse.test/education/1',
            'New CarePulse article: Walking & Eating',
            'New CarePulse article: Walking & Eating',
            'A newly published article, “Walking & Eating”, matches your saved interests. Matched interests: Walking and Vegetarian.',
            'Read article',
            'https://carepulse.test/profile/preferences',
        );
        $articleRendered = $article->render();
        $this->assertStringContainsString('Walking &amp; Eating', $articleRendered);
        $this->assertStringContainsString('Matched interests: Walking and Vegetarian.', $articleRendered);
        $this->assertStringNotContainsString('dietary_restrictions', $articleRendered);

        $reply = new EducationalArticleReplyMail(
            'https://carepulse.test/education/feedback/1',
            'Walking <safely> & eating',
        );
        $replyRendered = $reply->render();
        $this->assertSame('CarePulse replied to your article feedback', $reply->envelope()->subject);
        $this->assertStringContainsString('Walking &lt;safely&gt; &amp; eating', $replyRendered);
        $this->assertStringContainsString('View reply', $replyRendered);
    }

    public function test_completed_assessment_sends_one_generic_email_linked_to_the_authenticated_report(): void
    {
        $this->freezeTime();
        Mail::fake();
        $user = User::factory()->create(['email' => 'carepulse-user@example.test']);
        Http::fake([
            '127.0.0.1:5001/predict/cdc' => Http::response($this->cdcResponse(0.73)),
        ]);

        $this->actingAs($user)
            ->submitCdc()
            ->assertRedirect();

        $record = $user->healthRecords()->firstOrFail();
        $prediction = $record->predictionResults()->firstOrFail();
        $assessmentDate = DisplayTime::format($record->assessment_date, 'Y-m-d');
        $expectedReportUrl = route('health-reports.index', [
            'start_date' => $assessmentDate,
            'end_date' => $assessmentDate,
        ]);

        Mail::assertSent(AssessmentReadyMail::class, fn ($mail) => $mail->hasTo($user->email)
            && $mail->reportUrl === $expectedReportUrl);
        Mail::assertSentTimes(AssessmentReadyMail::class, 1);

        $body = Mail::sent(AssessmentReadyMail::class)->firstOrFail()->render();
        $this->assertStringContainsString('Your CarePulse assessment is ready', $body);
        $this->assertStringContainsString('Your assessment has been saved', $body);
        $this->assertStringContainsString('Sign in to view your result and the preventive guidance available in CarePulse', $body);
        $this->assertStringContainsString(str_replace('&', '&amp;', $expectedReportUrl), $body);
        $this->assertStringNotContainsString('120', $body);
        $this->assertStringNotContainsString('73.0%', $body);
        $this->assertStringNotContainsString('Positive (1)', $body);
        $this->assertDatabaseCount('in_app_notifications', 1);
        $this->assertDatabaseHas('in_app_notifications', [
            'prediction_result_id' => $prediction->id,
            'type' => 'assessment_completed',
        ]);
        $this->assertDatabaseHas('assessment_email_deliveries', [
            'prediction_result_id' => $prediction->id,
            'sent_at' => now(),
            'failed_at' => null,
        ]);

        app(EmailDeliveryService::class)->assessmentReady($prediction);

        Mail::assertSentTimes(AssessmentReadyMail::class, 1);
        $this->assertDatabaseCount('in_app_notifications', 1);
    }

    public function test_distinct_notification_events_can_reserve_the_same_local_email_date(): void
    {
        $user = User::factory()->create();

        foreach (['daily_activity_reminder', 'monthly_health_summary'] as $index => $type) {
            NotificationDelivery::query()->create([
                'user_id' => $user->id,
                'type' => $type,
                'deduplication_key' => 'event:'.$index,
                'in_app_state' => 'created',
                'email_state' => 'pending',
                'email_attempts' => 0,
                'email_slot_date' => '2026-11-23',
            ]);
        }

        $this->assertDatabaseCount('notification_deliveries', 2);
        $this->assertSame(
            2,
            DB::table('notification_deliveries')
                ->where('user_id', $user->id)
                ->where('email_slot_date', '2026-11-23')
                ->count(),
        );

        $migration = require database_path('migrations/2026_11_23_000001_allow_multiple_notification_emails_per_user_per_day.php');
        try {
            $migration->down();
            $this->fail('Rollback should not recreate the shared slot constraint while distinct events share a date.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('distinct notification events share a date', $exception->getMessage());
        }
        $this->assertDatabaseCount('notification_deliveries', 2);
    }

    public function test_assessment_email_failure_does_not_undo_saved_assessment_or_in_app_notifications(): void
    {
        Mail::shouldReceive('to')
            ->once()
            ->with('carepulse-user@example.test')
            ->andThrow(new \RuntimeException('SMTP failure must not be logged'));

        $user = User::factory()->create(['email' => 'carepulse-user@example.test']);
        Http::fake([
            '127.0.0.1:5001/predict/cdc' => Http::response($this->cdcResponse(0.73)),
        ]);

        $this->actingAs($user)
            ->submitCdc()
            ->assertRedirect();

        $this->assertDatabaseCount('health_records', 1);
        $this->assertDatabaseCount('prediction_results', 1);
        $this->assertDatabaseCount('in_app_notifications', 1);
        $this->assertDatabaseHas('assessment_email_deliveries', [
            'prediction_result_id' => 1,
            'sent_at' => null,
        ]);
        $this->assertDatabaseMissing('assessment_email_deliveries', [
            'prediction_result_id' => 1,
            'failed_at' => null,
        ]);
    }

    public function test_notification_and_email_wait_for_the_assessment_transaction_to_commit(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'carepulse-user@example.test']);
        Http::fake([
            '127.0.0.1:5001/predict/cdc' => Http::response($this->cdcResponse(0.73)),
        ]);

        $connection = DB::connection();
        $connection->beginTransaction();
        try {
            $this->actingAs($user)
                ->submitCdc()
                ->assertRedirect();

            $this->assertDatabaseCount('prediction_results', 1);
            $this->assertDatabaseCount('in_app_notifications', 0);
            Mail::assertNothingSent();

            $connection->commit();

            $this->assertDatabaseCount('in_app_notifications', 1);
            Mail::assertSentTimes(AssessmentReadyMail::class, 1);
        } finally {
            while ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
        }
    }

    public function test_password_reset_sends_a_broker_notification_with_generic_responses(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'reset-user@example.test']);

        $unknownResponse = $this->post(route('password.email'), [
            'email' => 'unknown-user@example.test',
        ])->assertRedirect();
        $existingResponse = $this->post(route('password.email'), [
            'email' => $user->email,
        ])->assertRedirect();

        $genericMessage = 'If an account uses that email address, a password reset link has been sent.';
        $unknownResponse->assertSessionHas('status', $genericMessage);
        $existingResponse->assertSessionHas('status', $genericMessage);
        Notification::assertSentTo($user, ResetPassword::class);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);

        $notification = Notification::sent($user, ResetPassword::class)->firstOrFail();
        $message = $notification->toMail($user);
        $this->assertSame('Reset your CarePulse password', $message->subject);
        $this->assertSame('emails.password-reset', $message->view['html']);
        $this->assertSame('emails.password-reset-text', $message->view['text']);
        $this->assertSame(60, $message->viewData['expireMinutes']);
        $this->assertStringContainsString($notification->token, $message->viewData['resetUrl']);
        $resetRendered = $message->render();
        $this->assertStringContainsString('Reset password', $resetRendered);
        $this->assertStringContainsString('expires in 60 minutes', $resetRendered);
        $this->assertStringContainsString('If you did not request a password reset', $resetRendered);
    }

    public function test_password_reset_token_expires_and_can_only_be_used_once(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'reset-user@example.test']);
        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect();
        $token = Notification::sent($user, ResetPassword::class)->firstOrFail()->token;

        $this->post(route('password.store'), [
            'email' => $user->email,
            'token' => $token,
            'password' => 'ResetPass456!',
            'password_confirmation' => 'ResetPass456!',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('ResetPass456!', $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        $this->from(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->post(route('password.store'), [
                'email' => $user->email,
                'token' => $token,
                'password' => 'AnotherPass456!',
                'password_confirmation' => 'AnotherPass456!',
            ])
            ->assertRedirect(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('ResetPass456!', $user->fresh()->password));
    }

    public function test_password_reset_token_expiry_uses_the_brokers_configured_lifetime(): void
    {
        config(['auth.passwords.users.expire' => 1]);
        Notification::fake();
        $user = User::factory()->create(['email' => 'expired-user@example.test']);
        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect();
        $token = Notification::sent($user, ResetPassword::class)->firstOrFail()->token;
        $currentTime = Carbon::now();
        Carbon::setTestNow($currentTime->copy()->addMinutes(2));

        try {
            $this->from(route('password.reset', [
                'token' => $token,
                'email' => $user->email,
            ]))
                ->post(route('password.store'), [
                    'email' => $user->email,
                    'token' => $token,
                    'password' => 'ResetPass456!',
                    'password_confirmation' => 'ResetPass456!',
                ])
                ->assertSessionHasErrors('email');
        } finally {
            Carbon::setTestNow();
        }

        $this->assertFalse(Hash::check('ResetPass456!', $user->fresh()->password));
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
