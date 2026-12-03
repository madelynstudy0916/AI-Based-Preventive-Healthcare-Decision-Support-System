<?php

namespace Tests\Feature;

use App\Models\HealthMeasurement;
use App\Models\User;
use App\Support\DisplayTime;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class TimeWheelIntegrationTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    public function test_measurement_forms_keep_one_minute_precision_and_redisplay_time_after_validation(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(10, 0));
        $user = User::factory()->create();
        $form = route('health-records.create', ['type' => 'weight']);

        $this->actingAs($user)->get($form)
            ->assertOk()->assertSee('data-time-label="Measurement time"', false)
            ->assertSee('data-minute-step="1"', false);

        $this->from($form)->post(route('health-records.store'), [
            'measurement_type' => 'weight', 'value_primary' => '',
            'measured_date' => '2026-12-02', 'measured_time' => '10:32',
        ])->assertSessionHasErrors('value_primary');
        $this->get($form)->assertOk()->assertSee('value="10:32"', false);

        $this->post(route('health-records.store'), [
            'measurement_type' => 'weight', 'value_primary' => '70',
            'measured_date' => '2026-12-02', 'measured_time' => '10:32',
        ])->assertSessionHasNoErrors();
        $measurement = HealthMeasurement::firstOrFail();
        $this->assertSame('2026-12-02T10:32', DisplayTime::localInput($measurement->measured_at));
        $this->get(route('health-measurements.edit', $measurement))->assertOk()
            ->assertSee('data-time-label="Measurement time"', false)->assertSee('value="10:32"', false);
    }

    public function test_admin_and_superadmin_share_the_five_minute_schedule_control(): void
    {
        foreach ([User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('admin.articles.create'))->assertOk()
                ->assertSee('data-time-label="Publish time"', false)
                ->assertSee('data-minute-step="5"', false)
                ->assertSee('name="scheduled_at" type="datetime-local" step="60"', false);
        }
    }

    public function test_notification_off_step_values_midnight_and_noon_round_trip_and_survive_validation(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach (['10:32', '00:00', '12:00'] as $time) {
            $this->put(route('profile.preferences.update'), [
                'daily_activity_reminders_enabled' => '1', 'daily_activity_reminder_time' => $time,
            ])->assertSessionHasNoErrors();
            $this->assertSame($time, $user->fresh()->daily_activity_reminder_time);
            $this->get(route('profile.preferences.edit'))->assertOk()
                ->assertSee('data-time-label="Notification time"', false)
                ->assertSee('data-minute-step="5"', false)->assertSee('value="'.$time.'"', false);
        }

        $this->from(route('profile.preferences.edit'))->put(route('profile.preferences.update'), [
            'health_goal' => 'invalid-goal', 'daily_activity_reminder_time' => '18:32',
        ])->assertSessionHasErrors('health_goal');
        $this->get(route('profile.preferences.edit'))->assertOk()->assertSee('value="18:32"', false);
        $this->assertSame('12:00', $user->fresh()->daily_activity_reminder_time);
    }
}
