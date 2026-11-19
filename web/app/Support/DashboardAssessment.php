<?php

namespace App\Support;

use App\Models\PredictionResult;
use App\Services\CdcLifestyleAssessment;

class DashboardAssessment
{
    /** @return array{title: string, supporting: string, accent: bool} */
    public static function summary(?PredictionResult $result): array
    {
        if ($result === null) {
            return ['title' => 'Result unavailable', 'supporting' => 'No saved result is available for this assessment.', 'accent' => false];
        }

        if (! $result->isCdc()) {
            return ['title' => 'Assessment summary', 'supporting' => 'Open this assessment to review its result.', 'accent' => false];
        }

        return match ($result->predicted_outcome) {
            1 => ['title' => 'Diabetes-related pattern identified', 'supporting' => 'This result does not mean you have diabetes.', 'accent' => true],
            0 => ['title' => 'No clear diabetes-related pattern identified', 'supporting' => 'This result does not rule out diabetes.', 'accent' => false],
            default => ['title' => 'Summary unavailable', 'supporting' => 'The saved result could not be summarised. Open the assessment to review its details.', 'accent' => false],
        };
    }

    /** @return array<string, array{value: string, unit: string}> */
    public static function inputs(?PredictionResult $result, mixed $bmi): array
    {
        $inputs = ['Body mass index' => ['value' => self::number($bmi, 1), 'unit' => 'kg/m²']];

        if ($result?->model_name === CdcLifestyleAssessment::MODEL) {
            $features = $result->feature_snapshot ?? [];

            foreach ([
                'ActivityMinutes' => ['Moderate-equivalent activity', 'min/week', 0],
                'FruitFrequency' => ['Fruit frequency (including pure juice)', 'times/day', 2],
                'VegetableFrequency' => ['Vegetable frequency', 'times/day', 2],
            ] as $feature => [$label, $unit, $decimals]) {
                $inputs[$label] = ['value' => self::number($features[$feature] ?? null, $decimals), 'unit' => $unit];
            }
        }

        return $inputs;
    }

    private static function number(mixed $value, int $decimals): string
    {
        if (! is_numeric($value) || ! is_finite((float) $value)) {
            return 'Not recorded';
        }

        $number = (float) $value;

        if ($number != 0.0 && round(abs($number), $decimals) == 0.0) {
            return ($number < 0 ? '−' : '').'<'.number_format(10 ** -$decimals, $decimals);
        }

        return number_format($number, $decimals);
    }
}
