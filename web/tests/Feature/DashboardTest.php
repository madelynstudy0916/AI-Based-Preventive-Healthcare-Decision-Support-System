<?php

namespace Tests\Feature;

use App\Models\HealthMeasurement;
use App\Models\PredictionResult;
use App\Models\User;
use App\Services\CdcAssessment;
use App\Services\CdcLifestyleAssessment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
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
        $response = $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('No saved assessments yet')
            ->assertSee('Start a new assessment')
            ->assertSee('Assessment history')
            ->assertSee('Selected for your interests')
            ->assertSee('Your assessment history starts here');

        $this->preview('empty', $response->getContent());
    }

    public function test_dashboard_replaces_measurements_with_education_and_keeps_latest_cdc_assessment(): void
    {
        $user = User::factory()->create();
        $this->recordMeasurement($user, 'blood_glucose', 5.8, 'mmol/L', now());
        $result = $this->createCdcAssessment($user, now()->toDateTimeString());

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Selected for your interests')
            ->assertDontSee('Latest health measurements')
            ->assertDontSee('5.80')
            ->assertSee('Latest health assessment')
            ->assertSee('Diabetes-related pattern identified')
            ->assertSee('This result does not mean you have diabetes.')
            ->assertDontSee('CDC')
            ->assertDontSee('BRFSS')
            ->assertDontSee('Logistic Regression')
            ->assertDontSee('Random Forest')
            ->assertDontSee($result->model_version)
            ->assertDontSee('Experimental classification score:')
            ->assertDontSee('0.7200')
            ->assertDontSee('Class 1')
            ->assertDontSee('features')
            ->assertSee('Assessment history')
            ->assertSee('1 assessment in this period')
            ->assertDontSee('Legacy Pima');
    }

    public function test_dashboard_only_shows_the_signed_in_users_measurements_and_assessments(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->recordMeasurement($user, 'blood_glucose', 5.6, 'mmol/L', now());
        $this->recordMeasurement($otherUser, 'blood_glucose', 9.9, 'mmol/L', now());
        $ownResult = $this->createCdcAssessment($user, now()->toDateTimeString(), 0.72);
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
            ->assertDontSee('5.60')
            ->assertSee('href="'.route('prediction.show', $ownResult->id).'"', false)
            ->assertDontSee('href="'.route('prediction.show', $otherResult->id).'"', false)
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
            ->assertSee('No saved assessments yet')
            ->assertDontSee('No clear diabetes-related pattern identified')
            ->assertDontSee('Diabetes-related pattern identified')
            ->assertDontSee('Legacy Pima Logistic Regression')
            ->assertDontSee('legacy-pima-history-test');

        $this->get(route('health-records.index'))
            ->assertOk()
            ->assertSee('Legacy Pima Logistic Regression')
            ->assertSee('legacy-pima-history-test')
            ->assertSee('142');
    }

    public function test_dashboard_formats_saved_inputs_without_changing_precision_or_technical_metadata(): void
    {
        $user = User::factory()->create(['name' => 'Nur Aisyah Binti Muhammad Abdullah']);
        $result = $this->createCdcAssessment($user, '2026-11-12 14:44:32');
        $result->healthRecord->update(['bmi' => 50.0000]);
        $result->update([
            'model_name' => CdcLifestyleAssessment::MODEL,
            'model_version' => CdcLifestyleAssessment::VERSION,
            'artifact_id' => 'saved-artifact-identity',
            'model_score' => 0.723456,
            'classification_threshold' => 0.412345,
            'input_snapshot' => ['height_cm' => 150, 'weight_kg' => 112.5],
            'feature_snapshot' => ['BMI' => 50, 'ActivityMinutes' => 0.1, 'FruitFrequency' => 0.001, 'VegetableFrequency' => 0],
        ]);
        $this->recordMeasurement($user, 'blood_glucose', 5.8, 'mmol/L', '2026-11-12 14:44:32');
        $this->recordMeasurement($user, 'weight', 112.5, 'kg', '2026-11-13 02:00:00');
        $this->recordMeasurement($user, 'heart_rate', 72, 'bpm', '2026-11-13 02:00:00');
        $pressure = $this->recordMeasurement($user, 'blood_pressure', 120, 'mmHg', '2026-11-12 14:44:32');
        $pressure->update(['value_secondary' => 80]);
        $before = $result->fresh()->getAttributes();

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee($user->name)
            ->assertSee('12 Nov 2026, 10:44 pm MYT')
            ->assertSee('50.0')
            ->assertSee('kg/m²')
            ->assertDontSee('50.0000')
            ->assertDontSee('120 / 80')
            ->assertSee('Moderate-equivalent activity')
            ->assertSee('Fruit frequency (including pure juice)')
            ->assertSee('&lt;1', false)
            ->assertSee('&lt;0.01', false)
            ->assertSee('0.00')
            ->assertDontSee('servings')
            ->assertDontSee('Random Forest')
            ->assertDontSee('CDC')
            ->assertDontSee('BRFSS')
            ->assertDontSee('Class 1')
            ->assertDontSee('0.7235')
            ->assertDontSee('0.4123')
            ->assertDontSee('saved-artifact-identity')
            ->assertDontSee(CdcLifestyleAssessment::VERSION)
            ->assertSee('href="'.route('prediction.show', $result->id).'"', false)
            ->assertDontSee('href="'.route('my-health', ['add' => 1]).'#add-update"', false)
            ->assertSee('href="'.route('health-reports.index').'"', false);

        $this->assertSame($before, $result->fresh()->getAttributes());
        $technicalSummary = $this->blade('<x-assessment-summary :result="$result" />', ['result' => $result->fresh()]);
        $technicalSummary->assertSee('CDC Detailed Lifestyle Random Forest')
            ->assertSee(CdcLifestyleAssessment::VERSION)->assertSee('0.7235')->assertSee('0.4123');
        $this->assertSame(1, substr_count($response->getContent(), 'View assessment and explanation'));
        $this->preview('populated', $response->getContent());
    }

    #[TestWith([CdcAssessment::MODEL, 0, 'No clear diabetes-related pattern identified', 'This result does not rule out diabetes.'])]
    #[TestWith([CdcAssessment::MODEL, 1, 'Diabetes-related pattern identified', 'This result does not mean you have diabetes.'])]
    #[TestWith([CdcLifestyleAssessment::MODEL, 0, 'No clear diabetes-related pattern identified', 'This result does not rule out diabetes.'])]
    #[TestWith([CdcLifestyleAssessment::MODEL, 1, 'Diabetes-related pattern identified', 'This result does not mean you have diabetes.'])]
    public function test_dashboard_uses_consistent_plain_language_for_each_supported_class(string $model, int $outcome, string $title, string $supporting): void
    {
        $user = User::factory()->create();
        $result = $this->createCdcAssessment($user, '2026-11-12 14:44:00');
        $result->update(['model_name' => $model, 'predicted_outcome' => $outcome]);
        $before = $result->fresh()->getAttributes();

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee($title)
            ->assertSee($supporting)
            ->assertDontSee('Your answers resemble')
            ->assertDontSee('Class 0')
            ->assertDontSee('Class 1')
            ->assertDontSee('Low risk')
            ->assertDontSee('High risk')
            ->assertDontSee('diabetes-free');

        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        foreach (['latest-assessment-result', 'assessment-history'] as $section) {
            $this->assertSame($title, $xpath->query('//*[@id="'.$section.'"]//strong[@class="dashboard-assessment-result-title"]')->item(0)?->textContent);
            $this->assertSame($supporting, $xpath->query('//*[@id="'.$section.'"]//p[@class="dashboard-assessment-result-supporting"]')->item(0)?->textContent);
        }
        $this->assertSame($before, $result->fresh()->getAttributes());
        $this->preview('outcome-'.$outcome, $response->getContent());
    }

    public function test_unrecognised_outcome_is_not_presented_as_a_negative_result(): void
    {
        $user = User::factory()->create();
        $result = $this->createCdcAssessment($user, '2026-11-12 14:44:00');
        $result->update(['predicted_outcome' => 2]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('The saved result could not be summarised.')
            ->assertDontSee('No clear diabetes-related pattern identified')
            ->assertDontSee('Diabetes-related pattern identified');
    }

    public function test_missing_assessment_result_and_inputs_are_distinct_from_a_recorded_zero(): void
    {
        $user = User::factory()->create();
        $result = $this->createCdcAssessment($user, '2026-11-12 14:44:00');
        $result->healthRecord->update(['bmi' => null]);
        $result->delete();
        $this->recordMeasurement($user, 'blood_glucose', 0, 'mmol/L', '2026-11-12 14:44:00');

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('Latest health assessment')
            ->assertSee('No saved result is available for this assessment.')
            ->assertSee('Not recorded')
            ->assertDontSee('0.00')
            ->assertSee('Selected for your interests')
            ->assertDontSee('No saved assessments yet')
            ->assertDontSee('View assessment and explanation');
    }

    public function test_history_filters_use_malaysia_day_boundaries_and_render_newest_first(): void
    {
        $user = User::factory()->create();
        $before = $this->createCdcAssessment($user, '2026-11-11 15:59:59');
        $start = $this->createCdcAssessment($user, '2026-11-11 16:00:00');
        $end = $this->createCdcAssessment($user, '2026-11-12 15:59:59');
        $after = $this->createCdcAssessment($user, '2026-11-12 16:00:00');

        $response = $this->actingAs($user)->get(route('dashboard', ['start_date' => '2026-11-12', 'end_date' => '2026-11-12']))
            ->assertOk()->assertSee('2 assessments in this period')
            ->assertSee('value="2026-11-12"', false);

        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $links = $xpath->query('//*[@id="assessment-history"]//tbody//a');
        $this->assertSame([
            route('prediction.show', $end->id),
            route('prediction.show', $start->id),
        ], array_map(fn ($link) => $link->getAttribute('href'), iterator_to_array($links)));
        $this->assertSame(4, $user->healthRecords()->count());
        $this->assertModelExists($before);
        $this->assertModelExists($after);

        $empty = $this->get(route('dashboard', ['start_date' => '2026-11-14', 'end_date' => '2026-11-14']))
            ->assertOk()->assertSee('No assessments in this period')->assertSee('Try a different date range')
            ->assertSee('View assessment and explanation');
        $this->preview('filtered-empty', $empty->getContent());
    }

    private function preview(string $name, string $html): void
    {
        if ($directory = getenv('HOME_DASHBOARD_FIXTURES')) {
            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
            file_put_contents($directory.'/dashboard-'.$name.'.html', $html);
        }
        if (getenv('CAREPULSE_UI_PREVIEW') !== '1') {
            return;
        }

        $directory = storage_path('framework/testing/dashboard-ui');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $html = str_replace('http://127.0.0.1:8000', 'http://127.0.0.1:8767', $html);
        file_put_contents($directory.'/'.$name.'.html', $html);
    }
}
