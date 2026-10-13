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

        $response = $this->actingAs($admin)
            ->get(route('admin.model-evaluation'))
            ->assertOk()
            ->assertSee('Logistic Regression')
            ->assertSee('Random Forest')
            ->assertSee('MLP')
            ->assertSee('Majority-class baseline')
            ->assertSee('Majority-vote ensemble')
            ->assertSee('0.772 &plusmn; 0.019', false)
            ->assertSee('0.764 &plusmn; 0.011', false)
            ->assertSee('0.637 &plusmn; 0.022', false)
            ->assertSee('0.636 &plusmn; 0.024', false)
            ->assertSee('0.001', false)
            ->assertSee('highest mean accuracy in this experiment')
            ->assertSee('did not beat Logistic Regression on accuracy')
            ->assertSee('very small observed difference, not proof that the ensemble is superior')
            ->assertSee('MLP has the highest mean sensitivity among the candidate models.')
            ->assertSee('Reference baseline only')
            ->assertSee('0.000 sensitivity')
            ->assertSee('Metric leader')
            ->assertSee('Metric leader')
            ->assertSee('Each model has its own confusion matrix.')
            ->assertSee('held-out predictions across the five cross-validation folds')
            ->assertSee('not built by combining the metric leaders from different columns')
            ->assertSee('[[true negatives, false positives], [false negatives, true positives]]')
            ->assertSee('class 1 is the positive class')
            ->assertSee('Pima dataset')
            ->assertSee('768 rows')
            ->assertSee('5-fold stratified cross-validation')
            ->assertSee('random seed 42')
            ->assertSee('fold-locally')
            ->assertSee('No hyperparameter tuning was performed.')
            ->assertSee('does not combine model input features')
            ->assertSee('not clinical validation')
            ->assertSee('does not establish statistical significance')
            ->assertSee('vote fractions, which are not probabilities')
            ->assertSee('The proportion of all predictions that are correct.')
            ->assertSee('It can look high when one class is much more common')
            ->assertSee('The average of sensitivity and specificity')
            ->assertSee('Among predictions labelled positive')
            ->assertSee('How well scores rank positive cases above negative cases')
            ->assertSee('The three-model majority-vote ensemble achieved higher mean accuracy than the MLP alone, but lower mean accuracy than Logistic Regression. Therefore, under the experiment’s primary criterion of mean accuracy, Logistic Regression was the leading candidate. This conclusion applies to the models and evaluation method tested; it does not show that all possible ensembles perform worse.');

        self::assertSame(7, substr_count($response->getContent(), '<span class="leader">Metric leader</span>'));
        $content = $response->getContent();
        $noticePosition = strpos($content, 'The three-model majority-vote ensemble achieved higher mean accuracy');
        self::assertNotFalse($noticePosition);
        self::assertLessThan($noticePosition, strrpos($content, '</section>'));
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
            ->assertDontSee('0.772');

        $invalidPath = tempnam(sys_get_temp_dir(), 'model-evaluation-');
        $this->assertNotFalse($invalidPath);
        file_put_contents($invalidPath, '{invalid json');
        config(['model_evaluation.results_path' => $invalidPath]);

        try {
            $this->get(route('admin.model-evaluation'))
                ->assertOk()
                ->assertSee('Evaluation results unavailable')
                ->assertDontSee('0.772');

            file_put_contents($invalidPath, json_encode(['experiment' => []]));
            $this->get(route('admin.model-evaluation'))
                ->assertOk()
                ->assertSee('Evaluation results unavailable')
                ->assertDontSee('0.772');
        } finally {
            unlink($invalidPath);
        }
    }
}
