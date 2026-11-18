<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CdcModelEvaluationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_load_actual_cdc_experiment_results(): void
    {
        $resultsPath = config('cdc_evaluation.results_path');
        if (! is_string($resultsPath) || ! is_file($resultsPath)) {
            $this->markTestSkipped('Run the CDC experiment to generate actual evaluation results.');
        }

        $results = json_decode(file_get_contents($resultsPath), true, 512, JSON_THROW_ON_ERROR);
        $metric = $results['models']['logistic_regression_full']['test_metrics']['roc_auc'];

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('research.model-evaluation'))
            ->assertOk()
            ->assertSee('CDC Diabetes Model Evaluation')
            ->assertSee('253,680')
            ->assertSee('Logistic Regression')
            ->assertSee('Random Forest')
            ->assertSee(number_format($metric, 3))
            ->assertSee('US BRFSS')
            ->assertSee('not a time-defined prediction')
            ->assertSee('No production or clinical model is recommended');
    }

    public function test_regular_user_is_forbidden_from_cdc_evaluation(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']))
            ->get(route('research.model-evaluation'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login_for_cdc_evaluation(): void
    {
        $this->get(route('research.model-evaluation'))
            ->assertRedirect(route('login'));
    }

    public function test_unverified_admin_is_redirected_before_viewing_cdc_evaluation(): void
    {
        $this->actingAs(User::factory()->unverified()->create(['role' => 'admin']))
            ->get(route('research.model-evaluation'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_admin_reports_available_dataset_when_evaluation_results_are_missing(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        // The header-only fixture mirrors the verified audit schema; the page's status checks file availability only.
        config([
            'cdc_evaluation.dataset_path' => base_path('tests/Fixtures/cdc-dataset-availability.csv'),
            'cdc_evaluation.results_path' => base_path('tests/Fixtures/missing-cdc-evaluation.json'),
        ]);

        $this->actingAs($admin)
            ->get(route('research.model-evaluation'))
            ->assertOk()
            ->assertSee('Evaluation results unavailable')
            ->assertSee('Dataset loaded')
            ->assertSee('evaluation results have not been generated')
            ->assertDontSee('0.875');
    }

    public function test_admin_sees_empty_state_when_evaluation_json_is_invalid(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $invalidPath = tempnam(sys_get_temp_dir(), 'cdc-evaluation-');
        $this->assertNotFalse($invalidPath);
        file_put_contents($invalidPath, '{"schema_version":1}');
        config(['cdc_evaluation.results_path' => $invalidPath]);

        try {
            $this->actingAs($admin)
                ->get(route('research.model-evaluation'))
                ->assertOk()
                ->assertSee('Evaluation results unavailable')
                ->assertDontSee('0.875');
        } finally {
            unlink($invalidPath);
        }
    }

    public function test_admin_sees_empty_state_when_evaluation_schema_is_incomplete(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $invalidPath = tempnam(sys_get_temp_dir(), 'cdc-evaluation-');
        $this->assertNotFalse($invalidPath);
        file_put_contents($invalidPath, '{}');
        config(['cdc_evaluation.results_path' => $invalidPath]);

        try {
            $this->actingAs($admin)
                ->get(route('research.model-evaluation'))
                ->assertOk()
                ->assertSee('Evaluation results unavailable')
                ->assertDontSee('0.875');
        } finally {
            unlink($invalidPath);
        }
    }

    public function test_admin_sees_dataset_not_loaded_when_raw_csv_is_missing(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        config(['cdc_evaluation.dataset_path' => base_path('tests/Fixtures/missing-cdc.csv')]);
        config([
            'cdc_evaluation.results_path' => base_path('tests/Fixtures/missing-cdc-evaluation.json'),
        ]);

        $this->actingAs($admin)
            ->get(route('research.model-evaluation'))
            ->assertOk()
            ->assertSee('Dataset not loaded')
            ->assertSee('No dataset or genuine evaluation results are available')
            ->assertDontSee('evaluation results have not been generated');
    }
}
