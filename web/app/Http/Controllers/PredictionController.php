<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class PredictionController extends Controller
{
    private const FIELDS = [
        'pregnancies',
        'glucose',
        'blood_pressure',
        'skin_thickness',
        'insulin',
        'bmi',
        'diabetes_pedigree_function',
        'age',
    ];

    private const DATASET_RANGES = [
        'pregnancies' => [0, 17],
        'glucose' => [44, 199],
        'blood_pressure' => [24, 122],
        'skin_thickness' => [7, 99],
        'insulin' => [14, 846],
        'bmi' => [18.2, 67.1],
        'diabetes_pedigree_function' => [0.078, 2.42],
        'age' => [21, 81],
    ];

    private const ZERO_MEANS_MISSING = [
        'glucose',
        'blood_pressure',
        'skin_thickness',
        'insulin',
        'bmi',
    ];

    private const INTEGER_FIELDS = ['pregnancies', 'age'];

    public function create()
    {
        return view('prediction');
    }

    public function store(Request $request)
    {
        $rules = array_fill_keys(self::FIELDS, ['required', 'numeric']);
        $rules['measured_at'] = ['required', 'date'];
        foreach (self::INTEGER_FIELDS as $field) {
            $rules[$field][] = 'integer';
        }

        $validator = Validator::make($request->all(), $rules);
        $validator->after(function ($validator) use ($request): void {
            foreach (self::DATASET_RANGES as $field => [$minimum, $maximum]) {
                $value = $request->input($field);
                if (! is_numeric($value)) {
                    continue;
                }

                $value = (float) $value;
                if (! is_finite($value)) {
                    $validator->errors()->add($field, 'Enter a finite numeric value.');

                    continue;
                }

                if (in_array($field, self::ZERO_MEANS_MISSING, true) && $value === 0.0) {
                    continue;
                }

                if ($value < $minimum || $value > $maximum) {
                    $validator->errors()->add(
                        $field,
                        "Enter a value in the observed training-data range of {$minimum} to {$maximum}."
                    );
                }
            }
        });
        $measurements = $validator->validate();
        $measuredAt = Carbon::parse($measurements['measured_at']);
        unset($measurements['measured_at']);

        $baseUrl = rtrim((string) config('services.ml_api.url'), '/');
        if ($baseUrl === '') {
            return view('prediction', [
                'apiError' => 'The prediction API URL is not configured. Set ML_API_URL and try again.',
            ]);
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout(3)
                ->timeout(10)
                ->post($baseUrl.'/predict', $measurements);
        } catch (ConnectionException) {
            return view('prediction', [
                'apiError' => 'The prediction service is unavailable. Make sure the Python API is running, then try again.',
            ]);
        }

        if (! $response->successful()) {
            return view('prediction', [
                'apiError' => "The prediction service returned an error (HTTP {$response->status()}). Please try again.",
            ]);
        }

        $predictions = $response->json('predictions');
        $labels = [
            'logistic_regression' => 'Logistic Regression',
            'random_forest' => 'Random Forest',
        ];
        $validatedPredictions = [];

        foreach ($labels as $key => $label) {
            $prediction = is_array($predictions) ? ($predictions[$key] ?? null) : null;
            $outcome = is_array($prediction) ? ($prediction['predicted_outcome'] ?? null) : null;
            $probability = is_array($prediction)
                ? ($prediction['probability_of_outcome_1'] ?? null)
                : null;

            if (! in_array($outcome, [0, 1], true)
                || ! is_numeric($probability)
                || ! is_finite((float) $probability)
                || $probability < 0
                || $probability > 1) {
                return view('prediction', [
                    'apiError' => 'The prediction service returned an unexpected response. Please try again later.',
                ]);
            }

            $validatedPredictions[$key] = [
                'label' => $label,
                'outcome' => $outcome,
                'probability' => (float) $probability,
            ];
        }

        $assessmentDate = now();
        $version = config('services.ml_api.model_version');
        $user = $request->user();

        $record = DB::transaction(function () use (
            $user,
            $measurements,
            $validatedPredictions,
            $assessmentDate,
            $measuredAt,
            $version,
        ) {
            $record = $user->healthRecords()->create([
                ...$measurements,
                'assessment_date' => $assessmentDate,
                'measured_at' => $measuredAt,
            ]);

            foreach ($validatedPredictions as $modelName => $prediction) {
                $user->predictionResults()->create([
                    'health_record_id' => $record->id,
                    'assessment_date' => $assessmentDate,
                    'model_name' => $modelName,
                    'model_version' => $version,
                    'predicted_outcome' => $prediction['outcome'],
                    'probability_of_outcome_1' => $prediction['probability'],
                ]);
            }

            return $record;
        });

        return view('prediction', [
            'results' => collect($validatedPredictions)->map(fn (array $prediction) => [
                'label' => $prediction['label'],
                'outcome' => $prediction['outcome'],
                'probability' => round($prediction['probability'] * 100, 1),
            ])->all(),
            'record' => $record,
        ]);
    }
}
