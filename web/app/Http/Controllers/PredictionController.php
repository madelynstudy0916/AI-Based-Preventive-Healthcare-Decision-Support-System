<?php

namespace App\Http\Controllers;

use App\Services\AssessmentNotificationService;
use App\Services\EmailDeliveryService;
use App\Services\ModelSelection;
use App\Support\DisplayTime;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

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

    public function store(
        Request $request,
        ModelSelection $modelSelection,
        AssessmentNotificationService $notifications,
        EmailDeliveryService $emailDelivery,
    ) {
        $rules = array_fill_keys(self::FIELDS, ['required', 'numeric']);
        $rules['measured_at'] = ['required', 'date_format:Y-m-d\TH:i'];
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
        $measuredAt = DisplayTime::localToUtc($measurements['measured_at']);
        unset($measurements['measured_at']);

        try {
            $evaluation = $modelSelection->requireResults();
        } catch (RuntimeException) {
            return view('prediction', [
                'apiError' => 'The model-selection evaluation is unavailable or invalid. No assessment was saved.',
            ]);
        }

        $selectedModel = $evaluation['selection']['selected_model'];
        $threshold = (float) $evaluation['held_out_test']['threshold'];
        $alertsEligible = $evaluation['held_out_test']['alert_eligible'];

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
        $prediction = is_array($predictions) ? ($predictions[$selectedModel] ?? null) : null;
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
        $probability = (float) $probability;
        $outcome = (int) ($probability >= $threshold);

        $assessmentDate = now();
        $version = config('services.ml_api.model_version');
        $user = $request->user();

        $predictionResult = DB::transaction(function () use (
            $user,
            $measurements,
            $selectedModel,
            $outcome,
            $probability,
            $assessmentDate,
            $measuredAt,
            $version,
        ) {
            $existingRecord = $user->healthRecords()
                ->where('measured_at', $measuredAt)
                ->where($measurements)
                ->orderBy('health_information_submitted_at')
                ->orderBy('id')
                ->first();

            $record = $user->healthRecords()->create([
                ...$measurements,
                'assessment_date' => $assessmentDate,
                'measured_at' => $measuredAt,
                'health_information_submitted_at' => $existingRecord?->health_information_submitted_at
                    ?? $assessmentDate,
            ]);

            $prediction = $user->predictionResults()->create([
                'health_record_id' => $record->id,
                'assessment_date' => $assessmentDate,
                'model_name' => $selectedModel,
                'model_version' => $version,
                'predicted_outcome' => $outcome,
                'probability_of_outcome_1' => $probability,
            ]);

            return $prediction;
        });

        DB::afterCommit(function () use (
            $predictionResult,
            $threshold,
            $alertsEligible,
            $notifications,
            $emailDelivery,
        ): void {
            $includesAlert = $alertsEligible
                && $predictionResult->probability_of_outcome_1 >= $threshold;

            $notifications->assessmentCompleted($predictionResult, $includesAlert, $threshold);
            $emailDelivery->assessmentReady($predictionResult);
        });

        return redirect()->route('health-reports.index', [
            'start_date' => DisplayTime::format($predictionResult->assessment_date, 'Y-m-d'),
            'end_date' => DisplayTime::format($predictionResult->assessment_date, 'Y-m-d'),
        ]);
    }
}
