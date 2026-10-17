<?php

namespace Tests\Feature;

use App\Mail\AssessmentReadyMail;
use App\Models\User;
use App\Services\EmailDeliveryService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class EmailDeliveryTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_completed_assessment_sends_one_safe_email_with_a_qualifying_alert(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'carepulse-user@example.test']);
        Http::fake([
            '127.0.0.1:5001/predict' => Http::response($this->predictionResponse(0.73)),
        ]);

        $this->actingAs($user)
            ->post(route('prediction.store'), self::MEASUREMENTS)
            ->assertOk();

        $record = $user->healthRecords()->firstOrFail();
        $prediction = $record->predictionResults()->firstOrFail();
        $expectedReportUrl = route('health-reports.index', [
            'start_date' => $record->assessment_date->toDateString(),
            'end_date' => $record->assessment_date->toDateString(),
        ]);

        Mail::assertSent(AssessmentReadyMail::class, fn ($mail) => $mail->hasTo($user->email)
            && $mail->includesAlert
            && $mail->reportUrl === $expectedReportUrl);
        Mail::assertSentTimes(AssessmentReadyMail::class, 1);

        $body = Mail::sent(AssessmentReadyMail::class)->firstOrFail()->render();
        $this->assertStringContainsString('An alert is available in your report', $body);
        $this->assertStringContainsString('not a diagnosis or a clinically validated risk category', $body);
        $this->assertStringContainsString('not a confirmed diagnosis or a future disease probability', $body);
        $this->assertStringContainsString(str_replace('&', '&amp;', $expectedReportUrl), $body);
        $this->assertStringNotContainsString('120', $body);
        $this->assertDatabaseCount('in_app_notifications', 2);
        $this->assertDatabaseHas('assessment_email_deliveries', [
            'prediction_result_id' => $prediction->id,
            'sent_at' => now(),
            'failed_at' => null,
        ]);

        app(EmailDeliveryService::class)->assessmentReady($user, $record, $prediction, true);

        Mail::assertSentTimes(AssessmentReadyMail::class, 1);
        $this->assertDatabaseCount('in_app_notifications', 2);
    }

    public function test_assessment_email_failure_does_not_undo_saved_assessment_or_in_app_notifications(): void
    {
        Mail::shouldReceive('to')
            ->once()
            ->with('carepulse-user@example.test')
            ->andThrow(new RuntimeException('SMTP failure must not be logged'));

        $user = User::factory()->create(['email' => 'carepulse-user@example.test']);
        Http::fake([
            '127.0.0.1:5001/predict' => Http::response($this->predictionResponse(0.73)),
        ]);

        $this->actingAs($user)
            ->post(route('prediction.store'), self::MEASUREMENTS)
            ->assertOk();

        $this->assertDatabaseCount('health_records', 1);
        $this->assertDatabaseCount('prediction_results', 1);
        $this->assertDatabaseCount('in_app_notifications', 2);
        $this->assertDatabaseHas('assessment_email_deliveries', [
            'prediction_result_id' => 1,
            'sent_at' => null,
            'failed_at' => now(),
        ]);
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
            'password' => 'new-strong-password',
            'password_confirmation' => 'new-strong-password',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-strong-password', $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        $this->from(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->post(route('password.store'), [
                'email' => $user->email,
                'token' => $token,
                'password' => 'another-strong-password',
                'password_confirmation' => 'another-strong-password',
            ])
            ->assertRedirect(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('new-strong-password', $user->fresh()->password));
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
                    'password' => 'new-strong-password',
                    'password_confirmation' => 'new-strong-password',
                ])
                ->assertSessionHasErrors('email');
        } finally {
            Carbon::setTestNow();
        }

        $this->assertFalse(Hash::check('new-strong-password', $user->fresh()->password));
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
