<?php

namespace App\Support;

use App\Models\HealthRecord;
use App\Services\CdcLifestyleAssessment;
use Illuminate\Support\Arr;

class HealthRecordSummary
{
    /** @return array{title: string, details: ?string, is_assessment: bool, bmi_calculated: bool} */
    public static function forRecord(HealthRecord $record): array
    {
        $result = $record->predictionResults->where('user_id', $record->user_id)->sortByDesc('id')->first();
        $isAssessment = $record->isCdc() || $result !== null;
        $inputs = $result?->isCdc() ? ($result->input_snapshot ?? []) : [];
        $bmiCalculated = self::hasValue($record->bmi)
            && self::hasValue($inputs['height_cm'] ?? null)
            && self::hasValue($inputs['weight_kg'] ?? null);
        $labels = [];
        foreach ([
            'glucose' => 'glucose',
            'bmi' => $bmiCalculated ? 'calculated BMI' : 'BMI',
            'blood_pressure' => 'diastolic blood pressure',
            'skin_thickness' => 'skin thickness',
            'insulin' => 'insulin',
        ] as $field => $label) {
            if (self::hasValue($record->{$field})) {
                $labels[] = $label;
            }
        }
        $contents = Arr::join($labels, ', ', ' and ');

        return [
            'title' => $isAssessment
                ? ($result === null ? 'Health assessment saved' : ($result->model_name === CdcLifestyleAssessment::MODEL ? 'Lifestyle assessment completed' : 'Health assessment completed'))
                : ($contents !== '' ? ucfirst($contents).' recorded' : 'Health information saved'),
            'details' => $isAssessment && $contents !== '' ? 'Saved with this assessment: '.$contents.'.' : null,
            'is_assessment' => $isAssessment,
            'bmi_calculated' => $bmiCalculated,
        ];
    }

    public static function hasValue(mixed $value): bool
    {
        return $value !== null && $value !== '' && is_numeric($value) && is_finite((float) $value);
    }
}
