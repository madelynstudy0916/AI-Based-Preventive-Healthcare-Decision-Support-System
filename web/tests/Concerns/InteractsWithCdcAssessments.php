<?php

namespace Tests\Concerns;

use App\Services\CdcAssessment;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

trait InteractsWithCdcAssessments
{
    protected function cdcInputs(array $overrides = []): array
    {
        return array_replace([
            'diagnosed' => 'no',
            'Sex' => 0, 'age_years' => 35, 'height_cm' => 170, 'weight_kg' => 72.25,
            'HighBP' => 1, 'HighChol' => 0, 'Smoker' => 1,
            'PhysActivity' => 1, 'Fruits' => 1, 'Veggies' => 0, 'GenHlth' => 3,
        ], $overrides);
    }

    /** An explicitly fabricated HTTP test fixture, never a clinical or research result. */
    protected function cdcResponse(float $score = 0.73, array $inputs = []): array
    {
        $features = app(CdcAssessment::class)->validate($this->cdcInputs($inputs))['features'];
        $logOdds = log($score / (1 - $score));

        return [
            'model_family' => CdcAssessment::MODEL, 'model_version' => CdcAssessment::VERSION,
            'dataset' => CdcAssessment::DATASET, 'dataset_identifier' => 'sha256:'.str_repeat('a', 64),
            'artifact_id' => str_repeat('b', 64), 'features' => CdcAssessment::FEATURES,
            'feature_configuration' => 'simplified_10',
            'score' => $score, 'threshold' => 0.5435921636671758, 'predicted_outcome' => (int) ($score >= 0.5435921636671758),
            'explanation' => [
                'method' => 'standardised_linear_log_odds', 'intercept' => $logOdds, 'log_odds' => $logOdds,
                'contributions' => array_map(fn ($feature) => ['feature' => $feature, 'input' => $features[$feature], 'value' => 0.0], CdcAssessment::FEATURES),
            ],
        ];
    }

    protected function fakeCdc(float $score = 0.73, array $inputs = []): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:5001/predict/cdc' => Http::response($this->cdcResponse($score, $inputs))]);
    }

    protected function reviewCdc(array $overrides = []): string
    {
        $this->post(route('prediction.review'), $this->cdcInputs($overrides))->assertOk();

        return session('cdc_assessment.token');
    }

    protected function submitCdc(array $overrides = []): TestResponse
    {
        $token = $this->reviewCdc($overrides);

        return $this->post(route('prediction.store'), ['assessment_token' => $token, 'confirmed' => 1]);
    }

    protected function previewCdc(string $name, TestResponse $response): void
    {
        if (getenv('CAREPULSE_UI_PREVIEW') !== '1') {
            return;
        }
        $directory = storage_path('framework/testing/cdc-ui');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $html = str_replace('http://127.0.0.1:8000', 'http://127.0.0.1:8765', $response->getContent());
        $html = preg_replace('/(<body[^>]*>)/', '$1<p style="padding:1rem;background:#fff4d8;color:#20302e">UI TEST FIXTURE — synthetic test data, not a real user assessment.</p>', $html, 1);
        file_put_contents($directory.'/'.$name.'.html', $html);
    }
}
