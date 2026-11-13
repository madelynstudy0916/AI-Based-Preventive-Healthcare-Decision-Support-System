<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CdcLifestylePredictionService
{
    public function __construct(private readonly CdcLifestyleAssessment $assessment) {}

    public function encode(array $answers): array
    {
        $encoded = $this->request('/encode/cdc/lifestyle', ['schema_version' => CdcLifestyleAssessment::SCHEMA, 'answers' => $answers]);
        if (($encoded['schema_version'] ?? null) !== CdcLifestyleAssessment::SCHEMA
            || ($encoded['encoder_version'] ?? null) !== CdcLifestyleAssessment::ENCODER
            || ($encoded['encoder_signature'] ?? null) !== CdcLifestyleAssessment::ENCODER_SIGNATURE || ! $this->hash($encoded['encoding_hash'] ?? null)
            || ! is_array($encoded['answers'] ?? null) || ! $this->finite($encoded['bmi'] ?? null)) {
            throw new RuntimeException('The calculation service returned an incompatible questionnaire encoding. No assessment was saved.');
        }
        $normalized = $this->assessment->validate($encoded['answers']);
        $features = $this->features($encoded['features'] ?? null);
        foreach ($this->assessment->sharedFeatures($answers) as $name => $value) {
            if ($features[$name] !== $value) {
                throw new RuntimeException('The calculation service returned incompatible shared indicators. No assessment was saved.');
            }
        }
        $expectedBmi = (float) $answers['weight_kg'] / (((float) $answers['height_cm'] / 100) ** 2);
        if ($normalized != $answers || abs($expectedBmi - $encoded['bmi']) > 1e-9
            || $this->assessment->sharedFeatures($normalized) !== $this->assessment->sharedFeatures($answers)
            || ($normalized['diagnosed'] ?? null) !== ($answers['diagnosed'] ?? null)) {
            throw new RuntimeException('The calculation service changed the reviewed shared answers. No assessment was saved.');
        }

        return [...$encoded, 'answers' => $normalized, 'features' => $features];
    }

    private function sameNumericFeatures(array $returned, array $reviewed): bool
    {
        if (array_keys($returned) !== array_keys($reviewed)) {
            return false;
        }

        foreach ($returned as $name => $value) {
            $expected = $reviewed[$name];

            if (! is_numeric($value) || ! is_numeric($expected)) {
                return false;
            }

            $actualNumber = (float) $value;
            $expectedNumber = (float) $expected;

            if (! is_finite($actualNumber) || ! is_finite($expectedNumber)) {
                return false;
            }

            if ($actualNumber !== $expectedNumber) {
                return false;
            }
        }

        return true;
    }

    public function predict(array $draft): array
    {
        $result = $this->request('/predict/cdc/lifestyle', ['schema_version' => CdcLifestyleAssessment::SCHEMA,
            'answers' => $draft['inputs'], 'expected_encoding_hash' => $draft['encoding_hash']]);
        $features = $this->features($result['feature_values'] ?? null);
        if (($result['model_family'] ?? null) !== CdcLifestyleAssessment::MODEL || ($result['model_version'] ?? null) !== CdcLifestyleAssessment::VERSION
            || ($result['artifact_id'] ?? null) !== CdcLifestyleAssessment::ARTIFACT || ($result['dataset'] ?? null) !== CdcLifestyleAssessment::DATASET
            || ($result['dataset_identifier'] ?? null) !== CdcLifestyleAssessment::DATASET_IDENTIFIER
            || ($result['features'] ?? null) !== CdcLifestyleAssessment::FEATURES || ($result['feature_configuration'] ?? null) !== 'detailed_lifestyle_10'
            || ($result['schema_version'] ?? null) !== CdcLifestyleAssessment::SCHEMA || ($result['encoder_version'] ?? null) !== CdcLifestyleAssessment::ENCODER
            || ($result['encoder_signature'] ?? null) !== $draft['encoder_signature'] || ($result['encoding_hash'] ?? null) !== $draft['encoding_hash']
            || ! $this->sameNumericFeatures($features, $draft['features']) || ! $this->finite($result['score'] ?? null) || $result['score'] < 0 || $result['score'] > 1
            || ($result['threshold'] ?? null) !== CdcLifestyleAssessment::THRESHOLD
            || ! in_array($result['predicted_outcome'] ?? null, [0, 1], true)
            || $result['predicted_outcome'] !== (int) ($result['score'] >= CdcLifestyleAssessment::THRESHOLD)
            || ($result['explanation']['method'] ?? null) !== 'not_available' || isset($result['explanation']['contributions'])
            || ($result['calibration_status'] ?? null) !== 'uncalibrated_classification_score') {
            throw new RuntimeException('The assessment service returned an incompatible detailed-model result. No assessment was saved.');
        }

        return [...$result, 'feature_values' => $features];
    }

    private function request(string $endpoint, array $payload): array
    {
        $baseUrl = rtrim((string) config('services.ml_api.url'), '/');
        $url = parse_url($baseUrl);
        if (! is_array($url) || ! in_array($url['host'] ?? '', ['127.0.0.1', 'localhost', '[::1]'], true)
            || ($url['scheme'] ?? '') !== 'http' || isset($url['user']) || isset($url['query']) || isset($url['fragment'])) {
            throw new RuntimeException('The assessment service must use a local loopback HTTP address. No assessment was saved.');
        }
        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(20)->withOptions(['allow_redirects' => false])->post($baseUrl.$endpoint, $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('The local assessment service is unavailable. Your answers are retained for retry; no assessment was saved.');
        }
        if ($response->status() === 422) {
            $errors = $response->json('errors');
            if (is_array($errors) && $errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }
        if ($response->status() === 409) {
            throw new RuntimeException('The reviewed calculation has changed. Return to the questionnaire and review your answers again. No assessment was saved.');
        }
        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException('The approved detailed model or calculation service is unavailable. Your answers are retained; no assessment was saved.');
        }

        return $response->json();
    }

    private function features(mixed $features): array
    {
        if (! is_array($features) || count($features) !== 10 || array_diff(array_keys($features), CdcLifestyleAssessment::FEATURES) !== []) {
            throw new RuntimeException('The service returned an invalid feature schema. No assessment was saved.');
        }
        $ranges = ['HighBP' => [0, 1], 'HighChol' => [0, 1], 'BMI' => [12, 98], 'Smoker' => [0, 1], 'ActivityMinutes' => [0, 99999],
            'FruitFrequency' => [0, 16], 'VegetableFrequency' => [0, 23], 'GenHlth' => [1, 5], 'Sex' => [0, 1], 'Age' => [1, 13]];
        $ordered = [];
        foreach (CdcLifestyleAssessment::FEATURES as $name) {
            $value = $features[$name] ?? null;
            if (! $this->finite($value) || $value < $ranges[$name][0] || $value > $ranges[$name][1]
                || (! in_array($name, ['FruitFrequency', 'VegetableFrequency'], true) && $value != floor($value))) {
                throw new RuntimeException('The service returned unsupported feature values. No assessment was saved.');
            }
            $ordered[$name] = in_array($name, ['FruitFrequency', 'VegetableFrequency'], true) ? (float) $value : (int) $value;
        }

        return $ordered;
    }

    private function finite(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value);
    }

    private function hash(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }
}
