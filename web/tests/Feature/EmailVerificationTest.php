<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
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
            ->assertSee($user->email);

        foreach ([
            'dashboard',
            'health-records.index',
            'prediction.create',
            'health-reports.index',
            'health-reports.pdf',
            'profile.preferences.edit',
            'notifications.index',
            'education.index',
        ] as $name) {
            $this->get(route($name))
                ->assertRedirect(route('verification.notice'));
        }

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
                    $admin ? 'admin.dashboard' : 'dashboard'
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

    public function test_verified_users_are_not_sent_another_verification_email(): void
    {
        $user = $this->makeUser(verified: true);

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect(route('dashboard'));

        $this->get(route('verification.notice'))
            ->assertRedirect(route('dashboard'));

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
    \Illuminate\Support\Facades\DB::table('users')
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


}