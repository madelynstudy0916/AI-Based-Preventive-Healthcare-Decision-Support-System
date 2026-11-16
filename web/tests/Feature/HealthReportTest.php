<?php

namespace Tests\Feature;

use App\Models\HealthReport;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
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
            ->get(route('health-reports.index', ['report_type' => 'progress_monitoring', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
            ->assertOk()
            ->assertSee('Generate Report')
            ->assertSee('Report History')
            ->assertDontSee('Download report')
            ->assertSee('Report Overview')
            ->assertSee('Health indicator changes')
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
            ->assertSee('Legacy Pima Logistic Regression')
            ->assertSee('test-model-1')
            ->assertSee('31.0%');
    }

    public function test_report_history_lists_generated_period_with_view_and_pdf_actions(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)
            ->get(route('health-reports.index', ['report_type' => 'progress_monitoring', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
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
            ->get(route('health-reports.index', ['report_type' => 'progress_monitoring', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
            ->assertOk();
        $this->get(route('health-reports.index', ['report_type' => 'progress_monitoring', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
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
            ->get(route('health-reports.index', ['report_type' => 'progress_monitoring', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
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
            ->get(route('health-reports.index', ['report_type' => 'progress_monitoring', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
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

    public function test_personal_summary_uses_latest_available_measurement_outside_selected_period(): void
    {
        $user = User::factory()->create();
        $this->measurement($user, 'weight', 61.2, '2026-07-10 02:00:00');

        $this->actingAs($user)
            ->get(route('health-reports.index', [
                'report_type' => 'personal_summary',
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ]))
            ->assertOk()
            ->assertSee('Personal Health Summary')
            ->assertSee('61.2')
            ->assertSee('No stored prediction result is available')
            ->assertSee('not a diagnosis');
    }

    public function test_consultation_summary_uses_dated_data_and_medical_disclaimer(): void
    {
        $user = User::factory()->create();
        $this->measurement($user, 'weight', 68.5, '2026-06-12 14:30:00');

        $this->actingAs($user)
            ->get(route('health-reports.index', [
                'report_type' => 'consultation_summary',
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ]))
            ->assertOk()
            ->assertSee('Health Consultation Summary')
            ->assertSee('68.5 kg')
            ->assertSee('12 Jun 2026')
            ->assertSee('not a medical diagnosis or a substitute for professional clinical assessment')
            ->assertDontSee('Prescribed treatment');
    }

    public function test_same_period_supports_different_types_and_reuses_each_saved_snapshot(): void
    {
        $user = User::factory()->create();
        $this->measurement($user, 'weight', 68.5, '2026-06-12 14:30:00');
        $period = ['start_date' => '2026-06-01', 'end_date' => '2026-06-30'];

        $this->actingAs($user)->get(route('health-reports.index', $period + ['report_type' => 'personal_summary']))
            ->assertOk()->assertSee('Personal Health Summary');
        $personal = $user->healthReports()->where('report_type', 'personal_summary')->firstOrFail();
        $user->healthMeasurements()->firstOrFail()->update(['value_primary' => 72.4]);

        $this->get(route('health-reports.index', $period + ['report_type' => 'personal_summary']))
            ->assertOk()->assertSee('68.5');
        $this->get(route('health-reports.index', $period + ['report_type' => 'progress_monitoring']))
            ->assertOk()->assertSee('Health Progress & Monitoring');
        $this->get(route('health-reports.index', $period + ['report_type' => 'consultation_summary']))
            ->assertOk()->assertSee('Health Consultation Summary');

        $this->assertDatabaseCount('health_reports', 3);
        $this->assertSame(68.5, (float) $personal->fresh()->report_snapshot['latest_measurements']['weight']['value']);
        $this->get(route('health-reports.history'))
            ->assertOk()->assertSee('Personal Health Summary')->assertSee('Health Progress & Monitoring')->assertSee('Health Consultation Summary');
    }

    public function test_prediction_history_with_incompatible_models_is_listed_without_comparison(): void
    {
        $user = User::factory()->create();
        foreach ([['model-a', 'v1'], ['model-b', 'v2']] as [$name, $version]) {
            $record = $user->healthRecords()->create([
                'assessment_date' => '2026-06-12 14:30:00', 'measured_at' => '2026-06-12 14:30:00',
                'pregnancies' => 0, 'glucose' => 142, 'blood_pressure' => 72, 'skin_thickness' => 20,
                'insulin' => 80, 'bmi' => 27.5, 'diabetes_pedigree_function' => 0.4, 'age' => 35,
            ]);
            $user->predictionResults()->create([
                'health_record_id' => $record->id, 'assessment_date' => $record->assessment_date,
                'model_name' => $name, 'model_version' => $version,
                'predicted_outcome' => 0, 'probability_of_outcome_1' => 0.2,
            ]);
        }

        $this->actingAs($user)
            ->get(route('health-reports.index', [
                'report_type' => 'progress_monitoring', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30',
            ]))
            ->assertOk()->assertSee('Model-a')->assertSee('Model-b')
            ->assertSee('not enough assessments from a comparable recorded model configuration');
    }

    public function test_invalid_report_type_is_rejected_and_period_pdf_route_never_guesses_a_type(): void
    {
        $user = User::factory()->create();
        $period = ['start_date' => '2026-06-01', 'end_date' => '2026-06-30'];
        $this->actingAs($user)->get(route('health-reports.index', $period + ['report_type' => 'unknown']))
            ->assertSessionHasErrors('report_type');

        $user->healthReports()->create($period + [
            'report_type' => 'personal_summary', 'generated_at' => now(), 'report_snapshot' => ['report_type' => 'personal_summary'],
        ]);
        $user->healthReports()->create($period + [
            'report_type' => 'progress_monitoring', 'generated_at' => now(), 'report_snapshot' => ['report_type' => 'progress_monitoring'],
        ]);
        $this->get(route('health-reports.pdf.period', $period))->assertNotFound();
        $this->get(route('health-reports.pdf.period', $period + ['report_type' => 'personal_summary']))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_report_type_indexes_allow_distinct_types_and_keep_legacy_period_unique_on_sqlite(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $user = User::factory()->create();
        $period = ['start_date' => '2026-06-01', 'end_date' => '2026-06-30'];
        foreach (['personal_summary', 'progress_monitoring'] as $type) {
            $user->healthReports()->create($period + [
                'report_type' => $type, 'generated_at' => now(), 'report_snapshot' => [],
            ]);
        }
        $this->assertDatabaseCount('health_reports', 2);

        $legacy = User::factory()->create();
        $legacy->healthReports()->create($period + ['generated_at' => now(), 'report_snapshot' => []]);
        try {
            $legacy->healthReports()->create($period + ['generated_at' => now(), 'report_snapshot' => []]);
            $this->fail('The partial unique index should reject a second legacy NULL-type report for the same period.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, $legacy->healthReports()->count());
        }
    }

    public function test_null_type_legacy_report_remains_identified_and_accessible(): void
    {
        $user = User::factory()->create();
        $report = $user->healthReports()->create([
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
            'generated_at' => now(),
            'report_snapshot' => [
                'latest_measurements' => [
                    'weight' => ['value' => '68.5', 'unit' => 'kg', 'measured_at' => '2026-06-12T14:30:00+00:00'],
                ],
                'changes' => [],
                'latest_assessment' => null,
            ],
        ]);

        $this->actingAs($user)
            ->get(route('health-reports.history'))
            ->assertOk()->assertSee('Legacy Report');
        $this->get(route('health-reports.show', $report->id))
            ->assertOk()->assertSee('Legacy Report')->assertSee('68.5');
        $pdf = $this->get(route('health-reports.pdf', $report->id))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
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
