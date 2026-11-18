<?php

namespace Tests\Feature;

use App\Models\HealthMeasurement;
use App\Models\User;
use App\Support\DisplayTime;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class HealthIndicatorTrendTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    public function test_trends_show_only_owned_measurements_and_include_all_four_measurement_types(): void
    {
        $user = User::factory()->create(['theme_preference' => 'dark']);
        foreach (HealthMeasurement::TYPES as $type) {
            $this->record($user, $type, 5, now()->subDays(2));
            $this->record($user, $type, 6, now()->subDay());
        }
        $this->record(User::factory()->create(), 'weight', 999, now());
        $user->healthRecords()->create([
            'assessment_date' => now()->subDays(3), 'glucose' => 130, 'blood_pressure' => 80,
            'pregnancies' => 2, 'skin_thickness' => 20, 'insulin' => 70, 'bmi' => 26,
            'diabetes_pedigree_function' => .4, 'age' => 35,
        ]);

        $this->actingAs($user)->get(route('health-trends'))
            ->assertOk()
            ->assertSee('data-theme="dark"', false)
            ->assertSee('Health Indicator Trends')
            ->assertSee('Blood Glucose Trend')
            ->assertSee('Blood Pressure Trend')
            ->assertSee('Weight Trend')
            ->assertSee('Heart Rate Trend')
            ->assertSee('6.00 / 5.00')
            ->assertSee('5.0 mmHg')
            ->assertSee('6.0 mmHg')
            ->assertSee('Context')
            ->assertSee('Meal context')
            ->assertSee('Systolic')
            ->assertSee('Diastolic')
            ->assertSee('View data table for Blood Glucose Trend')
            ->assertDontSee('999')
            ->assertDontSee('Pregnancies')
            ->assertDontSee('Skin thickness')
            ->assertDontSee('Legacy Pima');

        $this->assertDatabaseHas('health_records', ['user_id' => $user->id, 'glucose' => 130]);
    }

    public function test_date_filter_applies_to_all_trends_and_glucose_context_filter_is_scoped_to_glucose(): void
    {
        $user = User::factory()->create();
        $this->record($user, 'blood_glucose', 4.8, now()->subDays(3), ['measurement_context' => 'fasting']);
        $this->record($user, 'blood_glucose', 7.2, now()->subDay(), ['measurement_context' => 'after_meal', 'meal_context' => 'lunch']);
        $this->record($user, 'blood_glucose', 8.1, now(), ['measurement_context' => 'other']);
        $this->record($user, 'weight', 70, now()->subDays(3));
        $this->record($user, 'weight', 68.5, now()->subDay());

        $start = now()->subDays(2)->setTimezone(config('app.display_timezone'))->format('Y-m-d');
        $end = now()->setTimezone(config('app.display_timezone'))->format('Y-m-d');

        $this->actingAs($user)->get(route('health-trends', [
            'start_date' => $start,
            'end_date' => $end,
            'glucose_context' => 'after_meal',
        ]))
            ->assertOk()
            ->assertSee('7.2')
            ->assertSee('Lunch')
            ->assertDontSee('4.8 mmol/L')
            ->assertDontSee('8.1 mmol/L')
            ->assertSee('68.5 kg')
            ->assertDontSee('70.0 kg');
    }

    public function test_latest_summary_uses_latest_values_and_empty_state_does_not_invent_data(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('health-trends'))
            ->assertOk()
            ->assertSee('No health measurements recorded yet.')
            ->assertSee('No measurement yet')
            ->assertSee('Record measurements you already have')
            ->assertSee('No blood glucose measurements in this selection.');

        $this->record($user, 'blood_glucose', 5.6, now()->subDay(), ['measurement_context' => 'fasting']);
        $this->actingAs($user)->get(route('health-trends'))
            ->assertOk()
            ->assertSee('5.60')
            ->assertSee('At least two measurements recorded at different times are needed to display a trend.')
            ->assertDontSee('<svg class="line-chart"', false)
            ->assertSee('View data table for Blood Glucose Trend');

        $outsideRange = now()->subDays(10)->setTimezone(config('app.display_timezone'))->format('Y-m-d');
        $this->get(route('health-trends', ['start_date' => $outsideRange, 'end_date' => $outsideRange]))
            ->assertOk()
            ->assertSee('No measurements were recorded in the selected date range or context.');
    }

    public function test_dashboard_keeps_legacy_pima_history_separate_from_current_health_trends(): void
    {
        $user = User::factory()->create();
        $record = $user->healthRecords()->create([
            'assessment_date' => now(), 'glucose' => 120, 'blood_pressure' => 75,
            'pregnancies' => 1, 'skin_thickness' => 20, 'insulin' => 70, 'bmi' => 25,
            'diabetes_pedigree_function' => .5, 'age' => 35,
        ]);
        $user->healthRecords()->create([
            'assessment_date' => now()->subDay(), 'glucose' => 122, 'blood_pressure' => 76,
            'pregnancies' => 1, 'skin_thickness' => 20, 'insulin' => 72, 'bmi' => 25.2,
            'diabetes_pedigree_function' => .5, 'age' => 35,
        ]);
        $user->predictionResults()->create([
            'health_record_id' => $record->id, 'assessment_date' => now(),
            'model_name' => 'logistic_regression', 'model_version' => 'trend-test',
            'predicted_outcome' => 1, 'probability_of_outcome_1' => .65,
        ]);
        $this->record($user, 'weight', 68.5, now());

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Latest Health Measurements')
            ->assertSee('View health trends')
            ->assertSee('Assessment history and trends')
            ->assertSee('No assessments were found in this date range.')
            ->assertDontSee('Legacy Pima scores over assessment dates')
            ->assertDontSee('Blood Glucose Trend')
            ->assertDontSee('View data table for Weight Trend');

        $this->get(route('health-trends'))
            ->assertOk()
            ->assertSee('Health Indicator Trends')
            ->assertSee('Weight Trend')
            ->assertSee('68.50')
            ->assertDontSee('Legacy Pima');

        $this->get(route('health-records.index'))
            ->assertOk()
            ->assertSee('Legacy Pima Logistic Regression')
            ->assertSee('trend-test');

        $this->assertDatabaseHas('health_records', ['id' => $record->id]);
        $this->assertDatabaseHas('prediction_results', ['health_record_id' => $record->id, 'model_version' => 'trend-test']);
    }

    public function test_glucose_trends_use_current_measurements_and_handle_one_or_multiple_times(): void
    {
        $user = User::factory()->create();
        $this->record($user, 'blood_glucose', 5.6, now()->subHours(2), ['measurement_context' => 'fasting']);

        $single = $this->actingAs($user)->get(route('health-trends'))
            ->assertOk()
            ->assertSee('Blood Glucose Trend')
            ->assertSee('At least two measurements recorded at different times are needed to display a trend.')
            ->assertViewHas('charts', fn (array $charts): bool => ! $charts[0]['has_trend']);
        $this->assertSame(0, $this->countLineCharts($single->getContent()));

        $this->record($user, 'blood_glucose', 5.9, now(), ['measurement_context' => 'after_meal']);
        $multiple = $this->get(route('health-trends'))
            ->assertOk()
            ->assertSee('Blood Glucose Trend')
            ->assertSee('5.6 mmol/L')
            ->assertSee('5.9 mmol/L')
            ->assertSee('View data table for Blood Glucose Trend')
            ->assertViewHas('charts', fn (array $charts): bool => $charts[0]['has_trend'] && $charts[0]['series'][0]['values'] === [5.6, 5.9]);
        $this->assertGreaterThan(0, $this->countLineCharts($multiple->getContent()));
    }

    private function countLineCharts(string $html): int
    {
        $document = new \DOMDocument;
        @$document->loadHTML($html);

        return (new \DOMXPath($document))
            ->query('//*[local-name()="svg" and contains(concat(" ", normalize-space(@class), " "), " line-chart ")]')
            ->length;
    }

    private function record(User $user, string $type, float $value, $date, array $overrides = []): HealthMeasurement
    {
        return $user->healthMeasurements()->create(array_merge([
            'measurement_type' => $type,
            'value_primary' => $value,
            'value_secondary' => $type === 'blood_pressure' ? $value - 1 : null,
            'unit' => HealthMeasurement::UNITS[$type],
            'measurement_context' => null,
            'meal_context' => null,
            'measured_at' => DisplayTime::localToUtc(DisplayTime::format($date, 'Y-m-d\\TH:i')),
        ], $overrides));
    }
}
