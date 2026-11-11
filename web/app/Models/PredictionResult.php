<?php

namespace App\Models;

use App\Services\CdcAssessment;
use App\Services\CdcLifestyleAssessment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PredictionResult extends Model
{
    protected $fillable = [
        'dataset_name',
        'dataset_identifier',
        'artifact_id',
        'model_score',
        'classification_threshold',
        'input_snapshot',
        'feature_snapshot',
        'explanation',
        'assessment_token',
        'health_record_id',
        'assessment_date',
        'model_name',
        'model_version',
        'predicted_outcome',
        'probability_of_outcome_1',
    ];

    protected $hidden = [
        'input_snapshot',
        'feature_snapshot',
        'explanation',
        'assessment_token',
    ];

    protected function casts(): array
    {
        return [
            'model_score' => 'float',
            'classification_threshold' => 'float',
            'input_snapshot' => 'encrypted:array',
            'feature_snapshot' => 'encrypted:array',
            'explanation' => 'encrypted:array',
            'assessment_date' => 'datetime',
            'predicted_outcome' => 'integer',
            'probability_of_outcome_1' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function healthRecord(): BelongsTo
    {
        return $this->belongsTo(HealthRecord::class);
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(Recommendation::class);
    }

    public function hasTestOrDemoVersion(): bool
    {
        return preg_match(
            '/(^|[-_.])(test|demo)([-_.]|$)/i',
            $this->model_version
        ) === 1;
    }

    public function isCdc(): bool
    {
        return in_array(
            $this->model_name,
            [
                CdcAssessment::MODEL,
                CdcLifestyleAssessment::MODEL,
            ],
            true
        );
    }

    public function modelLabel(): string
    {
        return match ($this->model_name) {
            CdcAssessment::MODEL =>
                'CDC Logistic Regression',

            CdcLifestyleAssessment::MODEL =>
                'CDC Detailed Lifestyle Random Forest',

            default =>
                'Legacy Pima '.ucwords(
                    str_replace('_', ' ', $this->model_name)
                ),
        };
    }

    public function featureNames(): array
    {
        $stored = $this->feature_snapshot;

        if (is_array($stored) && $stored !== []) {
            return array_keys($stored);
        }

        if (
            $this->isCdc() &&
            str_starts_with($this->model_version, 'cdc-lr-21-')
        ) {
            return CdcAssessment::LEGACY_FEATURES;
        }

        if (
            $this->isCdc() &&
            str_starts_with($this->model_version, 'cdc-lr-10-')
        ) {
            return CdcAssessment::FEATURES;
        }

        if (
            $this->model_name === CdcLifestyleAssessment::MODEL &&
            $this->model_version === CdcLifestyleAssessment::VERSION
        ) {
            return CdcLifestyleAssessment::FEATURES;
        }

        return [];
    }

    public function configurationLabel(): string
    {
        $count = count($this->featureNames());

        return $count > 0
            ? $count.' features'
            : 'Feature configuration not recorded';
    }

    public function classificationLabel(): string
    {
        return $this->isCdc()
            ? (
                $this->predicted_outcome === 1
                    ? 'Class 1: resembles survey reports of diabetes'
                    : 'Class 0: resembles other included survey statuses (including prediabetes and pregnancy-only diabetes)'
            )
            : 'Pima dataset outcome: '.(
                $this->predicted_outcome === 1
                    ? 'Positive (1)'
                    : 'Negative (0)'
            );
    }

    public function lifestyleMeasurements(): array
    {
        if ($this->model_name !== CdcLifestyleAssessment::MODEL) {
            return [];
        }

        $features = $this->feature_snapshot ?? [];
        $result = [];

        foreach (
            [
                'ActivityMinutes' => [
                    'Moderate-equivalent activity',
                    ' min/week',
                    0,
                ],
                'FruitFrequency' => [
                    'Fruit frequency (including pure juice)',
                    ' times/day',
                    2,
                ],
                'VegetableFrequency' => [
                    'Vegetable frequency',
                    ' times/day',
                    2,
                ],
            ] as $name => [$label, $unit, $decimals]
        ) {
            $value = $features[$name] ?? null;

            $result[$label] = is_numeric($value) &&
                is_finite((float) $value)
                    ? number_format((float) $value, $decimals).$unit
                    : 'Not recorded';
        }

        return $result;
    }

    public function estimatedRiskLabel(): string
    {
        return $this->predicted_outcome === 1
            ? 'Higher estimated likelihood'
            : 'Lower estimated likelihood';
    }
}
