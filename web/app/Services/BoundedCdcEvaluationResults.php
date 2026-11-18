<?php

namespace App\Services;

use JsonException;

class BoundedCdcEvaluationResults
{
    public function results(): ?array
    {
        $directory = config('cdc_assessment.bounded_results_directory');
        if (! is_string($directory)) {
            return null;
        }
        $evaluation = $this->read($directory.'/final_evaluation.json');
        $freeze = $this->read($directory.'/threshold_freeze.json');
        $prototype = $this->read($directory.'/prototype_artifact.json');
        $freezePath = $directory.'/threshold_freeze.json';
        $freezeContents = is_file($freezePath) ? file_get_contents($freezePath) : false;
        if (! $evaluation || ! $freeze || ! $prototype
            || ! is_string($freezeContents)
            || ($evaluation['threshold_freeze_sha256'] ?? null) !== hash('sha256', str_replace(["\r\n", "\r"], "\n", $freezeContents))
            || ($evaluation['version'] ?? null) !== 'brfss2015-rf-bounded-v1.0.0'
            || ($freeze['version'] ?? null) !== $evaluation['version'] || ($prototype['version'] ?? null) !== $evaluation['version']
            || ($prototype['model_version'] ?? null) !== CdcLifestyleAssessment::VERSION
            || ($prototype['artifact_id'] ?? null) !== CdcLifestyleAssessment::ARTIFACT
            || ($prototype['threshold'] ?? null) !== CdcLifestyleAssessment::THRESHOLD
            || ($freeze['selected']['threshold'] ?? null) !== CdcLifestyleAssessment::THRESHOLD
            || ($freeze['validation_rows'] ?? null) !== 19996 || ($evaluation['test_rows'] ?? null) !== 21655
            || ($evaluation['genuinely_untouched_confirmation_available'] ?? null) !== false
            || ($freeze['test_data_used_for_selection'] ?? null) !== false
            || ($evaluation['recommendation'] ?? null) !== 'A'
            || ($evaluation['target_definition'] ?? null) !== '1 = self-reported diabetes (DIABETE3=1); 0 = no diabetes, prediabetes/borderline, or pregnancy-only diabetes (DIABETE3=2,3,4). Unknown/refused/missing excluded.') {
            return null;
        }
        $validation = $freeze['baseline_metrics'] ?? [];
        $validation['rf_detailed'] = $freeze['selected_metrics'] ?? [];
        foreach (['validation' => [$validation, 19996], 'test' => [$evaluation['metrics'] ?? [], 21655]] as [$models, $rows]) {
            foreach (['deployed_lr', 'rf_binary', 'rf_detailed'] as $name) {
                $metrics = $models[$name] ?? [];
                foreach (['precision', 'recall_sensitivity', 'f1', 'roc_auc', 'average_precision', 'brier_score'] as $metric) {
                    if (! $this->fraction($metrics[$metric] ?? null)) {
                        return null;
                    }
                }
                $matrix = $metrics['confusion_matrix'] ?? null;
                if (! is_array($matrix) || count($matrix) !== 2 || ! is_array($matrix[0] ?? null)
                    || ! is_array($matrix[1] ?? null) || count($matrix[0]) !== 2 || count($matrix[1]) !== 2) {
                    return null;
                }
                $counts = [...$matrix[0], ...$matrix[1]];
                foreach ($counts as $count) {
                    if (! is_int($count) || $count < 0) {
                        return null;
                    }
                }
                if (array_sum($counts) !== $rows) {
                    return null;
                }
                foreach (['mean_score', 'observed_positive_fraction'] as $field) {
                    if (! $this->fraction(($rows === 19996 ? $freeze : $evaluation)['calibration'][$name][$field] ?? null)) {
                        return null;
                    }
                }
            }
        }

        return ['evaluation' => $evaluation, 'freeze' => $freeze, 'validation' => $validation, 'prototype' => $prototype];
    }

    private function read(string $path): ?array
    {
        if (! is_file($path) || filesize($path) > 2_000_000) {
            return null;
        }
        try {
            $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }

    private function fraction(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value) && $value >= 0 && $value <= 1;
    }
}
