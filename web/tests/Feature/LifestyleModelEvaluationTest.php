<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsesFreshInMemoryDatabase;
use Tests\TestCase;

class LifestyleModelEvaluationTest extends TestCase
{
    use UsesFreshInMemoryDatabase;

    public function test_admin_views_genuine_saved_lifestyle_results_alongside_the_original_four_models(): void
    {
        Http::preventStrayRequests();
        $results = $this->savedResults();
        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('research.model-evaluation'));
        $response->assertOk()->assertSee('Lifestyle Feature Representation Experiment')
            ->assertSee('brfss2015-lifestyle-v1.0.0')->assertSee('295,016')
            ->assertSee('Class 0 · includes prediabetes')->assertSee('Class 1 · reported diabetes')
            ->assertSee('Logistic Regression — binary')->assertSee('Random Forest — detailed')
            ->assertSee('Logistic Regression — 21 features')->assertSee('Random Forest — 10 features')
            ->assertSee('Calibration values and bin counts')->assertSee('Paired differences and uncertainty')
            ->assertSee('Saved held-out calibration bins')->assertSee('not deployed models')
            ->assertSee(number_format($results['models']['random_forest_detailed']['metrics']['test']['average_precision'], 4))
            ->assertSee('algorithm-dependent')->assertSee('sensitivity is lower');
        Http::assertNothingSent();
        $this->assertDatabaseCount('health_records', 0);
        $this->assertDatabaseCount('prediction_results', 0);
    }

    public function test_new_section_remains_admin_only_and_requires_verification(): void
    {
        $this->get(route('research.model-evaluation'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => 'user']))->get(route('research.model-evaluation'))->assertForbidden();
        $this->actingAs(User::factory()->unverified()->create(['role' => 'admin']))->get(route('research.model-evaluation'))->assertRedirect(route('verification.notice'));
    }

    public function test_missing_lifestyle_results_preserve_the_existing_evaluation(): void
    {
        config(['cdc_evaluation.lifestyle_results_path' => base_path('tests/Fixtures/absent-lifestyle.json')]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('research.model-evaluation'))
            ->assertOk()->assertSee('Lifestyle experiment results unavailable')
            ->assertSee('Logistic Regression — 21 features')->assertSee('Random Forest — 10 features');
    }

    public function test_invalid_target_features_calibration_and_cohort_integrity_are_not_displayed(): void
    {
        $original = $this->savedResults();
        $auditPath = dirname(config('cdc_evaluation.lifestyle_results_path')).'/reconstruction_audit.json';
        $directory = sys_get_temp_dir().'/carepulse-lifestyle-'.bin2hex(random_bytes(8));
        mkdir($directory);
        copy($auditPath, $directory.'/reconstruction_audit.json');
        config(['cdc_evaluation.lifestyle_results_path' => $directory.'/results.json']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $mutations = [
            static function (array &$data): void {
                $data['target_definition'] = 'Prediabetes or diabetes positive';
            },
            static function (array &$data): void {
                $data['models']['random_forest_detailed']['features'][0] = 'Income';
            },
            static function (array &$data): void {
                $data['models']['random_forest_detailed']['chart_data']['calibration']['count'][0] = 0;
            },
            static function (array &$data): void {
                $data['eligible_records']++;
            },
            static function (array &$data): void {
                $data['cohort_sha256'] = str_repeat('a', 64);
            },
        ];
        try {
            foreach ($mutations as $mutate) {
                $data = $original;
                $mutate($data);
                file_put_contents($directory.'/results.json', json_encode($data, JSON_THROW_ON_ERROR));
                $this->get(route('research.model-evaluation'))->assertOk()
                    ->assertSee('Lifestyle experiment results unavailable')->assertDontSee('Matched eligible respondents');
            }
            file_put_contents($directory.'/results.json', '{invalid json');
            $this->get(route('research.model-evaluation'))->assertOk()->assertSee('Lifestyle experiment results unavailable');
        } finally {
            unlink($directory.'/results.json');
            unlink($directory.'/reconstruction_audit.json');
            rmdir($directory);
        }
    }

    private function savedResults(): array
    {
        $path = config('cdc_evaluation.lifestyle_results_path');
        if (! is_string($path) || ! is_file($path)) {
            $this->markTestSkipped('Run the separate lifestyle experiment to produce genuine results.');
        }

        return json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }
}
