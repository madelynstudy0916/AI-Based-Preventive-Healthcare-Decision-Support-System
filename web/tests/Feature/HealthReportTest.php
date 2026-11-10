<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\HealthReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class HealthReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_summarizes_latest_measurements_and_simple_changes_in_the_selected_period(): void
    {
        $user = User::factory()->create();
        $this->measurement($user, 'weight', 68.5, '2026-06-01 01:00:00');
        $this->measurement($user, 'weight', 68.7, '2026-06-30 01:00:00');
        $this->measurement($user, 'blood_glucose', 5.6, '2026-06-01 01:00:00');
        $this->measurement($user, 'blood_glucose', 6.1, '2026-06-30 01:00:00');
        $this->measurement($user, 'heart_rate', 72, '2026-07-01 01:00:00');

        $this->actingAs($user)
            ->get(route('health-reports.index', ['start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
            ->assertOk()
            ->assertSee('Generate Report')
            ->assertSee('Report History')
            ->assertDontSee('Download report')
            ->assertSee('Report Overview')
            ->assertSee('Health Summary')
            ->assertSee('Changes During This Period')
            ->assertSee('Weight increased from 68.5 kg to 68.7 kg.')
            ->assertSee('Blood glucose increased from 5.6 mmol/L to 6.1 mmol/L.')
            ->assertSee('No blood pressure readings were recorded during this period.')
            ->assertSee('No heart rate readings were recorded during this period.')
            ->assertSee('6.1')
            ->assertDontSee('72 bpm')
            ->assertSee('View Health Indicator Trends')
            ->assertSee('View Personalised Guidance')
            ->assertSee('not a diagnosis or medical advice')
            ->assertDontSee('Feature inputs')
            ->assertDontSee('model explanation')
            ->assertDontSee('risk probability');
    }

    public function test_latest_assessment_is_a_short_reference_with_a_link_to_details(): void
    {
        $user = User::factory()->create();
        $record = $user->healthRecords()->create([
            'assessment_date' => '2026-06-12 14:30:00',
            'measured_at' => '2026-06-12 14:30:00',
            'pregnancies' => 0,
            'glucose' => 142,
            'blood_pressure' => 72,
            'skin_thickness' => 20,
            'insulin' => 80,
            'bmi' => 27.5,
            'diabetes_pedigree_function' => 0.4,
            'age' => 35,
        ]);
        $result = $user->predictionResults()->create([
            'health_record_id' => $record->id,
            'assessment_date' => '2026-06-12 14:30:00',
            'model_name' => 'logistic_regression',
            'model_version' => 'test-model-1',
            'predicted_outcome' => 0,
            'probability_of_outcome_1' => 0.31,
        ]);

        $this->actingAs($user)
            ->get(route('health-reports.index', ['start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
            ->assertOk()
            ->assertSee('Latest Assessment Snapshot')
            ->assertSee('Estimated risk level:')
            ->assertSee('Lower estimated likelihood')
            ->assertDontSee('Negative (0)')
            ->assertDontSee('Positive (1)')
            ->assertSee('View Assessment Details')
            ->assertSee(route('prediction.show', $result->id))
            ->assertDontSee('31.0%')
            ->assertDontSee('test-model-1');
    }

    public function test_report_history_lists_generated_period_with_view_and_pdf_actions(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)
            ->get(route('health-reports.index', ['start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
            ->assertOk();
        $report = HealthReport::query()->where('user_id', $user->id)->firstOrFail();

        $this->get(route('health-reports.history'))
            ->assertOk()
            ->assertSee('Generated Date')
            ->assertSee('Reporting Period')
            ->assertSee('Actions')
            ->assertSee('2026-06-01 to 2026-06-30')
            ->assertSee(route('health-reports.pdf', $report->id))
            ->assertSee(route('health-reports.show', $report->id))
            ->assertSee('Review reports you previously generated in CarePulse.')
            ->assertSee('Your generated reports are saved to your CarePulse account.');
    }

    public function test_report_is_persisted_once_and_is_available_after_a_new_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('health-reports.index', ['start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
            ->assertOk();
        $this->get(route('health-reports.index', ['start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
            ->assertOk();

        $this->assertDatabaseCount('health_reports', 1);
        $this->assertDatabaseHas('health_reports', [
            'user_id' => $user->id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);

        Auth::logout();
        $this->actingAs($user)
            ->get(route('health-reports.history'))
            ->assertOk()
            ->assertSee('2026-06-01 to 2026-06-30');
    }

    public function test_reports_are_owned_by_the_authenticated_user(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($owner)
            ->get(route('health-reports.index', ['start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
            ->assertOk();
        $report = HealthReport::query()->where('user_id', $owner->id)->firstOrFail();

        $this->actingAs($other)
            ->get(route('health-reports.show', $report->id))
            ->assertNotFound();
        $this->get(route('health-reports.pdf', $report->id))
            ->assertNotFound();
        $this->get(route('health-reports.history'))
            ->assertOk()
            ->assertDontSee('2026-06-01 to 2026-06-30');
    }

    public function test_historical_report_uses_its_saved_snapshot(): void
    {
        $user = User::factory()->create();
        $this->measurement($user, 'weight', 68.5, '2026-06-12 14:30:00');

        $this->actingAs($user)
            ->get(route('health-reports.index', ['start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
            ->assertOk()
            ->assertSee('68.5');
        $report = HealthReport::query()->where('user_id', $user->id)->firstOrFail();

        $user->healthMeasurements()->firstOrFail()->update(['value_primary' => 72.4]);

        $this->get(route('health-reports.show', $report->id))
            ->assertOk()
            ->assertSee('68.5')
            ->assertDontSee('72.4');
    }

    public function test_higher_assessment_uses_user_facing_risk_wording(): void
    {
        $user = User::factory()->create();
        $record = $user->healthRecords()->create([
            'assessment_date' => '2026-06-12 14:30:00', 'measured_at' => '2026-06-12 14:30:00',
            'pregnancies' => 0, 'glucose' => 142, 'blood_pressure' => 72, 'skin_thickness' => 20,
            'insulin' => 80, 'bmi' => 27.5, 'diabetes_pedigree_function' => 0.4, 'age' => 35,
        ]);
        $user->predictionResults()->create([
            'health_record_id' => $record->id, 'assessment_date' => '2026-06-12 14:30:00',
            'model_name' => 'logistic_regression', 'model_version' => 'test-model-1',
            'predicted_outcome' => 1, 'probability_of_outcome_1' => 0.81,
        ]);

        $this->actingAs($user)
            ->get(route('health-reports.index', ['start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
            ->assertOk()
            ->assertSee('Higher estimated likelihood')
            ->assertDontSee('Positive (1)')
            ->assertDontSee('Negative (0)');
    }

    public function test_date_range_must_be_valid_and_report_routes_require_authentication(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('health-reports.index'))
            ->get('/health-reports?start_date=2026-06-30&end_date=2026-06-01')
            ->assertSessionHasErrors(['start_date', 'end_date']);

        Auth::logout();
        $this->get(route('health-reports.index'))->assertRedirect(route('login'));
        $this->get(route('health-reports.history'))->assertRedirect(route('login'));
        $this->get(route('health-reports.pdf', 999999))
            ->assertRedirect(route('login'));
    }

    public function test_user_can_download_a_concise_pdf_for_the_selected_period(): void
    {
        $user = User::factory()->create();
        $this->measurement($user, 'weight', 68.7, '2026-06-12 14:30:00');

        $this->actingAs($user)
            ->get(route('health-reports.index', ['start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
            ->assertOk();
        $report = HealthReport::query()->where('user_id', $user->id)->firstOrFail();

        $response = $this
            ->get(route('health-reports.pdf', $report->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename=health-report-2026-06-01-to-2026-06-30.pdf');

        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_pdf_cannot_be_downloaded_before_a_report_is_generated(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('health-reports.pdf', 999999))
            ->assertNotFound();
    }

    public function test_report_generated_timestamp_uses_malaysia_time(): void
    {
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::parse('2026-06-12 08:00:00', 'UTC'));

        try {
            $this->actingAs($user)
                ->get(route('health-reports.index', ['start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
                ->assertOk()
                ->assertSee('12 Jun 2026 MYT');
        } finally {
            Carbon::setTestNow();
        }
    }

    private function measurement(User $user, string $type, float $value, string $measuredAt): void
    {
        $user->healthMeasurements()->create([
            'measurement_type' => $type,
            'value_primary' => $value,
            'value_secondary' => $type === 'blood_pressure' ? 80 : null,
            'unit' => match ($type) {
                'blood_glucose' => 'mmol/L',
                'blood_pressure' => 'mmHg',
                'weight' => 'kg',
                'heart_rate' => 'bpm',
            },
            'measured_at' => $measuredAt,
        ]);
    }
}
