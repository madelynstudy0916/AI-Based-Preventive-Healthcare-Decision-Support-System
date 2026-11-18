<?php

namespace Tests\Feature;

use App\Models\HealthMeasurement;
use App\Models\PredictionResult;
use App\Models\User;
use App\Services\CdcAssessment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function createCdcAssessment(
        User $user,
        string $date,
        float $score = 0.72,
        string $version = CdcAssessment::VERSION,
    ): PredictionResult {
        $record = $user->healthRecords()->create([
            'assessment_type' => 'cdc',
            'assessment_date' => $date,
            'measured_at' => $date,
            'pregnancies' => 0,
            'glucose' => 0,
            'blood_pressure' => 0,
            'skin_thickness' => 0,
            'insulin' => 0,
            'bmi' => 24,
            'diabetes_pedigree_function' => 0,
            'age' => 35,
        ]);

        return $user->predictionResults()->create([
            'health_record_id' => $record->id,
            'assessment_date' => $date,
            'model_name' => CdcAssessment::MODEL,
            'model_version' => $version,
            'predicted_outcome' => 1,
            'probability_of_outcome_1' => $score,
            'model_score' => $score,
            'feature_snapshot' => ['BMI' => 24, 'Age' => 2],
        ]);
    }

    private function recordMeasurement(User $user, string $type, float $value, string $unit, string $date): HealthMeasurement
    {
        return $user->healthMeasurements()->create([
            'measurement_type' => $type,
            'value_primary' => $value,
            'value_secondary' => null,
            'unit' => $unit,
            'measured_at' => $date,
        ]);
    }

    public function test_dashboard_shows_helpful_empty_state_for_a_user_without_assessments(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('No saved assessments yet')
            ->assertSee('Start an assessment')
            ->assertSee('Assessment history and trends')
            ->assertSee('No assessments were found in this date range.');
    }

    public function test_dashboard_shows_current_measurements_and_latest_cdc_assessment(): void
    {
        $user = User::factory()->create();
        $this->recordMeasurement($user, 'blood_glucose', 5.8, 'mmol/L', now());
        $result = $this->createCdcAssessment($user, now()->toDateTimeString());

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Latest Health Measurements')
            ->assertSee('5.80')
            ->assertSee('mmol/L')
            ->assertSee('Latest CDC assessment')
            ->assertSee('CDC Logistic Regression')
            ->assertSee($result->model_version)
            ->assertSee('Experimental classification score:')
            ->assertSee('0.7200')
            ->assertSee('Assessment history and trends')
            ->assertSee('1 CDC assessment(s) in selected range')
            ->assertDontSee('Legacy Pima');
    }

    public function test_dashboard_only_shows_the_signed_in_users_measurements_and_assessments(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->recordMeasurement($user, 'blood_glucose', 5.6, 'mmol/L', now());
        $this->recordMeasurement($otherUser, 'blood_glucose', 9.9, 'mmol/L', now());
        $this->createCdcAssessment($user, now()->toDateTimeString(), 0.72);
        $otherResult = $this->createCdcAssessment($otherUser, now()->toDateTimeString(), 0.99, 'foreign-user-result');
        $ownerRecord = $user->healthRecords()->firstOrFail();

        $otherUser->predictionResults()->create([
            'health_record_id' => $ownerRecord->id,
            'assessment_date' => now(),
            'model_name' => CdcAssessment::MODEL,
            'model_version' => 'foreign-result',
            'predicted_outcome' => 1,
            'probability_of_outcome_1' => 0.99,
            'model_score' => 0.99,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('5.60')
            ->assertSee('0.7200')
            ->assertDontSee('9.90')
            ->assertDontSee('0.9900')
            ->assertDontSee($otherResult->model_version)
            ->assertDontSee('foreign-result');
    }

    public function test_legacy_pima_history_remains_separate_from_the_current_dashboard(): void
    {
        $user = User::factory()->create();
        $record = $user->healthRecords()->create([
            'assessment_date' => now(),
            'measured_at' => now(),
            'pregnancies' => 0,
            'glucose' => 142,
            'blood_pressure' => 72,
            'skin_thickness' => 20,
            'insulin' => 80,
            'bmi' => 27.5,
            'diabetes_pedigree_function' => 0.4,
            'age' => 35,
        ]);
        $user->predictionResults()->create([
            'health_record_id' => $record->id,
            'assessment_date' => now(),
            'model_name' => 'logistic_regression',
            'model_version' => 'legacy-pima-history-test',
            'predicted_outcome' => 1,
            'probability_of_outcome_1' => 0.72,
        ]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('No current CDC assessment')
            ->assertDontSee('Legacy Pima Logistic Regression')
            ->assertDontSee('legacy-pima-history-test');

        $this->get(route('health-records.index'))
            ->assertOk()
            ->assertSee('Legacy Pima Logistic Regression')
            ->assertSee('legacy-pima-history-test')
            ->assertSee('142');
    }
}
