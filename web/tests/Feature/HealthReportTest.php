<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class HealthReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_view_and_print_their_own_report_for_an_inclusive_assessment_date_range(): void
    {
        $user = User::factory()->create();
        // Malaysia date boundaries are stored in UTC.
        $this->createAssessment($user, '2026-05-31 15:59:59', 109, [
            ['model' => 'logistic_regression', 'outcome' => 1, 'probability' => 0.92],
        ]);
        $this->createAssessment($user, '2026-05-31 16:00:00', 110, [
            ['model' => 'logistic_regression', 'outcome' => 1, 'probability' => 0.72],
            ['model' => 'random_forest', 'outcome' => 0, 'probability' => 0.31],
        ]);
        $this->createAssessment($user, '2026-06-30 15:59:59', 145, [
            ['model' => 'logistic_regression', 'outcome' => 0, 'probability' => 0.28],
            ['model' => 'random_forest', 'outcome' => 1, 'probability' => 0.69],
        ]);
        $this->createAssessment($user, '2026-06-30 16:00:00', 180, [
            ['model' => 'logistic_regression', 'outcome' => 1, 'probability' => 0.91],
        ]);

        $this->actingAs($user)
            ->get(route('health-reports.index', [
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ]))
            ->assertOk()
            ->assertSee('2026-06-01 to 2026-06-30')
            ->assertSee('2 health record(s)')
            ->assertSee('Assessment 1 Jun 2026, 12:00 AM MYT')
            ->assertSee('Assessment 30 Jun 2026, 11:59 PM MYT')
            ->assertSee('72.0%')
            ->assertSee('31.0%')
            ->assertSee('Legacy Pima Random Forest')
            ->assertSee('Legacy Pima Logistic Regression')
            ->assertSee('Legacy Pima score')
            ->assertSee('clinically validated disease probabilities')
            ->assertSee('Blood pressure (mm Hg; type not specified)')
            ->assertSee('Skin thickness (mm; site not specified)')
            ->assertSee('BMI (unit not specified by input form)')
            ->assertSee('Diabetes pedigree function (unit not specified)')
            ->assertSee('Prototype disclaimer')
            ->assertSee('window.print()', false)
            ->assertSee(route('health-reports.pdf', [
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ]))
            ->assertDontSee('Assessment 31 May 2026')
            ->assertDontSee('92.0%')
            ->assertDontSee('Assessment 1 Jul 2026')
            ->assertDontSee('91.0%');
    }

    public function test_report_only_includes_the_signed_in_users_records_and_prediction_results(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $ownerRecord = $this->createAssessment($user, '2026-06-12 14:30:00', 120, [
            ['model' => 'logistic_regression', 'outcome' => 1, 'probability' => 0.73],
        ]);
        $this->createAssessment($otherUser, '2026-06-13 14:30:00', 199, [
            ['model' => 'random_forest', 'outcome' => 0, 'probability' => 0.12],
        ]);
        $otherUser->predictionResults()->create([
            'health_record_id' => $ownerRecord->id,
            'assessment_date' => '2026-06-12 14:30:00',
            'model_name' => 'random_forest',
            'model_version' => 'mislinked-version',
            'predicted_outcome' => 1,
            'probability_of_outcome_1' => 0.99,
        ]);

        $this->actingAs($user)
            ->get(route('health-reports.index', [
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ]))
            ->assertOk()
            ->assertSee('120')
            ->assertSee('test-model-1')
            ->assertSee('Legacy Pima Logistic Regression')
            ->assertDontSee('199')
            ->assertDontSee('mislinked-version')
            ->assertDontSee('99.0%')
            ->assertDontSee('secret-model-version');
    }

    public function test_report_labels_both_preserved_legacy_models_and_versions(): void
    {
        $user = User::factory()->create();
        $this->createAssessment($user, '2026-06-12 14:30:00', 142, [
            ['model' => 'logistic_regression', 'outcome' => 1, 'probability' => 0.73],
            ['model' => 'random_forest', 'outcome' => 0, 'probability' => 0.24],
        ]);

        $this->actingAs($user)
            ->get(route('health-reports.index', [
                'start_date' => '2026-06-12',
                'end_date' => '2026-06-12',
            ]))
            ->assertOk()
            ->assertSee('aria-label="Selected prototype result"', false)
            ->assertSee('Positive (1)')
            ->assertSee('73.0%')
            ->assertSee('24.0%')
            ->assertSee('Legacy Pima Logistic Regression')
            ->assertSee('Legacy Pima Random Forest');
    }

    public function test_report_requires_a_valid_ordered_date_range_and_requires_authentication(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('health-reports.index'))
            ->get('/health-reports?start_date=2026-06-30&end_date=2026-06-01')
            ->assertSessionHasErrors(['start_date', 'end_date']);

        Auth::logout();

        $this->get(route('health-reports.index'))
            ->assertRedirect(route('login'));

        $this->get(route('health-reports.pdf', [
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]))->assertRedirect(route('login'));
    }

    public function test_user_can_download_a_pdf_for_their_selected_range(): void
    {
        $user = User::factory()->create();
        $this->createAssessment($user, '2026-06-12 14:30:00', 142, [
            ['model' => 'logistic_regression', 'outcome' => 1, 'probability' => 0.73],
            ['model' => 'random_forest', 'outcome' => 0, 'probability' => 0.24],
        ]);

        $response = $this->actingAs($user)
            ->get(route('health-reports.pdf', [
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader(
                'content-disposition',
                'attachment; filename=health-report-2026-06-01-to-2026-06-30.pdf',
            );

        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_pdf_download_requires_both_valid_dates(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/health-reports/pdf?start_date=2026-06-01')
            ->assertSessionHasErrors('end_date');
    }

    public function test_report_generated_timestamp_uses_malaysia_time(): void
    {
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::parse('2026-06-12 08:00:00', 'UTC'));

        try {
            $this->actingAs($user)
                ->get(route('health-reports.index', [
                    'start_date' => '2026-06-01',
                    'end_date' => '2026-06-30',
                ]))
                ->assertOk()
                ->assertSee('Report generated: 12 Jun 2026, 4:00 PM Malaysia time (UTC+08:00)');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_seeded_demo_account_and_test_model_results_are_marked(): void
    {
        $user = User::factory()->create([
            'email' => User::DEMO_ACCOUNT_EMAIL,
        ]);
        $this->createAssessment($user, '2026-06-12 14:30:00', 142, [
            ['model' => 'logistic_regression', 'outcome' => 1, 'probability' => 0.73],
            ['model' => 'random_forest', 'outcome' => 0, 'probability' => 0.24],
        ]);

        $this->actingAs($user)
            ->get(route('health-reports.index', [
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-30',
            ]))
            ->assertOk()
            ->assertSee('Test/demo record')
            ->assertSee('seeded demo account')
            ->assertSee('Test/demo result')
            ->assertSee('test-model-1');
    }

    /**
     * @param  list<array{model: string, outcome: int, probability: float}>  $results
     */
    private function createAssessment(
        User $user,
        string $assessmentDate,
        float $glucose,
        array $results,
        string $modelVersion = 'test-model-1',
    ): object {
        $record = $user->healthRecords()->create([
            'assessment_date' => $assessmentDate,
            'measured_at' => $assessmentDate,
            'pregnancies' => 0,
            'glucose' => $glucose,
            'blood_pressure' => 72,
            'skin_thickness' => 20,
            'insulin' => 80,
            'bmi' => 27.5,
            'diabetes_pedigree_function' => 0.4,
            'age' => 35,
        ]);

        foreach ($results as $result) {
            $user->predictionResults()->create([
                'health_record_id' => $record->id,
                'assessment_date' => $assessmentDate,
                'model_name' => $result['model'],
                'model_version' => $modelVersion,
                'predicted_outcome' => $result['outcome'],
                'probability_of_outcome_1' => $result['probability'],
            ]);
        }

        return $record;
    }
}
