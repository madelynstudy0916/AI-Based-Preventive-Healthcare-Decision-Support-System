<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelEvaluationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_measured_candidate_results_selection_threshold_and_test_metrics(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.model-evaluation'))
            ->assertOk()
            ->assertSee('Logistic Regression')
            ->assertSee('Random Forest')
            ->assertSee('Positive-class F1')
            ->assertSee('Positive-class recall / sensitivity')
            ->assertSee('ROC-AUC')
            ->assertSee('Selected model:</strong> Logistic Regression', false)
            ->assertSee('Model version:</strong> 1.0.0', false)
            ->assertSee('0.693')
            ->assertSee('0.671')
            ->assertSee('0.291435')
            ->assertSee('0.658')
            ->assertSee('0.776')
            ->assertSee('0.824')
            ->assertSee('86')
            ->assertSee('39')
            ->assertSee('15')
            ->assertSee('52')
            ->assertSee('Pima Indians Diabetes dataset')
            ->assertSee('not medically validated')
            ->assertSee('Higher-estimated-likelihood alerts are enabled')
            ->assertDontSee('Majority-vote ensemble')
            ->assertDontSee('0.772');
    }

    public function test_regular_user_is_forbidden_from_model_evaluation(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']))
            ->get(route('admin.model-evaluation'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login_for_model_evaluation(): void
    {
        $this->get(route('admin.model-evaluation'))
            ->assertRedirect(route('login'));
    }

    public function test_page_reports_missing_or_invalid_results_without_example_values(): void
    {
        config(['model_evaluation.results_path' => base_path('tests/Fixtures/missing-model-selection.json')]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.model-evaluation'))
            ->assertOk()
            ->assertSee('Evaluation results unavailable')
            ->assertDontSee('0.693');

        $invalidPath = tempnam(sys_get_temp_dir(), 'model-selection-');
        $this->assertNotFalse($invalidPath);
        file_put_contents($invalidPath, '{invalid json');
        config(['model_evaluation.results_path' => $invalidPath]);

        try {
            $this->get(route('admin.model-evaluation'))
                ->assertOk()
                ->assertSee('Evaluation results unavailable')
                ->assertDontSee('0.693');
        } finally {
            unlink($invalidPath);
        }
    }
}
