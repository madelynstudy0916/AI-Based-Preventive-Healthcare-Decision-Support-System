<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CdcPredictionService
{
    public function predict(array $features): array
    {
        $baseUrl = rtrim((string) config('services.ml_api.url'), '/');
        $url = parse_url($baseUrl);
        if (! is_array($url) || ! in_array($url['host'] ?? '', ['127.0.0.1', 'localhost', '[::1]'], true)
            || ($url['scheme'] ?? '') !== 'http' || isset($url['user']) || isset($url['query']) || isset($url['fragment'])) {
            throw new RuntimeException('The assessment service must use a local loopback HTTP address. Ask the project administrator to check its setup.');
        }
        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(15)
                ->withOptions(['allow_redirects' => false])->post($baseUrl.'/predict/cdc', $features);
        } catch (ConnectionException) {
            throw new RuntimeException('The Python assessment service is unavailable. Your answers are retained for retry; no assessment was saved.');
        }
        if ($response->status() === 503) {
            throw new RuntimeException('The saved CDC model is unavailable. The project administrator must export the fitted CDC pipeline and restart Python. No assessment was saved.');
        }
        if (! $response->successful()) {
            throw new RuntimeException('The assessment service could not process this questionnaire. No assessment was saved. Please try again later.');
        }
        $result = $response->json();
        if (! is_array($result) || ($result['model_family'] ?? null) !== CdcAssessment::MODEL
            || ($result['model_version'] ?? null) !== CdcAssessment::VERSION
            || ($result['dataset'] ?? null) !== CdcAssessment::DATASET
            || ($result['features'] ?? null) !== CdcAssessment::FEATURES
            || ($result['feature_configuration'] ?? null) !== 'simplified_10'
            || ! is_string($result['artifact_id'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $result['artifact_id'])
            || ! is_string($result['dataset_identifier'] ?? null) || ! preg_match('/^sha256:[a-f0-9]{64}$/D', $result['dataset_identifier'])
            || ! $this->isScore($result['score'] ?? null) || ! $this->isScore($result['threshold'] ?? null)
            || $result['threshold'] <= 0 || $result['threshold'] >= 1
            || ! in_array($result['predicted_outcome'] ?? null, [0, 1], true)
            || $result['predicted_outcome'] !== (int) ($result['score'] >= $result['threshold'])) {
            throw new RuntimeException('The assessment service returned an incompatible or invalid CDC result. No assessment was saved.');
        }
        $this->validateExplanation($result['explanation'] ?? null, $features, $result['score']);

        return $result;
    }

    private function validateExplanation(mixed $explanation, array $features, float $score): void
    {
        $invalid = 'The assessment service returned an invalid model explanation. No assessment was saved.';
        if (! is_array($explanation) || ($explanation['method'] ?? null) !== 'standardised_linear_log_odds'
            || ! $this->isFinite($explanation['intercept'] ?? null) || ! $this->isFinite($explanation['log_odds'] ?? null)
            || ! is_array($explanation['contributions'] ?? null) || count($explanation['contributions']) !== count(CdcAssessment::FEATURES)) {
            throw new RuntimeException($invalid);
        }
        $total = $explanation['intercept'];
        foreach (CdcAssessment::FEATURES as $index => $feature) {
            $item = $explanation['contributions'][$index] ?? null;
            if (! is_array($item) || ($item['feature'] ?? null) !== $feature || ($item['input'] ?? null) !== $features[$feature]
                || ! $this->isFinite($item['value'] ?? null)) {
                throw new RuntimeException($invalid);
            }
            $total += $item['value'];
        }
        $logOdds = (float) $explanation['log_odds'];
        $reconstructedScore = $logOdds >= 0 ? 1 / (1 + exp(-$logOdds)) : exp($logOdds) / (1 + exp($logOdds));
        if (abs($total - $logOdds) > 1e-8 || abs($reconstructedScore - $score) > 1e-8) {
            throw new RuntimeException($invalid);
        }
    }

    private function isFinite(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value);
    }

    private function isScore(mixed $value): bool
    {
        return $this->isFinite($value) && $value >= 0 && $value <= 1;
    }
}
