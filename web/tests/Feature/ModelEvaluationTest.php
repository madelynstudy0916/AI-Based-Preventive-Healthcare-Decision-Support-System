<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelEvaluationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'model_evaluation.results_path' => base_path('tests/Fixtures/model_comparison.json'),
        ]);
    }

    public function test_admin_can_view_metrics_leaders_confusion_matrices_and_methodology(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.model-evaluation'))
            ->assertOk()
            ->assertSee('Logistic Regression')
            ->assertSee('Random Forest')
            ->assertSee('MLP')
            ->assertSee('Majority-class baseline')
            ->assertSee('Majority-vote ensemble')
            ->assertSee('0.810 &plusmn; 0.010', false)
            ->assertSeeInOrder(['0.840 &plusmn; 0.010', 'Metric leader'], false)
            ->assertSee('Metric leader')
            ->assertSee('[[true_negative, false_positive], [false_negative, true_positive]]')
            ->assertSee('Pima dataset')
            ->assertSee('768 rows')
            ->assertSee('5-fold stratified cross-validation')
            ->assertSee('random seed 42')
            ->assertSee('fold-locally')
            ->assertSee('No hyperparameter tuning was performed.')
            ->assertSee('does not combine model input features')
            ->assertSee('not clinical validation')
            ->assertSee('does not establish statistical significance')
            ->assertSee('vote fractions, which are not probabilities');
    }

    public function test_regular_user_is_forbidden_from_model_evaluation(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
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
        config(['model_evaluation.results_path' => base_path('tests/Fixtures/missing-model-comparison.json')]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.model-evaluation'))
            ->assertOk()
            ->assertSee('Evaluation results unavailable')
            ->assertDontSee('0.810');

        $invalidPath = tempnam(sys_get_temp_dir(), 'model-evaluation-');
        $this->assertNotFalse($invalidPath);
        file_put_contents($invalidPath, '{invalid json');
        config(['model_evaluation.results_path' => $invalidPath]);

        try {
            $this->get(route('admin.model-evaluation'))
                ->assertOk()
                ->assertSee('Evaluation results unavailable')
                ->assertDontSee('0.810');

            file_put_contents($invalidPath, json_encode(['experiment' => []]));
            $this->get(route('admin.model-evaluation'))
                ->assertOk()
                ->assertSee('Evaluation results unavailable')
                ->assertDontSee('0.810');
        } finally {
            unlink($invalidPath);
        }
    }
}
