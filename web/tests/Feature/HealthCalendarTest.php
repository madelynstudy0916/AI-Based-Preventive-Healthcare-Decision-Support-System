<?php

namespace Tests\Feature;

use App\Models\HealthMeasurement;
use App\Models\PredictionResult;
use App\Models\User;
use App\Support\DisplayTime;
use Carbon\Carbon;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class HealthCalendarTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-11 12:00:00', 'UTC'));
    }

    public function test_multiple_measurements_on_a_day_count_as_one_completed_check_in(): void
    {
        $user = User::factory()->create();
        foreach (['blood_glucose', 'blood_pressure', 'weight', 'heart_rate'] as $type) {
            $this->measurement($user, $type, '2026-11-11T08:00', ['value_primary' => 999]);
        }
        $this->measurement($user, 'weight', '2026-11-09T08:00');

        $this->actingAs($user)
            ->get(route('my-health', ['month' => '2026-11']))
            ->assertOk()
            ->assertSee('2 check-in days this month')
            ->assertSee('data-stage="sprout"', false)
            ->assertSee('11 November 2026, health check-in completed, 4 measurements')
            ->assertSee('Total recorded days');
    }

    public function test_calendar_groups_timestamps_by_malaysia_date_and_shows_every_measurement(): void
    {
        $user = User::factory()->create();
        $first = $this->measurement($user, 'blood_glucose', '2026-11-11T23:30', ['value_primary' => 6.1]);
        $second = $this->measurement($user, 'blood_glucose', '2026-11-11T23:50', ['value_primary' => 6.8]);

        $this->assertSame('2026-11-11 15:30:00', $first->measured_at->format('Y-m-d H:i:s'));

        $this->actingAs($user)
            ->get(route('my-health', ['month' => '2026-11', 'date' => '2026-11-11']))
            ->assertOk()
            ->assertSee('Health check-in completed')
            ->assertSee('6.10 mmol/L')
            ->assertSee('6.80 mmol/L')
            ->assertSee('11:30 PM MYT')
            ->assertSee('11:50 PM MYT')
            ->assertSee('Edit')
            ->assertSee('Delete');
    }

    public function test_empty_dates_have_neutral_copy_and_can_be_selected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('my-health', ['month' => '2026-11', 'date' => '2026-11-09']))
            ->assertOk()
            ->assertSee('No health measurements were recorded on this day.')
            ->assertDontSee('Missed')
            ->assertDontSee('Failed');
    }

    public function test_tree_stage_uses_monthly_distinct_days_and_not_reading_values(): void
    {
        $user = User::factory()->create();
        $url = route('my-health', ['month' => '2026-11']);

        $this->actingAs($user)->get($url)->assertSee('data-stage="seed"', false);
        $this->measurement($user, 'blood_glucose', '2026-11-01T08:00', ['value_primary' => 999]);
        $this->get($url)->assertSee('data-stage="sprout"', false);
        $this->measurement($user, 'blood_pressure', '2026-11-02T08:00', ['value_primary' => 0]);
        $this->measurement($user, 'weight', '2026-11-03T08:00', ['value_primary' => 0]);
        $this->get($url)->assertSee('data-stage="sprout"', false);
        $this->measurement($user, 'heart_rate', '2026-11-04T08:00', ['value_primary' => 400]);
        $this->get($url)->assertSee('data-stage="small-plant"', false);
        foreach (['2026-11-05', '2026-11-06', '2026-11-07'] as $date) {
            $this->measurement($user, 'weight', $date.'T08:00', ['value_primary' => 1]);
        }
        $this->get($url)->assertSee('data-stage="small-plant"', false);
        $this->measurement($user, 'weight', '2026-11-08T08:00', ['value_primary' => 1]);
        $this->get($url)->assertSee('data-stage="young-tree"', false);
        foreach (['2026-11-09', '2026-11-10', '2026-11-11', '2026-11-12', '2026-11-13', '2026-11-14'] as $date) {
            $this->measurement($user, 'heart_rate', $date.'T08:00', ['value_primary' => 400]);
        }
        $this->get($url)->assertSee('data-stage="young-tree"', false);
        $this->measurement($user, 'heart_rate', '2026-11-15T08:00', ['value_primary' => 400]);
        $this->get($url)->assertSee('data-stage="growing-tree"', false)
            ->assertSee('15 check-in days this month');
    }

    public function test_assessment_outcomes_do_not_change_tree_count_or_stage(): void
    {
        $user = User::factory()->create();
        $record = $user->healthRecords()->create([
            'assessment_date' => now(),
            'pregnancies' => null,
            'glucose' => null,
            'blood_pressure' => null,
            'skin_thickness' => null,
            'insulin' => null,
            'bmi' => null,
            'diabetes_pedigree_function' => null,
            'age' => null,
        ]);
        foreach ([0, 1] as $outcome) {
            PredictionResult::forceCreate([
                'user_id' => $user->id,
                'health_record_id' => $record->id,
                'assessment_date' => now(),
                'model_name' => 'test-model',
                'model_version' => 'test-1',
                'predicted_outcome' => $outcome,
                'probability_of_outcome_1' => $outcome ? 0.95 : 0.05,
            ]);
        }

        $this->actingAs($user)
            ->get(route('my-health', ['month' => '2026-11']))
            ->assertOk()
            ->assertSee('data-stage="seed"', false)
            ->assertSee('0 check-in days this month');

        $this->measurement($user, 'blood_pressure', '2026-11-11T08:00', ['value_primary' => 400]);
        $this->get(route('my-health', ['month' => '2026-11']))
            ->assertSee('data-stage="sprout"', false)
            ->assertSee('1 check-in day this month');
    }

    public function test_editing_a_measurement_moves_its_calendar_day_without_duplication(): void
    {
        $user = User::factory()->create();
        $measurement = $this->measurement($user, 'weight', '2026-11-10T08:00', ['value_primary' => 68.7]);

        $this->actingAs($user)->put(route('health-measurements.update', $measurement), [
            'measurement_type' => 'weight',
            'value_primary' => '68.7',
            'measured_at' => '2026-11-11T08:00',
        ])->assertRedirect(route('my-health', ['month' => '2026-11', 'date' => '2026-11-11']));

        $this->assertDatabaseCount('health_measurements', 1);
        $this->get(route('my-health', ['month' => '2026-11', 'date' => '2026-11-10']))
            ->assertSee('10 November 2026, no health measurements recorded')
            ->assertSee('No health measurements were recorded on this day.');
        $this->get(route('my-health', ['month' => '2026-11', 'date' => '2026-11-11']))
            ->assertSee('Health check-in completed')
            ->assertSee('68.70 kg');
    }

    public function test_deleting_records_recomputes_check_in_days_from_remaining_data(): void
    {
        $user = User::factory()->create();
        $first = $this->measurement($user, 'weight', '2026-11-10T08:00');
        $second = $this->measurement($user, 'heart_rate', '2026-11-10T09:00');
        $this->measurement($user, 'blood_glucose', '2026-11-11T08:00');

        $this->actingAs($user)->delete(route('health-measurements.destroy', $first))
            ->assertRedirect(route('my-health', ['month' => '2026-11', 'date' => '2026-11-10']));
        $this->get(route('my-health', ['month' => '2026-11']))
            ->assertSee('2 check-in days this month');

        $this->delete(route('health-measurements.destroy', $second))
            ->assertRedirect(route('my-health', ['month' => '2026-11', 'date' => '2026-11-10']));
        $this->get(route('my-health', ['month' => '2026-11']))
            ->assertSee('1 check-in day this month');
        $this->get(route('my-health', ['month' => '2026-11', 'date' => '2026-11-10']))
            ->assertSee('No health measurements were recorded on this day.');
    }

    public function test_calendar_is_private_and_uses_the_user_theme_preference(): void
    {
        $owner = User::factory()->create(['theme_preference' => 'dark']);
        $other = User::factory()->create();
        $this->measurement($other, 'blood_glucose', '2026-11-11T08:00', ['value_primary' => 6.8]);

        $this->actingAs($owner)
            ->get(route('my-health', ['month' => '2026-11', 'date' => '2026-11-11']))
            ->assertOk()
            ->assertSee('data-theme="dark"', false)
            ->assertSee('No health measurements were recorded on this day.')
            ->assertDontSee('6.80 mmol/L');

        $owner->update(['theme_preference' => 'light']);
        $this->get(route('my-health', ['month' => '2026-11']))
            ->assertSee('data-theme="light"', false);
    }

    public function test_first_recorded_measurement_today_announces_one_growth_day_only(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('health-records.store'), [
            'measurement_type' => 'blood_pressure',
            'value_primary' => '400',
            'value_secondary' => '0',
            'measured_at' => '2026-11-11T08:00',
        ])->assertRedirect(route('health-records.index'))
            ->assertSessionHas('treeGrowth', true);

        $this->post(route('health-records.store'), [
            'measurement_type' => 'weight',
            'value_primary' => '70',
            'measured_at' => '2026-11-11T09:00',
        ])->assertRedirect(route('health-records.index'))
            ->assertSessionHas('treeGrowth', false);

        $this->assertDatabaseCount('health_measurements', 2);
        $this->get(route('my-health', ['month' => '2026-11']))
            ->assertSee('1 check-in day this month');
    }

    public function test_main_my_health_overview_shows_latest_values_and_clear_empty_readings(): void
    {
        $user = User::factory()->create();
        $this->measurement($user, 'blood_glucose', '2026-11-10T08:00', ['value_primary' => 5.9]);
        $this->measurement($user, 'blood_glucose', '2026-11-11T08:00', ['value_primary' => 6.8]);
        $this->measurement($user, 'blood_pressure', '2026-11-10T09:00', ['value_primary' => 121, 'value_secondary' => 78]);
        $this->measurement($user, 'weight', '2026-11-10T10:00', ['value_primary' => 68.7]);
        $this->measurement($user, 'heart_rate', '2026-11-10T11:00', ['value_primary' => 74]);

        $this->actingAs($user)
            ->get(route('my-health', ['month' => '2026-11']))
            ->assertOk()
            ->assertSee('<h1>My Health</h1>', false)
            ->assertSee('Latest Health Summary')
            ->assertSee('6.80 mmol/L')
            ->assertSee('121.00 / 78.00 mmHg')
            ->assertSee('68.70 kg')
            ->assertSee('74.00 bpm');

        $emptyUser = User::factory()->create();
        $this->actingAs($emptyUser)
            ->get(route('my-health', ['date' => '2026-11-11']))
            ->assertSee('Your Health Tree is ready to grow.')
            ->assertSee('No reading recorded yet.')
            ->assertSee('No health measurements were recorded on this day.', false)
            ->assertSee('+ Add Health Update')
            ->assertSee('How to record blood glucose')
            ->assertSee('How to measure blood pressure')
            ->assertSee('How to measure weight')
            ->assertSee('How to record heart rate');
    }

    public function test_clicking_an_empty_recent_day_prefills_only_the_selected_date(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('my-health', ['month' => '2026-11', 'date' => '2026-11-10', 'type' => 'blood_glucose', 'add' => 1]))
            ->assertOk()
            ->assertSee('Add record for this date')
            ->assertSee('name="measured_date" type="date"', false)
            ->assertSee('value="2026-11-10"', false)
            ->assertSee('name="measured_time" type="time"', false)
            ->assertSee('Please use the actual date and time the measurement was taken.');
    }

    public function test_recent_backdated_measurement_returns_to_overview_and_keeps_entry_time_distinct(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('health-records.store'), [
            'measurement_type' => 'blood_glucose',
            'value_primary' => '6.1',
            'measured_date' => '2026-11-08',
            'measured_time' => '23:30',
            'return_to' => 'my-health',
        ])->assertRedirect(route('my-health', ['month' => '2026-11', 'date' => '2026-11-08']))
            ->assertSessionHas('status');

        $measurement = HealthMeasurement::firstOrFail();
        $this->assertSame('2026-11-08 15:30:00', $measurement->measured_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-11 12:00:00', $measurement->created_at->format('Y-m-d H:i:s'));

        $this->get(route('my-health', ['month' => '2026-11', 'date' => '2026-11-08']))
            ->assertSee('6.10 mmol/L')
            ->assertSee('1 check-in day this month')
            ->assertSee('Late entry')
            ->assertDontSee('Your Health Tree grew today', false);
    }

    public function test_backdate_window_and_future_time_are_enforced_server_side(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('my-health'))->post(route('health-records.store'), [
            'measurement_type' => 'weight',
            'value_primary' => '70',
            'measured_date' => '2026-11-07',
            'measured_time' => '09:00',
        ])->assertSessionHasErrors('measured_at');

        $this->from(route('my-health'))->post(route('health-records.store'), [
            'measurement_type' => 'weight',
            'value_primary' => '70',
            'measured_date' => '2026-11-12',
            'measured_time' => '09:00',
        ])->assertSessionHasErrors('measured_at');

        $this->from(route('my-health'))->post(route('health-records.store'), [
            'measurement_type' => 'weight',
            'value_primary' => '70',
            'measured_date' => '2026-11-11',
            'measured_time' => '20:01',
        ])->assertSessionHasErrors('measured_at');

        $this->assertDatabaseCount('health_measurements', 0);
    }

    public function test_old_calendar_url_redirects_to_the_integrated_my_health_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('health-calendar', ['month' => '2026-11', 'date' => '2026-11-10']))
            ->assertRedirect(route('my-health', ['month' => '2026-11', 'date' => '2026-11-10']));
    }

    private function measurement(User $user, string $type, string $localDateTime, array $overrides = []): HealthMeasurement
    {
        return $user->healthMeasurements()->create(array_merge([
            'measurement_type' => $type,
            'value_primary' => 6.2,
            'value_secondary' => $type === 'blood_pressure' ? 80 : null,
            'unit' => HealthMeasurement::UNITS[$type],
            'measurement_context' => null,
            'meal_context' => null,
            'measured_at' => DisplayTime::localToUtc($localDateTime),
            'notes' => null,
        ], $overrides));
    }
}
