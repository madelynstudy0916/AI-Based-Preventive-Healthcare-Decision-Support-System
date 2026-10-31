<?php

namespace Tests\Feature;

use App\Models\User;
use Closure;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RoutineNotificationPreferenceTest extends TestCase
{
    private DatabaseFreePreferenceUser $user;

    private array $saves = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutExceptionHandling([ValidationException::class]);
        Http::preventStrayRequests();

        // Exercise real HTTP validation and model casts, with no schema or SQL setup.
        $this->app['db']->extend('sqlite', static fn () => throw new RuntimeException('SQL connections are disabled in preference tests.'));
        $database = Mockery::mock(DatabaseManager::class);
        $database->shouldNotReceive('connection');
        Model::setConnectionResolver($database);

        $this->user = new DatabaseFreePreferenceUser;
        $this->user->setDateFormat('Y-m-d H:i:s');
        $this->user->setRawAttributes([
            'id' => 1,
            'name' => 'Preference Test',
            'email' => 'preferences@example.test',
            'email_verified_at' => '2026-10-01 00:00:00',
            'role' => 'user',
            'health_update_reminders_enabled' => false,
            'health_update_reminder_interval_days' => 30,
            'daily_activity_reminders_enabled' => false,
            'daily_activity_reminder_time' => null,
            'daily_activity_reminders_enabled_at' => null,
            'monthly_summaries_enabled' => false,
            'monthly_summaries_enabled_at' => null,
            'education_notifications_enabled' => false,
            'education_notifications_enabled_at' => null,
        ], true);
        $this->user->exists = true;
        $this->user->persist = function (): bool {
            $this->saves[] = $this->user->getAttributes();
            $this->user->syncOriginal();

            return true;
        };
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        try {
            Mail::assertNothingOutgoing();
            Notification::assertNothingSent();
            Http::assertNothingSent();
            $this->assertSame([], $this->app['db']->getConnections());
        } finally {
            Model::setConnectionResolver($this->app['db']);
            parent::tearDown();
        }
    }

    public function test_settings_show_routine_controls_and_do_not_offer_activation_timestamp_inputs(): void
    {
        $this->get(route('profile.preferences.edit'))
            ->assertOk()
            ->assertSee('Daily activity reminders')
            ->assertSee('Monthly health summaries')
            ->assertSee('Health education updates')
            ->assertSee('Daily reminder time (Malaysia time)')
            ->assertSee('type="time"', false)
            ->assertSee('These notifications will become available in a later update.')
            ->assertDontSee('name="daily_activity_reminders_enabled_at"', false)
            ->assertDontSee('name="monthly_summaries_enabled_at"', false)
            ->assertDontSee('name="education_notifications_enabled_at"', false);

        $this->assertSame([], $this->saves);
    }

    #[DataProvider('preferences')]
    public function test_preferences_can_be_enabled_disabled_and_reenabled_with_server_activation_times(string $preference, string $timestamp): void
    {
        $this->travelTo(now()->startOfSecond());
        $firstActivation = now()->copy();
        $enabledPayload = [$preference => '1'];
        if ($preference === 'daily_activity_reminders_enabled') {
            $enabledPayload['daily_activity_reminder_time'] = '08:30';
        }

        $this->put(route('profile.preferences.update'), $enabledPayload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.preferences.edit'));
        $this->assertTrue($this->user->getAttribute($preference));
        $this->assertTrue($this->user->getAttribute($timestamp)->equalTo($firstActivation));

        $this->travel(1)->hour();
        $this->put(route('profile.preferences.update'), $enabledPayload)->assertSessionHasNoErrors();
        $this->assertTrue($this->user->getAttribute($timestamp)->equalTo($firstActivation));

        $this->put(route('profile.preferences.update'), [$preference => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($this->user->getAttribute($preference));
        $this->assertNull($this->user->getAttribute($timestamp));

        $this->travel(1)->hour();
        $this->put(route('profile.preferences.update'), $enabledPayload)->assertSessionHasNoErrors();
        $this->assertTrue($this->user->getAttribute($preference));
        $this->assertTrue($this->user->getAttribute($timestamp)->equalTo(now()));
        $this->assertCount(4, $this->saves);
    }

    public static function preferences(): array
    {
        return [
            'daily' => ['daily_activity_reminders_enabled', 'daily_activity_reminders_enabled_at'],
            'monthly' => ['monthly_summaries_enabled', 'monthly_summaries_enabled_at'],
            'education' => ['education_notifications_enabled', 'education_notifications_enabled_at'],
        ];
    }

    public function test_daily_time_round_trips_postgresql_time_without_date_or_timezone_conversion(): void
    {
        $this->put(route('profile.preferences.update'), [
            'daily_activity_reminders_enabled' => '1',
            'daily_activity_reminder_time' => '23:45',
        ])->assertSessionHasNoErrors();

        $this->assertSame('23:45', $this->user->daily_activity_reminder_time);
        $this->assertSame('23:45:00', $this->saves[0]['daily_activity_reminder_time']);
        $this->get(route('profile.preferences.edit'))->assertSee('value="23:45"', false);

        $activatedAt = $this->user->daily_activity_reminders_enabled_at->copy();
        $this->put(route('profile.preferences.update'), ['daily_activity_reminder_time' => '00:00'])
            ->assertSessionHasNoErrors();
        $this->assertSame('00:00', $this->user->daily_activity_reminder_time);
        $this->assertTrue($this->user->daily_activity_reminders_enabled_at->equalTo($activatedAt));

        $this->put(route('profile.preferences.update'), ['daily_activity_reminders_enabled' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertSame('00:00', $this->user->daily_activity_reminder_time);
        $this->assertNull($this->user->daily_activity_reminders_enabled_at);
    }

    #[DataProvider('invalidTimes')]
    public function test_invalid_daily_times_are_rejected_without_saving(mixed $time): void
    {
        $this->put(route('profile.preferences.update'), [
            'daily_activity_reminders_enabled' => '1',
            'daily_activity_reminder_time' => $time,
        ])->assertSessionHasErrors('daily_activity_reminder_time');

        $this->assertSame([], $this->saves);
        $this->assertFalse($this->user->daily_activity_reminders_enabled);
        $this->assertNull($this->user->daily_activity_reminders_enabled_at);
    }

    public static function invalidTimes(): array
    {
        return [
            ['24:00'], ['08:60'], ['8:30'], ['08:30 PM'], ['08:30:00'], ['not-a-time'], [''], [null], [['08:30']],
        ];
    }

    public function test_enabling_daily_reminders_requires_a_time_but_disabled_settings_can_clear_it(): void
    {
        $this->put(route('profile.preferences.update'), ['daily_activity_reminders_enabled' => '1'])
            ->assertSessionHasErrors('daily_activity_reminder_time');
        $this->assertSame([], $this->saves);

        $this->put(route('profile.preferences.update'), [
            'daily_activity_reminders_enabled' => '0',
            'daily_activity_reminder_time' => null,
        ])->assertSessionHasNoErrors();
        $this->assertNull($this->user->daily_activity_reminder_time);
    }

    public function test_enabled_daily_time_is_preserved_on_partial_updates_and_cannot_be_cleared(): void
    {
        $this->put(route('profile.preferences.update'), [
            'daily_activity_reminders_enabled' => '1',
            'daily_activity_reminder_time' => '08:30',
        ])->assertSessionHasNoErrors();
        $activatedAt = $this->user->daily_activity_reminders_enabled_at->copy();

        $this->put(route('profile.preferences.update'), ['daily_activity_reminder_time' => null])
            ->assertSessionHasErrors('daily_activity_reminder_time');
        $this->assertCount(1, $this->saves);

        $this->put(route('profile.preferences.update'), ['monthly_summaries_enabled' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($this->user->daily_activity_reminders_enabled);
        $this->assertSame('08:30', $this->user->daily_activity_reminder_time);
        $this->assertTrue($this->user->daily_activity_reminders_enabled_at->equalTo($activatedAt));
    }

    #[DataProvider('submittedTimestamps')]
    public function test_clients_cannot_submit_activation_timestamps_even_when_empty(string $field, mixed $value): void
    {
        $this->put(route('profile.preferences.update'), [
            'monthly_summaries_enabled' => '1',
            $field => $value,
        ])->assertSessionHasErrors($field);

        $this->assertFalse((new User)->isFillable($field));
        $this->assertSame([], $this->saves);
        $this->assertNull($this->user->getAttribute($field));
    }

    public static function submittedTimestamps(): array
    {
        $cases = [];
        foreach (self::preferences() as [, $field]) {
            foreach (['2020-01-01 00:00:00', null, ''] as $index => $value) {
                $cases[$field.'-'.$index] = [$field, $value];
            }
        }

        return $cases;
    }

    public function test_existing_health_update_settings_and_other_preferences_remain_independent(): void
    {
        $this->put(route('profile.preferences.update'), [
            'health_update_reminders_enabled' => '1',
            'health_update_reminder_interval_days' => '14',
            'food_pattern' => 'vegetarian',
            'movement_interest' => 'walking',
        ])->assertSessionHasNoErrors();

        $this->put(route('profile.preferences.update'), ['monthly_summaries_enabled' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($this->user->health_update_reminders_enabled);
        $this->assertSame(14, $this->user->health_update_reminder_interval_days);
        $this->assertSame('vegetarian', $this->user->food_pattern);
        $this->assertSame('walking', $this->user->movement_interest);

        $saveCount = count($this->saves);
        $this->put(route('profile.preferences.update'), ['health_update_reminder_interval_days' => '10'])
            ->assertSessionHasErrors('health_update_reminder_interval_days');
        $this->assertCount($saveCount, $this->saves);

        $this->put(route('profile.preferences.update'), ['health_update_reminders_enabled' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($this->user->health_update_reminders_enabled);
        $this->assertTrue($this->user->monthly_summaries_enabled);
    }
}

class DatabaseFreePreferenceUser extends User
{
    public Closure $persist;

    public function save(array $options = []): bool
    {
        return ($this->persist)();
    }
}
