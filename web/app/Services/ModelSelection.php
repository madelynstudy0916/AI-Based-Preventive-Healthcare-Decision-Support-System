<?php

namespace App\Services;

use JsonException;
use RuntimeException;

class ModelSelection
{
    public function results(): ?array
    {
        $path = config('model_evaluation.results_path');
        $contents = is_string($path) && is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            return null;
        }

        try {
            $results = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return $this->hasExpectedShape($results) ? $results : null;
    }

    public function requireResults(): array
    {
        return $this->results()
            ?? throw new RuntimeException('The model-selection evaluation is missing or invalid.');
    }

    private function hasExpectedShape(mixed $results): bool
    {
        if (! is_array($results)
            || ! is_array($results['experiment'] ?? null)
            || ! is_array($results['selection'] ?? null)
            || ! is_array($results['selection']['candidates'] ?? null)
            || ! is_array($results['held_out_test'] ?? null)
            || ! is_array($results['held_out_test']['metrics'] ?? null)) {
            return false;
        }

        $selected = $results['selection']['selected_model'] ?? null;
        if (! in_array($selected, ['logistic_regression', 'random_forest'], true)
            || ! is_string($results['selection']['model_version'] ?? null)
            || ! $this->isProbability($results['held_out_test']['threshold'] ?? null)
            || ! is_bool($results['held_out_test']['alert_eligible'] ?? null)
            || ! is_string($results['held_out_test']['limitation'] ?? null)) {
            return false;
        }

        foreach (['logistic_regression', 'random_forest'] as $candidate) {
            $metrics = $results['selection']['candidates'][$candidate]['oof_training_metrics'] ?? null;
            $matrix = $results['selection']['candidates'][$candidate]['oof_training_confusion_matrix'] ?? null;
            if (! is_array($metrics) || ! is_array($matrix) || ! $this->hasConfusionMatrix($matrix)) {
                return false;
            }

            foreach (['accuracy', 'precision', 'recall', 'specificity', 'f1', 'roc_auc'] as $metric) {
                if (! $this->isProbability($metrics[$metric] ?? null)) {
                    return false;
                }
            }
        }

        foreach (['accuracy', 'precision', 'recall', 'specificity', 'f1', 'roc_auc'] as $metric) {
            if (! $this->isProbability($results['held_out_test']['metrics'][$metric] ?? null)) {
                return false;
            }
        }

        return $this->hasConfusionMatrix($results['held_out_test']['metrics']['confusion_matrix'] ?? null);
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

            foreach ($row as $cell) {
                if (! is_int($cell) || $cell < 0) {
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
