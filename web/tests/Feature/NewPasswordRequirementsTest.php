<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Tests\TestCase;

class NewPasswordRequirementsTest extends TestCase
{
    private const VALID_PASSWORD = 'Abcdefg1!';

    protected function setUp(): void
    {
        parent::setUp();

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

        $this->artisan('migrate', ['--force' => true])
            ->assertExitCode(0);
    }

    public function test_registration_rejects_each_unmet_password_requirement_and_mismatch(): void
    {
        foreach ($this->invalidPasswords() as $case => $input) {
            $this->post(route('register.store'), [
                'name' => 'Password Test',
                'email' => "registration-{$case}@example.test",
                'password' => $input['password'],
                'password_confirmation' => $input['confirmation'],
            ])
                ->assertSessionHasErrors([
                    'password' => $input['message'],
                ]);
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_password_reset_rejects_each_unmet_password_requirement_and_mismatch(): void
    {
        $user = $this->makeUser('reset-policy@example.test', 'legacy-password');
        $token = Password::createToken($user);
        $resetUrl = route('password.reset', ['token' => $token, 'email' => $user->email]);

        foreach ($this->invalidPasswords() as $input) {
            $this->from($resetUrl)
                ->post(route('password.store'), [
                    'token' => $token,
                    'email' => $user->email,
                    'password' => $input['password'],
                    'password_confirmation' => $input['confirmation'],
                ])
                ->assertSessionHasErrors([
                    'password' => $input['message'],
                ]);

            $this->travel(61)->seconds();
        }

        $this->assertTrue(Hash::check('legacy-password', $user->fresh()->password));
    }

    public function test_valid_password_is_accepted_for_registration_and_password_reset(): void
    {
        $this->post(route('register.store'), [
            'name' => 'New Member',
            'email' => 'valid-registration@example.test',
            'password' => self::VALID_PASSWORD,
            'password_confirmation' => self::VALID_PASSWORD,
        ])->assertRedirect(route('verification.notice'));

        $registeredUser = User::where('email', 'valid-registration@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($registeredUser);
        Notification::assertSentTo($registeredUser, VerifyEmail::class);

        auth()->logout();

        $resetUser = $this->makeUser('valid-reset@example.test', 'legacy-password');
        $token = Password::createToken($resetUser);

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $resetUser->email,
            'password' => self::VALID_PASSWORD,
            'password_confirmation' => self::VALID_PASSWORD,
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check(self::VALID_PASSWORD, $resetUser->fresh()->password));
    }

    public function test_successful_password_reset_flashes_feedback_once_and_replaces_the_password(): void
    {
        $oldPassword = 'legacy-password';
        $user = $this->makeUser('reset-feedback@example.test', $oldPassword);
        $user->forceFill(['email_verified_at' => now()])->save();
        $token = Password::createToken($user);
        $successMessage = 'Your password has been successfully reset. You can now sign in using your new password.';

        $response = $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => self::VALID_PASSWORD,
            'password_confirmation' => self::VALID_PASSWORD,
        ]);

        $response->assertRedirect(route('login'))
            ->assertSessionHas('password_reset_success', $successMessage);
        $this->assertGuest();
        $this->assertTrue(Hash::check(self::VALID_PASSWORD, $user->fresh()->password));
        $this->assertFalse(Hash::check($oldPassword, $user->fresh()->password));

        $loginPage = $this->get(route('login'))
            ->assertOk()
            ->assertSee('Password reset successful!')
            ->assertSee($successMessage)
            ->assertSee('role="status"', false)
            ->assertSee('aria-live="polite"', false)
            ->assertSee('password-reset-success success', false)
            ->assertSee('password-reset-success-icon', false);

        $content = (string) $loginPage->getContent();
        $alertPosition = strpos($content, 'password-reset-success');
        $emailPosition = strpos($content, 'name="email"');
        $this->assertNotFalse($alertPosition);
        $this->assertNotFalse($emailPosition);
        $this->assertLessThan($emailPosition, $alertPosition);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Password reset successful!');

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => self::VALID_PASSWORD,
        ])->assertRedirect(route('home'));

        auth()->logout();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => $oldPassword,
        ])->assertSessionHasErrors('email');
    }

    public function test_invalid_expired_and_reused_reset_tokens_never_show_success_feedback(): void
    {
        $user = $this->makeUser('invalid-reset-feedback@example.test', 'legacy-password');
        $payload = [
            'email' => $user->email,
            'password' => self::VALID_PASSWORD,
            'password_confirmation' => self::VALID_PASSWORD,
        ];

        $this->post(route('password.store'), $payload + ['token' => 'invalid-token'])
            ->assertSessionHasErrors('email')
            ->assertSessionMissing('password_reset_success');
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Password reset successful!');

        $expiredToken = Password::createToken($user);
        $this->travel(61)->minutes();
        $this->post(route('password.store'), $payload + ['token' => $expiredToken])
            ->assertSessionHasErrors('email')
            ->assertSessionMissing('password_reset_success');
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Password reset successful!');

        $this->travelBack();
        $validToken = Password::createToken($user);
        $this->post(route('password.store'), $payload + ['token' => $validToken])
            ->assertRedirect(route('login'))
            ->assertSessionHas('password_reset_success');

        $this->post(route('password.store'), $payload + ['token' => $validToken])
            ->assertSessionHasErrors('email')
            ->assertSessionMissing('password_reset_success');
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Password reset successful!');
    }

    public function test_login_and_current_password_confirmation_accept_a_legacy_password(): void
    {
        $user = $this->makeUser('legacy-login@example.test', 'legacy-password');
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'legacy-password',
        ])->assertRedirect(route('home'));

        $this->post(route('profile.email.confirm-password'), [
            'password' => 'legacy-password',
        ])->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasNoErrors();
    }

    public function test_signup_page_renders_the_five_unmet_requirements_and_zero_progress(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Password requirements met')
            ->assertSee('0 of 5 requirements met — 0%')
            ->assertSee('aria-valuenow="0"', false)
            ->assertSee('data-met="false"', false)
            ->assertSee('Not met')
            ->assertSee('At least 8 characters')
            ->assertSee('At least one lowercase letter')
            ->assertSee('At least one uppercase letter')
            ->assertSee('At least one number')
            ->assertSee('At least one ASCII punctuation or symbol character');
    }

    public function test_login_and_signup_render_password_visibility_controls(): void
    {
        $login = $this->get(route('login'))->assertOk();
        $this->assertSame(
            1,
            substr_count((string) $login->getContent(), 'data-password-visibility-toggle')
        );
        $login->assertSee('autocomplete="current-password"', false);
        $login->assertSee('data-auth-mode="login"', false)
            ->assertSee('data-auth-transition-link', false);

        $signup = $this->get(route('register'))->assertOk();
        $this->assertSame(
            2,
            substr_count((string) $signup->getContent(), 'data-password-visibility-toggle')
        );
        $signup->assertSee('autocomplete="new-password"', false)
            ->assertSee('data-auth-mode="register"', false)
            ->assertSee('data-auth-transition-link', false)
            ->assertSee('aria-label="Show confirm password"', false);
    }

    public function test_forgot_and_reset_password_pages_use_the_auth_layout_and_keep_reset_actions(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('data-auth-mode="forgot"', false)
            ->assertSee('Back to Sign In')
            ->assertSee('action="'.route('password.email').'"', false)
            ->assertSee('autocomplete="email"', false);

        $user = $this->makeUser('auth-layout-reset@example.test', 'legacy-password');
        $token = Password::createToken($user);

        $reset = $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertOk()
            ->assertSee('data-auth-mode="reset"', false)
            ->assertSee('action="'.route('password.store').'"', false)
            ->assertSee('autocomplete="new-password"', false);

        $this->assertSame(
            2,
            substr_count((string) $reset->getContent(), 'data-password-visibility-toggle')
        );
        $reset->assertSee('aria-label="Show new password"', false)
            ->assertSee('aria-label="Show confirm new password"', false);
    }

    private function invalidPasswords(): array
    {
        return [
            'too-short' => [
                'password' => 'Aa1!xyz',
                'confirmation' => 'Aa1!xyz',
                'message' => 'The password must be at least 8 characters long.',
            ],
            'missing-lowercase' => [
                'password' => 'ABCDEFG1!',
                'confirmation' => 'ABCDEFG1!',
                'message' => 'The password must contain at least one lowercase letter.',
            ],
            'missing-uppercase' => [
                'password' => 'abcdefg1!',
                'confirmation' => 'abcdefg1!',
                'message' => 'The password must contain at least one uppercase letter.',
            ],
            'missing-number' => [
                'password' => 'Abcdefg!',
                'confirmation' => 'Abcdefg!',
                'message' => 'The password must contain at least one number.',
            ],
            'missing-special' => [
                'password' => 'Abcdefg1',
                'confirmation' => 'Abcdefg1',
                'message' => 'The password must contain at least one ASCII punctuation or symbol character.',
            ],
            'mismatched-confirmation' => [
                'password' => self::VALID_PASSWORD,
                'confirmation' => 'Abcdefg1?',
                'message' => 'Your password confirmation does not match.',
            ],
            'whitespace-is-not-special' => [
                'password' => 'Abcdefg1 ',
                'confirmation' => 'Abcdefg1 ',
                'message' => 'The password must contain at least one ASCII punctuation or symbol character.',
            ],
            'non-ascii-is-not-special' => [
                'password' => 'Abcdefg1é',
                'confirmation' => 'Abcdefg1é',
                'message' => 'The password must contain at least one ASCII punctuation or symbol character.',
            ],
        ];
    }

    private function makeUser(string $email, string $password): User
    {
        return User::create([
            'name' => 'Password Test',
            'email' => $email,
            'password' => $password,
        ]);
    }
}
