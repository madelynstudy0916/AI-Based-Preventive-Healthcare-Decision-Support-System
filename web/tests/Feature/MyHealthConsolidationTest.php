<?php

namespace Tests\Feature;

use App\Models\HealthMeasurement;
use App\Models\User;
use App\Support\DisplayTime;
use Carbon\Carbon;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class MyHealthConsolidationTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-11 12:00:00', 'UTC'));
    }

    public function test_my_health_navigation_keeps_only_overview_and_trends(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('my-health'))
            ->assertOk()
            ->assertSee('Review your overview, calendar and health updates.')
            ->assertSee('Health indicator trends')
            ->assertSee('Review measurements over time')
            ->assertDontSee('Health records')
            ->assertDontSee('View your saved information');
    }

    public function test_redundant_health_records_index_redirects_to_my_health_for_current_users(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('health-records.index'))
            ->assertRedirect(route('my-health'));
    }

    public function test_selected_calendar_day_exposes_existing_edit_and_delete_routes(): void
    {
        $user = User::factory()->create();
        $measurement = $user->healthMeasurements()->create([
            'measurement_type' => 'weight',
            'value_primary' => 68.7,
            'unit' => HealthMeasurement::UNITS['weight'],
            'measured_at' => DisplayTime::localToUtc('2026-11-11T08:00'),
        ]);

        $this->actingAs($user)
            ->get(route('my-health', ['month' => '2026-11', 'date' => '2026-11-11']))
            ->assertOk()
            ->assertSee('68.70 kg')
            ->assertSee('href="'.route('health-measurements.edit', $measurement).'"', false)
            ->assertSee('action="'.route('health-measurements.destroy', $measurement).'"', false)
            ->assertSee('Delete this measurement?');
    }

    public function test_existing_measurement_routes_still_protect_ownership_and_return_to_calendar(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $measurement = $owner->healthMeasurements()->create([
            'measurement_type' => 'weight',
            'value_primary' => 68.7,
            'unit' => HealthMeasurement::UNITS['weight'],
            'measured_at' => DisplayTime::localToUtc('2026-11-11T08:00'),
        ]);

        $this->actingAs($other)
            ->get(route('health-measurements.edit', $measurement))
            ->assertNotFound();

        $this->actingAs($owner)
            ->put(route('health-measurements.update', $measurement), [
                'measurement_type' => 'weight',
                'value_primary' => '69.1',
                'measured_at' => '2026-11-11T09:00',
            ])
            ->assertRedirect(route('my-health', ['month' => '2026-11', 'date' => '2026-11-11']));

        $this->assertDatabaseHas('health_measurements', [
            'id' => $measurement->id,
            'user_id' => $owner->id,
            'value_primary' => '69.1000',
        ]);

        $this->delete(route('health-measurements.destroy', $measurement))
            ->assertRedirect(route('my-health', ['month' => '2026-11', 'date' => '2026-11-11']));

        $this->assertDatabaseMissing('health_measurements', ['id' => $measurement->id]);
    }

    public function test_add_update_ocr_and_measurement_guidance_remain_available_in_my_health(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('my-health', ['type' => 'blood_pressure', 'add' => 1]))
            ->assertOk()
            ->assertSee('+ Add Health Update')
            ->assertSee('data-ocr-url="'.route('my-health.blood-pressure-ocr').'"', false)
            ->assertSee('Scan blood pressure monitor')
            ->assertSee('How to measure blood pressure')
            ->assertSee('How to measure', false);
    }
}
