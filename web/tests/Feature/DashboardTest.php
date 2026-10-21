<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function createAssessment(
        User $user,
        string $date,
        float $glucose,
        array $models = ['logistic_regression', 'random_forest'],
    ): void {
        $record = $user->healthRecords()->create([
            'assessment_date' => $date,
            'measured_at' => $date,
            'pregnancies' => 0,
            'glucose' => $glucose,
            'blood_pressure' => 72,
            'skin_thickness' => 20,
            'insulin' => 80,
            'bmi' => 27.5,
            'diabetes_pedigree_function' => 0.4,
            'age' => 35,
        ]);

        foreach ($models as $model) {
            $user->predictionResults()->create([
                'health_record_id' => $record->id,
                'assessment_date' => $date,
                'model_name' => $model,
                'model_version' => 'dashboard-test-1',
                'predicted_outcome' => $model === 'logistic_regression' ? 1 : 0,
                'probability_of_outcome_1' => $model === 'logistic_regression' ? 0.72 : 0.31,
            ]);
        }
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

    public function test_dashboard_shows_latest_measurements_results_and_single_record_trend_message(): void
    {
        $user = User::factory()->create();
        $this->createAssessment($user, '2026-05-02 10:00:00', 117);
        $this->createAssessment($user, '2026-06-12 14:30:00', 142);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('142')
            ->assertSee('Latest saved prediction results')
            ->assertSee('72.0%')
            ->assertSee('Prototype estimates · not diagnoses')
            ->assertSee('Pima Indian women aged 21 and older')
            ->assertSee('Assessment history and trends')
            ->assertSee('Glucose over assessment dates')
            ->assertSee('BMI over assessment dates')
            ->assertSee('Blood pressure over assessment dates')
            ->assertSee('Prototype outcome estimate over assessment dates')
            ->assertDontSee('Random Forest')
            ->assertDontSee('Logistic Regression')
            ->assertSee('Horizontal axis: measurement date and time')
            ->assertSee('View data table for Glucose over assessment dates')
            ->assertSee('2026-05-02')
            ->assertSee('2026-06-12')
            ->assertDontSee('At least two different measurement times');

        $this->get(route('dashboard', [
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]))
            ->assertOk()
            ->assertSee('At least two different measurement times in the selected range are needed to draw visual trends')
            ->assertSee('12 Jun 2026, 10:30:00 PM MYT')
            ->assertDontSee('2026-05-02')
            ->assertDontSee('117.0 mg/dL');
    }

    public function test_dashboard_only_shows_signed_in_users_assessments_and_results(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->createAssessment($user, '2026-06-12 14:30:00', 142);
        $this->createAssessment($otherUser, '2026-06-13 14:30:00', 199);

        $ownerRecord = $user->healthRecords()->firstOrFail();
        $otherUser->predictionResults()->create([
            'health_record_id' => $ownerRecord->id,
            'assessment_date' => '2026-06-13 14:30:00',
            'model_name' => 'random_forest',
            'model_version' => 'foreign-result',
            'predicted_outcome' => 1,
            'probability_of_outcome_1' => 0.99,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('142')
            ->assertSee('72.0%')
            ->assertDontSee('99.0%')
            ->assertDontSee('199')
            ->assertDontSee('foreign-result')
            ->assertDontSee('Random Forest');
    }

    public function test_two_different_measurement_times_on_the_same_date_show_a_trend(): void
    {
        $user = User::factory()->create();
        $this->createAssessment($user, '2026-06-12 10:00:00', 117);
        $this->createAssessment($user, '2026-06-12 14:30:00', 142);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Glucose over assessment dates')
            ->assertSee('06-12 18:00')
            ->assertSee('06-12 22:30')
            ->assertSee('2026-06-12 18:00')
            ->assertSee('2026-06-12 22:30')
            ->assertDontSee('At least two different measurement times');
    }

    public function test_one_measurement_time_shows_insufficient_data_message(): void
    {
        $user = User::factory()->create();
        $this->createAssessment($user, '2026-06-12 10:00:00', 117);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('At least two different measurement times in the selected range are needed to draw visual trends')
            ->assertDontSee('Glucose over assessment dates');
    }

    public function test_dashboard_filter_includes_the_full_malaysia_day_at_month_boundary(): void
    {
        $user = User::factory()->create();
        $this->createAssessment($user, '2026-06-29 15:59:59', 111);
        $this->createAssessment($user, '2026-06-29 16:00:00', 122);
        $this->createAssessment($user, '2026-06-30 15:59:59', 133);
        $this->createAssessment($user, '2026-06-30 16:00:00', 144);

        $this->actingAs($user)
            ->get(route('dashboard', [
                'start_date' => '2026-06-30',
                'end_date' => '2026-06-30',
            ]))
            ->assertOk()
            ->assertSee('>122</td>', false)
            ->assertSee('>133</td>', false)
            ->assertDontSee('>111</td>', false)
            ->assertDontSee('>144</td>', false);
    }
}
