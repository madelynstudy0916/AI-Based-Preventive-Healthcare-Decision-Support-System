<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Stop before migrations if the configuration is unsafe.
        if (
            $this->app->configurationIsCached()
            || ! $this->app->environment('testing')
            || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.driver') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || filled(config('database.connections.sqlite.url'))
        ) {
            throw new RuntimeException(
                'Safety check failed: these tests require uncached testing configuration and SQLite :memory:.'
            );
        }

        // Only the in-memory SQLite connection is available to this test.
        $sqlite = config('database.connections.sqlite');

        foreach (array_keys($this->app['db']->getConnections()) as $name) {
            $this->app['db']->purge($name);
        }

        config([
            'database.connections' => ['sqlite' => $sqlite],
            'cache.default' => 'array',
            'cache.limiter' => 'array',
            'session.driver' => 'array',
            'mail.default' => 'array',
            'queue.default' => 'sync',
        ]);

        Notification::fake();
        Mail::fake();

        // Normal migrations into a new, empty in-memory database.
        $this->artisan('migrate', ['--force' => true])
            ->assertExitCode(0);
    }

    private function makeUser(bool $verified = false, bool $admin = false): User
    {
        $user = User::create([
            'name' => 'Verification Test',
            'email' => 'test-'.Str::uuid().'@example.com',
            'password' => 'TestingOnly123!',
            'is_active' => true,
        ]);

        $user->forceFill([
            'email_verified_at' => $verified ? now() : null,
            'role' => $admin ? 'admin' : 'user',
        ])->save();

        return $user;
    }

    private function verificationUrl(
        User $user,
        bool $expired = false,
        ?string $hash = null
    ): string {
        return URL::temporarySignedRoute(
            'verification.verify',
            $expired ? now()->subMinute() : now()->addHour(),
            [
                'id' => $user->getKey(),
                'hash' => $hash ?? sha1($user->getEmailForVerification()),
            ]
        );
    }

    public function test_registration_sends_exactly_one_verification_notification(): void
    {
        $this->post(route('register.store'), [
            'name' => 'New Member',
            'email' => 'new-member@example.com',
            'password' => 'TestingOnly123!',
            'password_confirmation' => 'TestingOnly123!',
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'new-member@example.com')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        Notification::assertCount(1);
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user): bool {
            $mail = $notification->toMail($user);

            return $mail->subject === 'Verify your CarePulse email address'
                && $mail->greeting === 'Verify your CarePulse email address'
                && $mail->actionText === 'Verify email address'
                && $mail->introLines === [
                    'Welcome to CarePulse. Verify your email address to complete your account setup.',
                    'If you did not create this account, you can ignore this email.',
                ];
        });
    }

    public function test_existing_unverified_users_can_log_in_but_are_restricted(): void
    {
        $user = $this->makeUser();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'TestingOnly123!',
        ])->assertRedirect(route('verification.notice'));

        $this->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Verify your email')
            ->assertSee($user->email)
            ->assertSee('carepulse-logo.png')
            ->assertSee('data-confirm-logout', false)
            ->assertSee('Sign out of CarePulse?');

        foreach ([
            'home',
            'dashboard',
            'health-records.index',
            'prediction.create',
            'health-reports.index',
            'profile.preferences.edit',
            'profile.settings.edit',
            'notifications.index',
            'education.index',
        ] as $name) {
            $this->get(route($name))
                ->assertRedirect(route('verification.notice'));
        }

        $this->get(route('health-reports.pdf', 999999))
            ->assertRedirect(route('verification.notice'));

        $this->post(route('prediction.store'), [])
            ->assertRedirect(route('verification.notice'));

        $this->put(route('profile.preferences.update'), [])
            ->assertRedirect(route('verification.notice'));

        $admin = $this->makeUser(admin: true);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('verification.notice'));

        $this->post(route('admin.articles.store'), [])
            ->assertRedirect(route('verification.notice'));

        Notification::assertNothingSent();
    }

    public function test_valid_links_verify_the_account_and_redirect_by_role(): void
    {
        $otherUser = $this->makeUser();

        foreach ([false, true] as $admin) {
            $user = $this->makeUser(admin: $admin);

            $this->actingAs($user)
                ->get($this->verificationUrl($user))
                ->assertRedirect(route(
                    $admin ? 'admin.dashboard' : 'home'
                ));

            $this->assertTrue($user->fresh()->hasVerifiedEmail());
            $this->assertFalse($otherUser->fresh()->hasVerifiedEmail());
        }
    }

    public function test_expired_tampered_and_mismatched_links_are_rejected(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user);

        $this->get($this->verificationUrl($user, expired: true))
            ->assertForbidden();

        $this->get($this->verificationUrl($user).'&changed=1')
            ->assertForbidden();

        $this->get($this->verificationUrl($user, hash: sha1('wrong@example.com')))
            ->assertForbidden();

        $otherUser = $this->makeUser();

        $this->get($this->verificationUrl($otherUser))
            ->assertForbidden();

        // A previously issued link cannot verify a changed email.
        $oldLink = $this->verificationUrl($user);

        $user->forceFill(['email' => 'changed@example.com'])->save();

        $this->get($oldLink)->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertFalse($otherUser->fresh()->hasVerifiedEmail());
    }

    public function test_resend_is_throttled(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('status');

        $this->post(route('verification.send'))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('verification_error');

        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_verification_notice_labels_the_address_based_on_delivery_state(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->withSession(['status' => 'A new verification email has been sent.'])
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Verification email sent to:')
            ->assertSee('A new verification email has been sent.')
            ->assertSee($user->email);

        $this->withSession([
            'status' => null,
            'verification_error' => 'Please wait 27 seconds before requesting another email.',
        ])
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Email address to verify')
            ->assertSee('Please wait 27 seconds before requesting another email.')
            ->assertDontSee('Verification email sent to:');

        $this->withSession([
            'status' => null,
            'verification_error' => "We couldn't send the verification email right now. Please try again.",
        ])
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertSee("We couldn't send the verification email right now. Please try again.")
            ->assertDontSee('Verification email sent to:');
    }

    public function test_admin_can_resend_the_admin_specific_verification_email(): void
    {
        $admin = $this->makeUser(admin: true);

        $this->actingAs($admin)
            ->post(route('verification.send'))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('status', 'A new verification email has been sent. Please check your inbox and spam or junk folder.');

        Notification::assertSentTo($admin, VerifyEmail::class, function (VerifyEmail $notification) use ($admin): bool {
            $mail = $notification->toMail($admin);

            return $mail->subject === 'Verify your CarePulse email address'
                && $mail->greeting === 'Verify your CarePulse email address'
                && $mail->actionText === 'Verify email address'
                && $mail->introLines === [
                    'A CarePulse Admin account has been created for you.',
                    'Please verify this email address before accessing the CarePulse administration area.',
                ];
        });
    }

    public function test_admin_verification_page_uses_admin_heading_and_keeps_account_unverified(): void
    {
        $admin = $this->makeUser(admin: true);

        $this->actingAs($admin)
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Verify your Admin email')
            ->assertSee($admin->email)
            ->assertSee('If you cannot find it, check your spam or junk folder.')
            ->assertSee('Sign out');

        $this->assertFalse($admin->fresh()->hasVerifiedEmail());
    }

    public function test_failed_resend_does_not_show_a_success_message(): void
    {
        $user = $this->makeUser();

        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Simulated SMTP authentication failure'));

        $this->actingAs($user)
            ->from(route('verification.notice'))
            ->post(route('verification.send'))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('verification_error', "We couldn't send the verification email right now. Please try again.")
            ->assertSessionMissing('status');

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verified_users_are_not_sent_another_verification_email(): void
    {
        $user = $this->makeUser(verified: true);

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect(route('home'));

        $this->get(route('verification.notice'))
            ->assertRedirect(route('home'));

        Notification::assertNothingSent();
    }

    public function test_failed_registration_email_preserves_the_account_and_allows_retry(): void
    {
        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Simulated delivery failure'));

        $this->post(route('register.store'), [
            'name' => 'Retry Member',
            'email' => 'retry@example.com',
            'password' => 'TestingOnly123!',
            'password_confirmation' => 'TestingOnly123!',
        ])
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('verification_error');

        $user = User::where('email', 'retry@example.com')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->hasVerifiedEmail());

        Notification::fake();
        $this->travel(61)->seconds();

        $this->post(route('verification.send'))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('status');

        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_existing_password_reset_flow_still_works(): void
    {
        $user = $this->makeUser();

        $this->post(route('password.email'), [
            'email' => $user->email,
        ])->assertSessionHas('status');

        $token = null;

        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function ($notification) use (&$token) {
                $token = $notification->token;

                return true;
            }
        );

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'UpdatedPassword456!',
            'password_confirmation' => 'UpdatedPassword456!',
        ])->assertRedirect(route('login'));

        $this->assertTrue(
            Hash::check('UpdatedPassword456!', $user->fresh()->password)
        );

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_duplicate_registration_preserves_the_existing_account(): void
    {
        $user = $this->makeUser();
        $originalPassword = $user->getRawOriginal('password');

        foreach ([
            $user->email,
            strtoupper($user->email),
            '  '.strtoupper($user->email).'  ',
        ] as $email) {
            $this->post(route('register.store'), [
                'name' => 'Duplicate Attempt',
                'email' => $email,
                'password' => 'DifferentPassword456!',
                'password_confirmation' => 'DifferentPassword456!',
            ])->assertSessionHasErrors('email');
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertSame(
            $originalPassword,
            $user->fresh()->getRawOriginal('password')
        );

        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_registration_blocks_an_existing_mixed_case_address(): void
    {
        $user = $this->makeUser();

        // Simulate a legacy address stored before normalisation was added.
        DB::table('users')
            ->where('id', $user->id)
            ->update(['email' => 'Existing.Member@Example.com']);

        $this->post(route('register.store'), [
            'name' => 'Duplicate Attempt',
            'email' => 'existing.member@example.com',
            'password' => 'TestingOnly123!',
            'password_confirmation' => 'TestingOnly123!',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseCount('users', 1);
        Notification::assertNothingSent();
    }

    public function test_registration_normalises_email_and_preserves_dots_and_plus_tags(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Outlook Member',
            'email' => '  New.Member+care@Outlook.COM  ',
            'password' => 'TestingOnly123!',
            'password_confirmation' => 'TestingOnly123!',
        ])->assertRedirect(route('verification.notice'));

        $user = User::where(
            'email',
            'new.member+care@outlook.com'
        )->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->hasVerifiedEmail());

        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_email_change_requires_the_correct_password(): void
    {
        $user = $this->makeUser(verified: true);
        $originalEmail = $user->email;

        $this->actingAs($user)
            ->from(route('profile.settings.edit'))
            ->post(route('profile.email.confirm-password'), [
                'password' => 'WrongPassword123!',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(
                ['password'],
                null,
                'emailPassword'
            );

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    public function test_email_change_rejects_another_accounts_address(): void
    {
        $user = $this->makeUser(verified: true);
        $otherUser = $this->makeUser(verified: true);
        $originalEmail = $user->email;

        $this->actingAs($user)
            ->post(route('profile.email.confirm-password'), [
                'password' => 'TestingOnly123!',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->from(route('profile.settings.edit'))
            ->put(route('profile.email.update'), [
                'email' => strtoupper($otherUser->email),
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(
                ['email'],
                null,
                'emailUpdate'
            );

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    public function test_unchanged_email_keeps_verification(): void
    {
        $user = $this->makeUser(verified: true);
        $originalEmail = $user->email;
        $verifiedAt = $user->email_verified_at->toISOString();

        $this->actingAs($user)
            ->post(route('profile.email.confirm-password'), [
                'password' => 'TestingOnly123!',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->put(route('profile.email.update'), [
                'email' => '  '.strtoupper($user->email).'  ',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHas('status');

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertSame(
            $verifiedAt,
            $user->fresh()->email_verified_at->toISOString()
        );

        Notification::assertNothingSent();
    }

    public function test_email_change_requires_new_verification_and_preserves_preferences(): void
    {
        $user = $this->makeUser(verified: true);
        $user->refresh();
        $originalId = $user->id;
        $originalPassword = $user->getRawOriginal('password');
        $originalFoodPattern = $user->food_pattern;
        $originalMovementInterest = $user->movement_interest;
        $originalReminders = $user->health_update_reminders_enabled;
        $oldVerificationLink = $this->verificationUrl($user);

        $this->actingAs($user)
            ->post(route('profile.email.confirm-password'), [
                'password' => 'TestingOnly123!',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->put(route('profile.email.update'), [
                'email' => '  Updated.Member+care@Example.COM  ',
                'food_pattern' => 'unexpected-value',
                'role' => 'admin',
            ])
            ->assertRedirect(route('verification.notice'));

        $user->refresh();

        $this->assertSame($originalId, $user->id);
        $this->assertSame('updated.member+care@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('user', $user->role);
        $this->assertSame(
            $originalPassword,
            $user->getRawOriginal('password')
        );
        $this->assertSame($originalFoodPattern, $user->food_pattern);
        $this->assertSame($originalMovementInterest, $user->movement_interest);
        $this->assertSame(
            $originalReminders,
            $user->health_update_reminders_enabled
        );

        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('profile.email_confirmation'));

        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        Notification::assertCount(1);

        $this->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));

        $this->get($oldVerificationLink)->assertForbidden();

        $this->get($this->verificationUrl($user))
            ->assertRedirect(route('dashboard'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_failed_email_change_notification_allows_resend(): void
    {
        $user = $this->makeUser(verified: true);

        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Simulated delivery failure'));

        $this->actingAs($user)
            ->post(route('profile.email.confirm-password'), [
                'password' => 'TestingOnly123!',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->put(route('profile.email.update'), [
                'email' => 'retry-change@example.com',
            ])
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('verification_error');

        $user->refresh();

        $this->assertSame('retry-change@example.com', $user->email);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertAuthenticatedAs($user);

        Notification::fake();
        $this->travel(61)->seconds();

        $this->post(route('verification.send'))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('status');

        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_email_update_cannot_bypass_password_confirmation(): void
    {
        $user = $this->makeUser(verified: true);
        $originalEmail = $user->email;

        $this->actingAs($user)
            ->from(route('profile.settings.edit'))
            ->put(route('profile.email.update'), [
                'email' => 'bypass@example.com',
                'password' => 'TestingOnly123!',
                'emailChangeUnlocked' => true,
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(['password'], null, 'emailPassword');

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    public function test_password_confirmation_unlocks_the_profile_form(): void
    {
        $user = $this->makeUser(verified: true);

        $this->actingAs($user)
            ->get(route('profile.settings.edit'))
            ->assertOk()
            ->assertViewHas('emailChangeUnlocked', false);

        $this->post(route('profile.email.confirm-password'), [
            'password' => 'TestingOnly123!',
        ])->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasNoErrors();

        $this->get(route('profile.settings.edit'))
            ->assertOk()
            ->assertViewHas('emailChangeUnlocked', true);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    public function test_email_confirmation_expires_after_five_minutes(): void
    {
        $user = $this->makeUser(verified: true);
        $originalEmail = $user->email;

        $this->actingAs($user)
            ->post(route('profile.email.confirm-password'), [
                'password' => 'TestingOnly123!',
            ])->assertRedirect(route('profile.settings.edit'));

        $this->travel(300)->seconds();

        $this->from(route('profile.settings.edit'))
            ->put(route('profile.email.update'), [
                'email' => 'expired@example.com',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(['password'], null, 'emailPassword');

        $this->get(route('profile.settings.edit'))
            ->assertOk()
            ->assertViewHas('emailChangeUnlocked', false);

        $this->assertSame($originalEmail, $user->fresh()->email);
        Notification::assertNothingSent();
    }

    public function test_wrong_password_relocks_a_previously_unlocked_form(): void
    {
        $user = $this->makeUser(verified: true);
        $originalEmail = $user->email;

        $this->actingAs($user)
            ->post(route('profile.email.confirm-password'), [
                'password' => 'TestingOnly123!',
            ])->assertRedirect(route('profile.settings.edit'));

        $this->from(route('profile.settings.edit'))
            ->post(route('profile.email.confirm-password'), [
                'password' => 'WrongPassword123!',
            ])
            ->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(['password'], null, 'emailPassword');

        $this->put(route('profile.email.update'), [
            'email' => 'relocked@example.com',
        ])->assertSessionHasErrors(['password'], null, 'emailPassword');

        $this->get(route('profile.settings.edit'))
            ->assertOk()
            ->assertViewHas('emailChangeUnlocked', false);

        $this->assertSame($originalEmail, $user->fresh()->email);
        Notification::assertNothingSent();
    }

    public function test_password_confirmation_attempts_are_throttled(): void
    {
        $user = $this->makeUser(verified: true);
        $this->actingAs($user);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('profile.settings.edit'))
                ->post(route('profile.email.confirm-password'), [
                    'password' => 'WrongPassword123!',
                ])
                ->assertSessionHasErrors(['password'], null, 'emailPassword');
        }

        $this->post(route('profile.email.confirm-password'), [
            'password' => 'TestingOnly123!',
        ])->assertStatus(429);

        $this->get(route('profile.settings.edit'))
            ->assertOk()
            ->assertViewHas('emailChangeUnlocked', false);

        Notification::assertNothingSent();
    }

    public function test_database_rejects_normalised_duplicate_emails(): void
    {
        $user = $this->makeUser();

        foreach ([
            strtoupper($user->email),
            '  '.$user->email.'  ',
        ] as $duplicateEmail) {
            $rejected = false;

            try {
                DB::table('users')->insert([
                    'name' => 'Duplicate Test',
                    'email' => $duplicateEmail,
                    'password' => $user->getRawOriginal('password'),
                    'role' => 'user',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (
                UniqueConstraintViolationException $exception
            ) {
                $rejected = true;
            }

            $this->assertTrue(
                $rejected,
                'The database should reject a normalised duplicate email.'
            );
        }

        $this->assertDatabaseCount('users', 1);
    }
}
