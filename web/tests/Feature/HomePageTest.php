<?php

namespace Tests\Feature;

use App\Models\HealthRecord;
use App\Models\User;
use App\Services\CdcLifestyleAssessment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    private function record(User $user, string $measuredAt, array $values = []): HealthRecord
    {
        return $user->healthRecords()->create(array_merge([
            'assessment_date' => $measuredAt,
            'measured_at' => $measuredAt,
            'pregnancies' => 0,
            'glucose' => 117,
            'blood_pressure' => 72,
            'skin_thickness' => 20,
            'insulin' => 80,
            'bmi' => 27.5,
            'diabetes_pedigree_function' => 0.4,
            'age' => 35,
        ], $values));
    }

    public function test_home_welcomes_new_user_without_inventing_health_data(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create(['name' => 'CarePulse Member']);

        $response = $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('CarePulse Member')
            ->assertSee('No saved health records yet')
            ->assertSee('Start an assessment')
            ->assertDontSee('Your saved measurement')
            ->assertViewHas('recordCount', 0)
            ->assertSee('class="site-brand" href="'.route('home').'"', false);

        $this->preview('home-empty', $response->getContent());

        Http::assertNothingSent();
    }

    public function test_home_uses_latest_measured_record_and_only_signed_in_users_data(): void
    {
        $user = User::factory()->create(['food_pattern' => 'vegetarian', 'movement_interest' => 'walking']);
        $latest = $this->record($user, '2026-10-25 10:00:00', ['glucose' => 132.5]);
        $older = $this->record($user, '2026-10-10 10:00:00', ['glucose' => 109]);
        $other = $this->record(User::factory()->create(), '2026-10-26 10:00:00', ['glucose' => 199.9]);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('132.5')
            ->assertSee('27.5')
            ->assertSee('Vegetarian')
            ->assertSee('Walking')
            ->assertSee('25 Oct 2026, 6:00 PM')
            ->assertDontSee('199.9')
            ->assertDontSee('Health record #')
            ->assertViewHas('recordCount', 2)
            ->assertViewHas('latestRecord', fn (HealthRecord $record): bool => $record->is($latest))
            ->assertViewHas('recentRecords', fn ($records): bool => $records->modelKeys() === [$latest->id, $older->id]);
    }

    public function test_partial_record_keeps_missing_and_zero_measurements_explicit(): void
    {
        $user = User::factory()->create();
        $this->record($user, '2026-10-25 10:00:00', ['glucose' => null, 'bmi' => 0, 'blood_pressure' => 68]);

        $response = $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Not included in this record')
            ->assertSee('0.0')
            ->assertSee('68')
            ->assertSee('mm Hg');

        $this->assertSame(1, substr_count($response->getContent(), 'class="snapshot-missing"'));
    }

    public function test_home_limits_recent_history_but_counts_all_owned_records(): void
    {
        $user = User::factory()->create();
        $first = $this->record($user, '2026-10-01 10:00:00');
        $this->record($user, '2026-10-02 10:00:00');
        $this->record($user, '2026-10-03 10:00:00');
        $last = $this->record($user, '2026-10-04 10:00:00', ['measured_at' => null]);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertViewHas('recordCount', 4)
            ->assertViewHas('latestRecord', fn (HealthRecord $record): bool => $record->is($last))
            ->assertViewHas('recentRecords', fn ($records): bool => $records->count() === 3)
            ->assertDontSee('Health record #'.$first->id.'<', false);
    }

    public function test_home_escapes_user_supplied_name(): void
    {
        $user = User::factory()->create(['name' => '<script>alert("name")</script>']);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee($user->name)
            ->assertDontSee($user->name, false);
    }

    #[TestWith([['bmi' => 27.1234], 'BMI recorded'])]
    #[TestWith([['glucose' => 0], 'Glucose recorded'])]
    #[TestWith([['blood_pressure' => 0], 'Diastolic blood pressure recorded'])]
    #[TestWith([['skin_thickness' => 0], 'Skin thickness recorded'])]
    #[TestWith([['insulin' => 0], 'Insulin recorded'])]
    #[TestWith([['glucose' => 110, 'bmi' => 28, 'blood_pressure' => 72], 'Glucose, BMI and diastolic blood pressure recorded'])]
    #[TestWith([[], 'Health information saved'])]
    public function test_recent_row_describes_only_its_own_supported_measurements(array $values, string $title): void
    {
        $user = User::factory()->create();
        $this->record($user, '2026-11-19 10:00:00');
        $record = $this->record($user, '2026-11-20 10:00:00', [
            'glucose' => null, 'bmi' => null, 'blood_pressure' => null, 'skin_thickness' => null, 'insulin' => null,
            'age' => 0, 'pregnancies' => 0, ...$values,
        ]);

        $response = $this->actingAs($user)->get(route('home'))->assertOk();

        $this->assertSame($title, $response->viewData('recordSummaries')[$record->id]['title']);
        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $this->assertSame($title, (new \DOMXPath($dom))->query('//*[contains(concat(" ", normalize-space(@class), " "), " recent-record ")]//h3')->item(0)->textContent);
        $this->assertFalse($response->viewData('latestRecordSummary')['is_assessment']);
    }

    public function test_home_snapshot_and_dashboard_keep_assessment_values_separate_from_later_updates(): void
    {
        $user = User::factory()->create(['name' => 'CarePulse Member', 'food_pattern' => 'vegetarian', 'movement_interest' => 'walking']);
        $this->record($user, '2026-11-18 10:00:00');
        $this->record($user, '2026-11-19 10:00:00', ['glucose' => 111, 'bmi' => null, 'blood_pressure' => null, 'skin_thickness' => null, 'insulin' => null]);
        $record = $this->record($user, '2026-11-20 10:00:00', [
            'assessment_type' => 'cdc', 'glucose' => null, 'blood_pressure' => null, 'skin_thickness' => null, 'insulin' => null, 'bmi' => 28.9306,
        ]);
        $result = $user->predictionResults()->create([
            'health_record_id' => $record->id, 'assessment_date' => $record->assessment_date,
            'model_name' => CdcLifestyleAssessment::MODEL, 'model_version' => CdcLifestyleAssessment::VERSION,
            'input_snapshot' => ['height_cm' => 175, 'weight_kg' => 88.6],
            'feature_snapshot' => ['BMI' => 28.9306, 'ActivityMinutes' => 0, 'FruitFrequency' => 1, 'VegetableFrequency' => 2],
            'predicted_outcome' => 0, 'model_score' => 0.25, 'probability_of_outcome_1' => 0.25,
        ]);
        $user->healthMeasurements()->create(['measurement_type' => 'blood_pressure', 'value_primary' => 121, 'value_secondary' => 79,
            'unit' => 'mmHg', 'measured_at' => '2026-11-21 01:30:00']);
        $user->healthMeasurements()->create(['measurement_type' => 'weight', 'value_primary' => 89,
            'unit' => 'kg', 'measured_at' => '2026-11-22 01:30:00']);
        $original = $record->fresh()->getAttributes();

        $home = $this->actingAs($user)->get(route('home'))->assertOk()
            ->assertSee('Your latest assessment snapshot')->assertSee('Latest health record')
            ->assertSee('Not included in this record')->assertSee('28.9')->assertDontSee('28.9306')
            ->assertSee('Lifestyle assessment completed')->assertSee('Saved with this assessment: calculated BMI.')
            ->assertSee('Glucose recorded')->assertSee('Answer lifestyle questions to complete a new assessment.')
            ->assertDontSee('121 / 79')->assertDontSee('21 Nov 2026')->assertViewHas('recordCount', 3);
        $this->assertSame(2, substr_count($home->getContent(), 'class="snapshot-missing"'));
        $dashboard = $this->get(route('dashboard'))->assertOk()->assertDontSee('121 / 79')->assertSee('28.9')
            ->assertDontSee('21 Nov 2026, 9:30 am MYT')->assertDontSee('22 Nov 2026, 9:30 am MYT')
            ->assertSee(route('prediction.show', $result->id));
        $filtered = $this->get(route('dashboard', ['start_date' => '2026-11-19', 'end_date' => '2026-11-19']))
            ->assertOk()->assertSee('No assessments in this period')->assertDontSee('121 / 79')->assertSee('28.9')
            ->assertDontSee('21 Nov 2026, 9:30 am MYT')->assertSee('Filter assessment history only.');
        $this->assertDatabaseCount('health_measurements', 2);
        $this->assertSame($result->id, $filtered->viewData('latestCdcAssessment')->id);
        $this->assertSame($original, $record->fresh()->getAttributes());
        $this->preview('home-populated', $home->getContent());
        $this->preview('dashboard-separated', $dashboard->getContent());
        $this->preview('dashboard-filtered-separated', $filtered->getContent());
    }

    public function test_foreign_results_do_not_turn_an_owned_information_row_into_an_assessment(): void
    {
        $user = User::factory()->create();
        $record = $this->record($user, '2026-11-20 10:00:00', ['glucose' => null, 'blood_pressure' => null, 'skin_thickness' => null, 'insulin' => null]);
        User::factory()->create()->predictionResults()->create([
            'health_record_id' => $record->id, 'assessment_date' => $record->assessment_date,
            'model_name' => CdcLifestyleAssessment::MODEL, 'model_version' => CdcLifestyleAssessment::VERSION,
            'predicted_outcome' => 0, 'probability_of_outcome_1' => 0.25,
            'input_snapshot' => ['height_cm' => 175, 'weight_kg' => 88.6],
        ]);

        $this->actingAs($user)->get(route('home'))->assertOk()->assertSee('BMI recorded')
            ->assertSee('Your latest health record snapshot')->assertDontSee('Lifestyle assessment completed')->assertDontSee('Calculated from height');
    }

    public function test_assessment_record_remains_identified_when_its_result_is_unavailable(): void
    {
        $user = User::factory()->create();
        $this->record($user, '2026-11-20 10:00:00', [
            'assessment_type' => 'cdc', 'bmi' => 28.1234, 'glucose' => null, 'blood_pressure' => null, 'skin_thickness' => null, 'insulin' => null,
        ]);

        $this->actingAs($user)->get(route('home'))->assertOk()->assertSee('Health assessment saved')
            ->assertSee('Your latest assessment snapshot')->assertSee('28.1')->assertDontSee('Health record #');
    }

    private function preview(string $name, string $html): void
    {
        if ($directory = getenv('HOME_DASHBOARD_FIXTURES')) {
            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
            file_put_contents($directory.'/'.$name.'.html', $html);
        }
    }
}
