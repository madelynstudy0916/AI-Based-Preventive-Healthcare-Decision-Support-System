<?php

namespace App\Services;

use JsonException;

class CdcEvaluationResults
{
    private const MODEL_KEYS = [
        'logistic_regression_full',
        'random_forest_full',
        'logistic_regression_simplified',
        'random_forest_simplified',
    ];

    private const PROBABILITY_METRICS = [
        'accuracy',
        'precision',
        'recall_sensitivity',
        'specificity',
        'f1',
        'roc_auc',
        'precision_recall_auc',
        'brier_score',
    ];

    public function results(): ?array
    {
        $path = config('cdc_evaluation.results_path');
        $contents = is_string($path) && is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            return null;
        }

        try {
            $results = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! $this->hasExpectedShape($results)) {
            return null;
        }

        $audit = $this->audit();

        return $audit !== null && $audit['sha256'] !== $results['dataset']['sha256']
            ? null
            : $results;
    }

    public function audit(): ?array
    {
        $path = config('cdc_evaluation.audit_path');
        $contents = is_string($path) && is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            return null;
        }

        try {
            $audit = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($audit)
            && ($audit['schema_version'] ?? null) === 1
            && ($audit['dataset'] ?? null) === 'diabetes_binary_health_indicators_BRFSS2015.csv'
            && ($audit['feature_count'] ?? null) === 21
            && is_int($audit['record_count'] ?? null)
            && is_string($audit['sha256'] ?? null)
            && is_string($audit['source'] ?? null)
            && is_string($audit['underlying_source'] ?? null)
            && is_array($audit['columns'] ?? null)
            && count($audit['columns']) === 22
            && is_array($audit['missing_values'] ?? null)
            && is_array($audit['duplicates'] ?? null)
            && is_string($audit['licence_status'] ?? null)
            && $this->hasClassDistribution($audit['target']['distribution'] ?? null)
            && $this->hasDuplicateAudit($audit['duplicates'])
            ? $audit
            : null;
    }

    private function hasExpectedShape(mixed $results): bool
    {
        if (! is_array($results)
            || ($results['schema_version'] ?? null) !== 1
            || ! is_array($results['dataset'] ?? null)
            || ! is_array($results['experiment'] ?? null)
            || ! is_array($results['experiment']['partitions'] ?? null)
            || ! is_array($results['models'] ?? null)
            || ! is_array($results['limitations'] ?? null)
            || ! is_array($results['recommendation'] ?? null)) {
            return false;
        }

        $dataset = $results['dataset'];
        $experiment = $results['experiment'];
        if (($dataset['name'] ?? null) !== 'diabetes_binary_health_indicators_BRFSS2015.csv'
            || ($dataset['target']['name'] ?? null) !== 'Diabetes_binary'
            || ! is_int($dataset['record_count'] ?? null)
            || $dataset['record_count'] < 1
            || ($dataset['feature_count'] ?? null) !== 21
            || ! is_string($dataset['sha256'] ?? null)
            || ! is_string($dataset['source'] ?? null)
            || ! is_string($dataset['underlying_source'] ?? null)
            || ! is_array($dataset['features'] ?? null)
            || count($dataset['features']) !== 21
            || ! $this->hasClassDistribution($dataset['target']['distribution'] ?? null)
            || ! $this->hasAudit($dataset['audit'] ?? null)
            || ! is_string($experiment['model_version'] ?? null)
            || ! is_string($experiment['trained_at_utc'] ?? null)
            || ! is_int($experiment['random_seed'] ?? null)) {
            return false;
        }

        if ($dataset['audit']['sha256'] !== $dataset['sha256']
            || $dataset['audit']['record_count'] !== $dataset['record_count']) {
            return false;
        }

        foreach (['train', 'validation', 'test'] as $partition) {
            if (! is_array($experiment['partitions'][$partition] ?? null)
                || ! is_int($experiment['partitions'][$partition]['rows'] ?? null)
                || $experiment['partitions'][$partition]['rows'] < 1
                || ! $this->hasClassDistribution(
                    $experiment['partitions'][$partition]['class_distribution'] ?? null,
                )) {
                return false;
            }
        }

        if (array_diff(self::MODEL_KEYS, array_keys($results['models'])) !== []
            || array_diff(array_keys($results['models']), self::MODEL_KEYS) !== []) {
            return false;
        }

        foreach (self::MODEL_KEYS as $modelKey) {
            $model = $results['models'][$modelKey];
            $expectedFeatureCount = str_ends_with($modelKey, '_simplified') ? 10 : 21;
            $expectedAlgorithm = str_starts_with($modelKey, 'logistic_regression')
                ? 'logistic_regression'
                : 'random_forest';
            $expectedConfiguration = $expectedFeatureCount === 10 ? 'simplified' : 'full';
            if (! is_array($model)
                || ($model['algorithm'] ?? null) !== $expectedAlgorithm
                || ($model['feature_configuration'] ?? null) !== $expectedConfiguration
                || ! is_string($model['algorithm_label'] ?? null)
                || ! is_string($model['feature_configuration_label'] ?? null)
                || ! is_array($model['features'] ?? null)
                || count($model['features']) !== $expectedFeatureCount
                || count($model['features']) !== ($model['feature_count'] ?? null)
                || ($model['feature_count'] ?? null) !== $expectedFeatureCount
                || ! is_array($model['parameters'] ?? null)
                || ! is_string($model['threshold_selection'] ?? null)
                || ! is_array($model['test_metrics'] ?? null)
                || ! is_array($model['training_metrics'] ?? null)
                || ! is_array($model['validation_metrics'] ?? null)
                || ! is_array($model['chart_data'] ?? null)
                || ! $this->isProbability($model['threshold'] ?? null)) {
                return false;
            }
            foreach ($model['features'] as $feature) {
                if (! is_string($feature)) {
                    return false;
                }
            }

            foreach (['test_metrics', 'training_metrics', 'validation_metrics'] as $metricsName) {
                $metrics = $model[$metricsName];
                foreach (self::PROBABILITY_METRICS as $metric) {
                    if (! $this->isProbability($metrics[$metric] ?? null)) {
                        return false;
                    }
                }
                if (! $this->hasConfusionMatrix($metrics['confusion_matrix'] ?? null)) {
                    return false;
                }
            }

            if (! $this->hasLineSeries($model['chart_data']['roc_curve'] ?? null)
                || ! $this->hasLineSeries($model['chart_data']['precision_recall_curve'] ?? null)
                || ! $this->hasCalibration($model['chart_data']['calibration'] ?? null)
                || ! $this->hasSubgroups($model['subgroup_test_metrics'] ?? null)) {
                return false;
            }
        }

        if (($results['recommendation']['selected_model'] ?? null) !== null
            || ! is_string($results['recommendation']['message'] ?? null)
            || ! $this->hasStringList($results['limitations'])
            || ! $this->hasStringList($results['class_labels'])) {
            return false;
        }

        return true;
    }

    private function hasAudit(mixed $audit): bool
    {
        return is_array($audit)
            && ($audit['schema_version'] ?? null) === 1
            && ($audit['dataset'] ?? null) === 'diabetes_binary_health_indicators_BRFSS2015.csv'
            && ($audit['feature_count'] ?? null) === 21
            && is_int($audit['record_count'] ?? null)
            && is_string($audit['sha256'] ?? null)
            && is_string($audit['source'] ?? null)
            && is_string($audit['underlying_source'] ?? null)
            && is_array($audit['columns'] ?? null)
            && count($audit['columns']) === 22
            && is_array($audit['missing_values'] ?? null)
            && is_array($audit['duplicates'] ?? null)
            && is_string($audit['licence_status'] ?? null)
            && $this->hasClassDistribution($audit['target']['distribution'] ?? null)
            && $this->hasDuplicateAudit($audit['duplicates']);
    }

    private function hasDuplicateAudit(array $duplicates): bool
    {
        foreach ([
            'exact_duplicate_observations_after_first',
            'rows_repeating_an_input_feature_vector_after_first',
            'feature_groups_with_conflicting_target_labels',
            'rows_repeating_a_simplified_feature_vector_after_first',
            'simplified_feature_groups_with_conflicting_target_labels',
        ] as $key) {
            if (! is_int($duplicates[$key] ?? null) || $duplicates[$key] < 0) {
                return false;
            }
        }

        return true;
    }

    private function hasClassDistribution(mixed $distribution): bool
    {
        if (! is_array($distribution)) {
            return false;
        }

        foreach (['0', '1'] as $class) {
            if (! is_array($distribution[$class] ?? null)
                || ! is_int($distribution[$class]['count'] ?? null)
                || $distribution[$class]['count'] < 0
                || ! $this->isProbability($distribution[$class]['proportion'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function hasLineSeries(mixed $series): bool
    {
        if (! is_array($series)
            || ! is_array($series['x'] ?? null)
            || ! is_array($series['y'] ?? null)
            || count($series['x']) < 2
            || count($series['x']) !== count($series['y'])) {
            return false;
        }

        foreach (['x', 'y'] as $axis) {
            foreach ($series[$axis] as $value) {
                if (! $this->isProbability($value)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function hasCalibration(mixed $calibration): bool
    {
        if (! is_array($calibration)
            || ! is_array($calibration['mean_predicted_probability'] ?? null)
            || ! is_array($calibration['observed_positive_fraction'] ?? null)
            || ! is_array($calibration['count'] ?? null)
            || count($calibration['mean_predicted_probability']) < 1
            || count($calibration['mean_predicted_probability']) !== count($calibration['observed_positive_fraction'])
            || count($calibration['mean_predicted_probability']) !== count($calibration['count'])) {
            return false;
        }

        foreach (['mean_predicted_probability', 'observed_positive_fraction'] as $axis) {
            foreach ($calibration[$axis] as $value) {
                if (! $this->isProbability($value)) {
                    return false;
                }
            }
        }

        foreach ($calibration['count'] as $count) {
            if (! is_int($count) || $count < 1) {
                return false;
            }
        }

        return true;
    }

    private function hasSubgroups(mixed $subgroups): bool
    {
        if (! is_array($subgroups)
            || ! is_array($subgroups['sex_code'] ?? null)
            || ! is_array($subgroups['age_category'] ?? null)) {
            return false;
        }

        foreach (['sex_code', 'age_category'] as $dimension) {
            foreach ($subgroups[$dimension] as $group) {
                if (! is_array($group)
                    || ! is_int($group['count'] ?? null)
                    || $group['count'] < 1
                    || ! is_array($group['metrics'] ?? null)) {
                    return false;
                }

                foreach (['recall_sensitivity', 'f1'] as $metric) {
                    if (! $this->isProbability($group['metrics'][$metric] ?? null)) {
                        return false;
                    }
                }

                $specificity = $group['metrics']['specificity'] ?? null;
                if ($specificity !== null && ! $this->isProbability($specificity)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function hasStringList(mixed $values): bool
    {
        if (! is_array($values)) {
            return false;
        }

        foreach ($values as $value) {
            if (! is_string($value)) {
                return false;
            }
        }

        return true;
    }

    private function hasConfusionMatrix(mixed $matrix): bool
    {
        if (! is_array($matrix) || count($matrix) !== 2) {
            return false;
        }

        foreach ($matrix as $row) {
            if (! is_array($row) || count($row) !== 2) {
                return false;
            }

            foreach ($row as $value) {
                if (! is_int($value) || $value < 0) {
                    return false;
                }
            }
        }

        return true;
    }

    private function isProbability(mixed $value): bool
    {
        return (is_int($value) || is_float($value))
            && is_finite((float) $value)
            && $value >= 0
            && $value <= 1;
    }
}
