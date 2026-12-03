<?php

namespace Tests\Feature;

use App\Models\HealthMeasurement;
use App\Models\User;
use App\Support\DisplayTime;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class HealthMeasurementTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    public function test_create_page_uses_measurement_options_instead_of_legacy_pima_fields(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('health-records.create'))
            ->assertOk()
            ->assertSee('Add health update')
            ->assertSee('My Health keeps measurements you record over time')
            ->assertSee('Blood glucose')
            ->assertSee('Blood pressure')
            ->assertSee('Weight')
            ->assertSee('Heart rate')
            ->assertSee('How to measure', false)
            ->assertSee('data-measurement-guide="blood_glucose"', false)
            ->assertSee('data-measurement-guide="blood_pressure"', false)
            ->assertSee('data-measurement-guide="weight"', false)
            ->assertSee('data-measurement-guide="heart_rate"', false)
            ->assertSee('How to measure blood pressure')
            ->assertSee('SYS means systolic blood pressure')
            ->assertSee('How to record blood glucose')
            ->assertSee('Bedtime')
            ->assertSee('How to measure weight')
            ->assertSee('How to record heart rate')
            ->assertSee('Close measurement guide')
            ->assertDontSee('name="pregnancies"', false)
            ->assertDontSee('name="glucose"', false)
            ->assertDontSee('name="diabetes_pedigree_function"', false);
    }

    public function test_selected_measurement_form_exposes_its_guide_without_changing_recorded_values(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('health-records.create', ['type' => 'weight']))
            ->assertOk()
            ->assertSee('data-measurement-guide="weight"', false)
            ->assertSee('How to measure weight')
            ->assertSee('name="value_primary"', false);

        $this->assertDatabaseCount('health_measurements', 0);
    }

    public function test_my_health_context_selects_keep_native_options_and_restore_old_values(): void
    {
        $user = User::factory()->create();

        $glucose = $this->actingAs($user)
            ->withSession(['_old_input' => ['measurement_context' => 'after_meal', 'meal_context' => 'lunch']])
            ->get(route('my-health', ['type' => 'blood_glucose', 'add' => 1]))
            ->assertOk()
            ->assertSee('data-health-context-select', false)
            ->assertSee('name="measurement_context"', false)
            ->assertSee('name="meal_context"', false)
            ->assertSee('value="after_meal" data-option-icon="circle" selected', false)
            ->assertSee('value="lunch" data-option-icon="circle" selected', false)
            ->assertSee('hours after meal');

        $this->assertSame(2, substr_count($glucose->getContent(), 'data-health-context-select'));

        foreach (['blood_pressure', 'heart_rate'] as $type) {
            $this->get(route('my-health', ['type' => $type, 'add' => 1]))
                ->assertOk()
                ->assertSee('data-health-context-select', false)
                ->assertSee('name="measurement_context"', false)
                ->assertSee('value="resting" data-option-icon="circle"')
                ->assertSee('value="after_activity" data-option-icon="circle"')
                ->assertSee('value="other" data-option-icon="circle"');
        }
    }

    public function test_authenticated_user_can_create_all_supported_measurements_without_triggering_prediction(): void
    {
        $user = User::factory()->create();
        $measuredAt = DisplayTime::localInput(now()->subHour());

        $this->actingAs($user)->post(route('health-records.store'), [
            'measurement_type' => 'blood_glucose',
            'value_primary' => '6.2',
            'measurement_context' => 'fasting',
            'measured_at' => $measuredAt,
            'notes' => 'Before breakfast',
        ])->assertRedirect(route('health-records.index'));

        $this->post(route('health-records.store'), [
            'measurement_type' => 'blood_pressure',
            'value_primary' => '120',
            'value_secondary' => '80',
            'measurement_context' => 'resting',
            'measured_at' => $measuredAt,
        ])->assertRedirect(route('health-records.index'));

        $this->post(route('health-records.store'), [
            'measurement_type' => 'weight',
            'value_primary' => '70.5',
            'measured_at' => $measuredAt,
        ])->assertRedirect(route('health-records.index'));

        $this->post(route('health-records.store'), [
            'measurement_type' => 'heart_rate',
            'value_primary' => '72',
            'measurement_context' => 'resting',
            'measured_at' => $measuredAt,
        ])->assertRedirect(route('health-records.index'));

        $this->assertDatabaseCount('health_measurements', 4);
        $this->assertDatabaseHas('health_measurements', [
            'user_id' => $user->id,
            'measurement_type' => 'blood_glucose',
            'value_primary' => '6.2000',
            'value_secondary' => null,
            'unit' => 'mmol/L',
            'measurement_context' => 'fasting',
            'meal_context' => null,
        ]);
        $this->assertDatabaseHas('health_measurements', [
            'user_id' => $user->id,
            'measurement_type' => 'blood_pressure',
            'value_primary' => '120.0000',
            'value_secondary' => '80.0000',
            'unit' => 'mmHg',
        ]);
        $this->assertDatabaseHas('health_measurements', ['measurement_type' => 'weight', 'unit' => 'kg']);
        $this->assertDatabaseHas('health_measurements', ['measurement_type' => 'heart_rate', 'unit' => 'bpm']);
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_optional_meal_context_is_preserved_when_glucose_context_is_before_or_after_meal(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('health-records.store'), [
            'measurement_type' => 'blood_glucose',
            'value_primary' => 7.1,
            'measurement_context' => 'after_meal',
            'meal_context' => 'lunch',
            'measured_at' => DisplayTime::localInput(now()->subDay()),
        ])->assertRedirect(route('health-records.index'));

        $this->assertDatabaseHas('health_measurements', [
            'user_id' => $user->id,
            'measurement_context' => 'after_meal',
            'meal_context' => 'lunch',
        ]);
    }

    public function test_invalid_measurement_type_numeric_input_and_incomplete_blood_pressure_are_rejected(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('health-records.store'), [
            'measurement_type' => 'oxygen_saturation',
            'value_primary' => 98,
            'measured_at' => DisplayTime::localInput(now()),
        ])->assertSessionHasErrors('measurement_type');

        $this->post(route('health-records.store'), [
            'measurement_type' => 'weight',
            'value_primary' => 'not-a-number',
            'measured_at' => DisplayTime::localInput(now()),
        ])->assertSessionHasErrors('value_primary');

        $this->post(route('health-records.store'), [
            'measurement_type' => 'blood_pressure',
            'value_primary' => 120,
            'measured_at' => DisplayTime::localInput(now()),
        ])->assertSessionHasErrors('value_secondary');

        $this->assertDatabaseCount('health_measurements', 0);
    }

    public function test_blood_pressure_entry_policy_accepts_inclusive_boundaries_and_high_readings(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach ([
            ['120', '80', false],
            ['60', '40', false],
            ['260', '215', true],
            ['190', '125', true],
            ['181', '80', true],
            ['170', '121', true],
            ['180', '120', false],
        ] as [$systolic, $diastolic, $veryHigh]) {
            $this->post(route('health-records.store'), [
                'measurement_type' => 'blood_pressure',
                'value_primary' => $systolic,
                'value_secondary' => $diastolic,
                'measured_at' => DisplayTime::localInput(now()->subHour()),
            ])->assertRedirect(route('health-records.index'))
                ->assertSessionHas('highBloodPressureReading', $veryHigh);
        }

        $this->assertDatabaseCount('health_measurements', 7);
        $this->assertDatabaseHas('health_measurements', [
            'measurement_type' => 'blood_pressure',
            'value_primary' => '190.0000',
            'value_secondary' => '125.0000',
        ]);
    }

    public function test_blood_pressure_invalid_direct_submissions_are_rejected_with_field_errors(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $base = [
            'measurement_type' => 'blood_pressure',
            'measured_at' => DisplayTime::localInput(now()->subHour()),
        ];

        foreach ([
            [['value_primary' => '80', 'value_secondary' => '120'], ['value_primary']],
            [['value_primary' => '120', 'value_secondary' => '120'], ['value_secondary']],
            [['value_primary' => '500', 'value_secondary' => '499'], ['value_primary', 'value_secondary']],
            [['value_primary' => '-50', 'value_secondary' => '80'], ['value_primary']],
            [['value_primary' => '0', 'value_secondary' => '80'], ['value_primary']],
            [['value_primary' => '59', 'value_secondary' => '40'], ['value_primary']],
            [['value_primary' => '261', 'value_secondary' => '80'], ['value_primary']],
            [['value_primary' => '120', 'value_secondary' => '39'], ['value_secondary']],
            [['value_primary' => '120', 'value_secondary' => '216'], ['value_secondary']],
            [['value_primary' => '120.001', 'value_secondary' => '80'], ['value_primary']],
            [['value_primary' => 'not-a-number', 'value_secondary' => '80'], ['value_primary']],
            [['value_primary' => 'Infinity', 'value_secondary' => '80'], ['value_primary']],
            [['value_primary' => '120'], ['value_secondary']],
            [['value_secondary' => '80'], ['value_primary']],
        ] as [$readings, $errorFields]) {
            $this->from(route('health-records.create', ['type' => 'blood_pressure']))
                ->post(route('health-records.store'), array_merge($base, $readings))
                ->assertRedirect(route('health-records.create', ['type' => 'blood_pressure']))
                ->assertSessionHasErrors($errorFields);
        }

        $this->assertDatabaseCount('health_measurements', 0);
    }

    public function test_blood_pressure_updates_are_validated_without_rewriting_historical_values(): void
    {
        $user = User::factory()->create();
        $measurement = $user->healthMeasurements()->create($this->attributes(
            'blood_pressure',
            80,
            ['value_secondary' => 120],
        ));
        $this->actingAs($user);

        $this->put(route('health-measurements.update', $measurement), [
            'measurement_type' => 'blood_pressure',
            'value_primary' => '80',
            'value_secondary' => '120',
            'measured_at' => DisplayTime::localInput($measurement->measured_at),
        ])->assertSessionHasErrors('value_primary');

        $this->assertDatabaseHas('health_measurements', [
            'id' => $measurement->id,
            'value_primary' => '80.0000',
            'value_secondary' => '120.0000',
        ]);

        $this->put(route('health-measurements.update', $measurement), [
            'measurement_type' => 'blood_pressure',
            'value_primary' => '190',
            'value_secondary' => '125',
            'measured_at' => DisplayTime::localInput($measurement->measured_at),
        ])->assertRedirect()
            ->assertSessionHas('highBloodPressureReading', true);

        $this->assertDatabaseHas('health_measurements', [
            'id' => $measurement->id,
            'value_primary' => '190.0000',
            'value_secondary' => '125.0000',
        ]);
    }

    public function test_saved_high_reading_guidance_is_retained_after_redirect(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('health-records.store'), [
                'measurement_type' => 'blood_pressure',
                'value_primary' => '190',
                'value_secondary' => '125',
                'measured_at' => DisplayTime::localInput(now()->subHour()),
            ])
            ->assertRedirect(route('health-records.index'))
            ->assertSessionHas('highBloodPressureReading', true);

        $this->get(route('health-records.index'))
            ->assertRedirect(route('my-health'));

        $this->get(route('my-health'))
            ->assertOk()
            ->assertSee('Very high reading guidance')
            ->assertSee('get emergency medical help now')
            ->assertSee('Saving this reading does not mean it is safe.');
    }

    public function test_measurement_history_filter_and_legacy_records_are_kept_separate(): void
    {
        $user = User::factory()->create();
        $user->healthRecords()->create([
            'assessment_date' => now()->subDays(2),
            'glucose' => 120,
            'blood_pressure' => 70,
            'pregnancies' => 2,
            'skin_thickness' => 20,
            'insulin' => 80,
            'bmi' => 25.5,
            'diabetes_pedigree_function' => .5,
            'age' => 35,
        ]);
        $user->healthMeasurements()->create($this->attributes('blood_glucose', 6.2));
        $user->healthMeasurements()->create($this->attributes('heart_rate', 72, ['measurement_context' => 'resting']));

        $this->actingAs($user)
            ->get(route('health-records.index', ['measurement_type' => 'blood_glucose']))
            ->assertOk()
            ->assertSee('Recent measurements')
            ->assertSee('6.20')
            ->assertSee('Legacy health records')
            ->assertSee('120')
            ->assertDontSee('72.00 bpm');
    }

    public function test_measurements_are_private_and_only_the_owner_can_edit_or_delete(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $measurement = $owner->healthMeasurements()->create($this->attributes('weight', 70));

        $this->actingAs($otherUser)
            ->get(route('health-records.index'))
            ->assertRedirect(route('my-health'));

        $this->get(route('health-measurements.edit', $measurement))->assertNotFound();
        $otherUpdate = $this->attributes('weight', 71);
        $otherUpdate['measured_at'] = DisplayTime::localInput(now()->subHour());
        $this->put(route('health-measurements.update', $measurement), $otherUpdate)->assertNotFound();
        $this->delete(route('health-measurements.destroy', $measurement))->assertNotFound();
        $this->assertDatabaseHas('health_measurements', ['id' => $measurement->id, 'value_primary' => '70.0000']);

        $ownerUpdate = $this->attributes('weight', 71, ['notes' => 'Updated']);
        $ownerUpdate['measured_at'] = DisplayTime::localInput(now()->subHour());
        $this->actingAs($owner)
            ->put(route('health-measurements.update', $measurement), $ownerUpdate)
            ->assertRedirect();

        $this->assertDatabaseHas('health_measurements', ['id' => $measurement->id, 'value_primary' => '71.0000', 'notes' => 'Updated']);
        $this->delete(route('health-measurements.destroy', $measurement))
            ->assertRedirect();
        $this->assertDatabaseMissing('health_measurements', ['id' => $measurement->id]);
    }

    public function test_measurement_model_relationships_and_controlled_types_are_available(): void
    {
        $user = User::factory()->create();
        $measurement = $user->healthMeasurements()->create($this->attributes('blood_pressure', 120, ['value_secondary' => 80]));

        $this->assertTrue($measurement->user->is($user));
        $this->assertTrue($user->healthMeasurements->contains($measurement));
        $this->assertSame(['blood_glucose', 'blood_pressure', 'weight', 'heart_rate'], HealthMeasurement::TYPES);
        $this->assertSame('120.00 / 80.00', $measurement->displayValue());
    }

    public function test_dashboard_education_replacement_keeps_measurements_and_the_health_trends_link(): void
    {
        $user = User::factory()->create();
        $user->healthMeasurements()->create($this->attributes('blood_glucose', 6.2));
        $user->healthMeasurements()->create($this->attributes('blood_glucose', 6.8, ['measured_at' => now()]));
        $user->healthMeasurements()->create($this->attributes('blood_pressure', 120, ['value_secondary' => 80]));

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Selected for your interests')
            ->assertDontSee('Latest health measurements')
            ->assertSee('View health trends')
            ->assertSee('href="'.route('health-trends').'"', false)
            ->assertDontSee('Blood Glucose Trend')
            ->assertDontSee('View data table for Blood Glucose Trend');

        $this->assertSame(3, $user->healthMeasurements()->count());

        $this->get(route('health-trends'))
            ->assertOk()
            ->assertSee('Blood Glucose Trend')
            ->assertSee('Blood Pressure Trend')
            ->assertSee('Systolic')
            ->assertSee('Diastolic')
            ->assertSee('does not diagnose conditions');
    }

    private function attributes(string $type, float $value, array $overrides = []): array
    {
        return array_merge([
            'measurement_type' => $type,
            'value_primary' => $value,
            'value_secondary' => null,
            'unit' => HealthMeasurement::UNITS[$type],
            'measurement_context' => null,
            'meal_context' => null,
            'measured_at' => now()->subHour(),
            'notes' => null,
        ], $overrides);
    }
}
