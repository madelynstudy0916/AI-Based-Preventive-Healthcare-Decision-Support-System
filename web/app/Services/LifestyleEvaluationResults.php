<?php

namespace App\Services;

use JsonException;

class LifestyleEvaluationResults
{
    private const FEATURES = [
        'binary' => ['HighBP', 'HighChol', 'BMI', 'Smoker', 'PhysActivity', 'Fruits', 'Veggies', 'GenHlth', 'Sex', 'Age'],
        'detailed' => ['HighBP', 'HighChol', 'BMI', 'Smoker', 'ActivityMinutes', 'FruitFrequency', 'VegetableFrequency', 'GenHlth', 'Sex', 'Age'],
    ];

    private const METRICS = ['accuracy', 'precision', 'recall_sensitivity', 'specificity', 'f1', 'roc_auc', 'average_precision', 'brier_score'];

    public function results(): ?array
    {
        $path = config('cdc_evaluation.lifestyle_results_path');
        if (! is_string($path) || ! is_file($path) || filesize($path) > 2_000_000) {
            return null;
        }
        try {
            $results = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (! $this->valid($results)) {
            return null;
        }
        $audit = dirname($path).DIRECTORY_SEPARATOR.'reconstruction_audit.json';
        if (! is_file($audit) || hash_file('sha256', $audit) !== $results['reconstruction_audit_sha256']) {
            return null;
        }
        try {
            $reconstruction = json_decode(file_get_contents($audit), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (($reconstruction['cohort_sha256'] ?? null) !== $results['cohort_sha256']
            || ($reconstruction['eligible_records'] ?? null) !== $results['eligible_records']
            || ($reconstruction['class_counts'] ?? null) !== $results['class_counts']
            || ($reconstruction['target_verification']['verified'] ?? null) !== true
            || ($reconstruction['target_verification']['label_mismatches'] ?? null) !== 0) {
            return null;
        }

        return $results;
    }

    private function valid(mixed $results): bool
    {
        if (! is_array($results) || ($results['schema_version'] ?? null) !== 1
            || ($results['experiment_id'] ?? null) !== 'cdc_lifestyle_comparison'
            || ($results['version'] ?? null) !== 'brfss2015-lifestyle-v1.0.0'
            || ($results['target_definition'] ?? null) !== '1 = self-reported diabetes (DIABETE3=1); 0 = no diabetes, prediabetes/borderline, or pregnancy-only diabetes (DIABETE3=2,3,4). Unknown/refused/missing excluded.'
            || ! is_string($results['dataset'] ?? null) || ! is_string($results['interpretation'] ?? null)
            || ! is_string($results['split_method'] ?? null) || ! is_string($results['calibration_findings'] ?? null)
            || ! is_int($results['eligible_records'] ?? null) || $results['eligible_records'] < 1
            || ! $this->classCounts($results['class_counts'] ?? null, $results['eligible_records'])
            || ($results['shared_features'] ?? null) !== ['HighBP', 'HighChol', 'BMI', 'Smoker', 'GenHlth', 'Sex', 'Age']
            || ($results['representations'] ?? null) !== self::FEATURES
            || ! is_array($results['models'] ?? null) || count($results['models']) !== 4
            || ! is_array($results['limitations'] ?? null) || $results['limitations'] === []) {
            return false;
        }
        foreach ($results['limitations'] as $limitation) {
            if (! is_string($limitation)) {
                return false;
            }
        }
        foreach (['cohort_sha256', 'reconstruction_audit_sha256', 'split_manifest_sha256', 'heldout_predictions_sha256'] as $field) {
            if (! is_string($results[$field] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $results[$field]) !== 1) {
                return false;
            }
        }
        $total = 0;
        foreach (['train', 'validation', 'test'] as $name) {
            $partition = $results['partitions'][$name] ?? [];
            if (! is_int($partition['rows'] ?? null) || $partition['rows'] < 1 || ! $this->classCounts($partition['class_counts'] ?? null, $partition['rows'])) {
                return false;
            }
            $total += $partition['rows'];
        }
        if ($total !== $results['eligible_records']) {
            return false;
        }
        foreach (['logistic_regression', 'random_forest'] as $algorithm) {
            foreach (self::FEATURES as $representation => $features) {
                $model = $results['models'][$algorithm.'_'.$representation] ?? [];
                if (($model['features'] ?? null) !== $features || ($model['feature_count'] ?? null) !== 10
                    || ($model['algorithm'] ?? null) !== $algorithm || ($model['representation'] ?? null) !== $representation
                    || ! $this->probability($model['threshold'] ?? null)) {
                    return false;
                }
                foreach (['train', 'validation', 'test'] as $partition) {
                    $metrics = $model['metrics'][$partition] ?? [];
                    foreach (self::METRICS as $metric) {
                        if (! $this->probability($metrics[$metric] ?? null)) {
                            return false;
                        }
                    }
                    if (! $this->number($metrics['log_loss'] ?? null) || $metrics['log_loss'] < 0
                        || ! $this->matrix($metrics['confusion_matrix'] ?? null, $results['partitions'][$partition]['rows'])) {
                        return false;
                    }
                }
                if (! $this->calibration($model['chart_data']['calibration'] ?? null, $results['partitions']['test']['rows'])) {
                    return false;
                }
            }
            $comparison = $results['paired_comparisons'][$algorithm] ?? [];
            if (($comparison['confidence'] ?? null) !== 0.95 || ! is_int($comparison['valid_repetitions'] ?? null) || $comparison['valid_repetitions'] < 100) {
                return false;
            }
            foreach (['roc_auc', 'average_precision', 'brier_score', 'f1'] as $metric) {
                $interval = $comparison['metrics'][$metric] ?? [];
                foreach (['difference', 'lower', 'upper'] as $field) {
                    if (! $this->number($interval[$field] ?? null) || abs($interval[$field]) > 1) {
                        return false;
                    }
                }
                if ($interval['lower'] > $interval['upper']) {
                    return false;
                }
            }
        }

        return true;
    }

    private function classCounts(mixed $counts, int $rows): bool
    {
        return is_array($counts) && is_int($counts[0] ?? null) && is_int($counts[1] ?? null)
            && $counts[0] > 0 && $counts[1] > 0 && $rows === $counts[0] + $counts[1];
    }

    private function matrix(mixed $matrix, int $rows): bool
    {
        if (! is_array($matrix) || count($matrix) !== 2) {
            return false;
        }
        $total = 0;
        foreach ($matrix as $row) {
            if (! is_array($row) || count($row) !== 2) {
                return false;
            }
            foreach ($row as $count) {
                if (! is_int($count) || $count < 0) {
                    return false;
                }
                $total += $count;
            }
        }

        return $total === $rows;
    }

    private function calibration(mixed $curve, int $rows): bool
    {
        if (! is_array($curve) || ! is_array($curve['count'] ?? null) || count($curve['count']) < 1 || count($curve['count']) > 20
            || ! is_array($curve['mean_predicted_probability'] ?? null) || ! is_array($curve['observed_positive_fraction'] ?? null)
            || count($curve['count']) !== count($curve['mean_predicted_probability']) || count($curve['count']) !== count($curve['observed_positive_fraction'])) {
            return false;
        }
        foreach ($curve['count'] as $index => $count) {
            if (! is_int($count) || $count < 1 || ! $this->probability($curve['mean_predicted_probability'][$index]) || ! $this->probability($curve['observed_positive_fraction'][$index])) {
                return false;
            }
        }

        return array_sum($curve['count']) === $rows;
    }

    private function probability(mixed $value): bool
    {
        return $this->number($value) && $value >= 0 && $value <= 1;
    }

    private function number(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value);
    }
}
