<?php

namespace App\Http\Controllers;

use Illuminate\View\View;
use JsonException;

class ModelEvaluationController extends Controller
{
    private const MODELS = [
        'logistic_regression' => 'Logistic Regression',
        'random_forest' => 'Random Forest',
        'mlp' => 'MLP',
        'majority_class_baseline' => 'Majority-class baseline',
        'majority_vote_ensemble' => 'Majority-vote ensemble',
    ];

    private const METRICS = [
        'accuracy' => 'Accuracy',
        'balanced_accuracy' => 'Balanced accuracy',
        'sensitivity_recall' => 'Sensitivity / recall',
        'specificity' => 'Specificity',
        'precision' => 'Precision',
        'f1' => 'F1',
        'roc_auc' => 'ROC-AUC',
    ];

    private const METRIC_EXPLANATIONS = [
        'accuracy' => [
            'meaning' => 'The proportion of all predictions that are correct.',
            'limitation' => 'It can look high when one class is much more common and does not show which class is missed.',
        ],
        'balanced_accuracy' => [
            'meaning' => 'The average of sensitivity and specificity, giving both classes equal weight.',
            'limitation' => 'It does not show the individual class rates or the practical cost of each type of error.',
        ],
        'sensitivity_recall' => [
            'meaning' => 'The proportion of actual positive cases correctly identified.',
            'limitation' => 'It does not account for negative cases incorrectly labelled positive.',
        ],
        'specificity' => [
            'meaning' => 'The proportion of actual negative cases correctly identified.',
            'limitation' => 'It does not show how many actual positive cases were missed.',
        ],
        'precision' => [
            'meaning' => 'Among predictions labelled positive, the proportion that are actually positive.',
            'limitation' => 'It does not show how many actual positive cases were missed and can vary with class prevalence.',
        ],
        'f1' => [
            'meaning' => 'The harmonic mean of precision and sensitivity, summarizing their balance.',
            'limitation' => 'It ignores true negatives and can hide a poor value in either component.',
        ],
        'roc_auc' => [
            'meaning' => 'How well scores rank positive cases above negative cases across thresholds.',
            'limitation' => 'It does not show calibration, performance at a selected threshold, or clinical usefulness.',
        ],
    ];

    public function index(): View
    {
        $path = config('model_evaluation.results_path');
        $contents = is_string($path) && is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            return view('admin.model-evaluation', ['results' => null]);
        }

        try {
            $results = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return view('admin.model-evaluation', ['results' => null]);
        }

        if (! $this->hasExpectedShape($results)) {
            return view('admin.model-evaluation', ['results' => null]);
        }

        $leaders = [];
        $candidateModels = array_diff_key(self::MODELS, ['majority_class_baseline' => true]);
        foreach (self::METRICS as $metric => $label) {
            $highestMean = max(array_map(
                fn (string $model): float => (float) $results['models'][$model]['metrics_across_folds'][$metric]['mean'],
                array_keys($candidateModels),
            ));
            $leaders[$metric] = array_keys(array_filter(
                $candidateModels,
                fn (string $model, string $key): bool => (float) $results['models'][$key]['metrics_across_folds'][$metric]['mean'] === $highestMean,
                ARRAY_FILTER_USE_BOTH,
            ));
        }

        return view('admin.model-evaluation', [
            'results' => $results,
            'modelLabels' => self::MODELS,
            'metricLabels' => self::METRICS,
            'metricExplanations' => self::METRIC_EXPLANATIONS,
            'leaders' => $leaders,
        ]);
    }

    private function hasExpectedShape(mixed $results): bool
    {
        if (! is_array($results)
            || ! is_array($results['experiment'] ?? null)
            || ! is_array($results['models'] ?? null)
            || ! is_string($results['experiment']['dataset'] ?? null)
            || ! is_int($results['experiment']['rows'] ?? null)
            || ! is_string($results['experiment']['preprocessing'] ?? null)
            || ! is_array($results['experiment']['cross_validation'] ?? null)
            || ! is_array($results['experiment']['candidate_definitions'] ?? null)
            || ! is_int($results['experiment']['positive_class'] ?? null)
            || ! is_string($results['experiment']['confusion_matrix_layout'] ?? null)) {
            return false;
        }

        foreach (['folds', 'random_seed'] as $key) {
            if (! is_int($results['experiment']['cross_validation'][$key] ?? null)) {
                return false;
            }
        }

        foreach (['mlp', 'majority_vote_ensemble'] as $key) {
            if (! is_string($results['experiment']['candidate_definitions'][$key] ?? null)) {
                return false;
            }
        }

        foreach (self::MODELS as $key => $label) {
            $model = $results['models'][$key] ?? null;
            if (! is_array($model)
                || ! is_array($model['metrics_across_folds'] ?? null)
                || ! is_array($model['summed_confusion_matrix'] ?? null)
                || count($model['summed_confusion_matrix']) !== 2
                || ! is_array($model['summed_confusion_matrix'][0] ?? null)
                || ! is_array($model['summed_confusion_matrix'][1] ?? null)
                || count($model['summed_confusion_matrix'][0]) !== 2
                || count($model['summed_confusion_matrix'][1]) !== 2) {
                return false;
            }

            foreach (self::METRICS as $metric => $metricLabel) {
                $values = $model['metrics_across_folds'][$metric] ?? null;
                if (! is_array($values)
                    || ! $this->isFiniteNumber($values['mean'] ?? null)
                    || ! $this->isFiniteNumber($values['std'] ?? null)
                    || $values['std'] < 0) {
                    return false;
                }
            }

            foreach ($model['summed_confusion_matrix'] as $row) {
                foreach ($row as $cell) {
                    if (! is_int($cell) || $cell < 0) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    private function isFiniteNumber(mixed $value): bool
    {
        return (is_int($value) || is_float($value))
            && is_finite((float) $value);
    }
}
