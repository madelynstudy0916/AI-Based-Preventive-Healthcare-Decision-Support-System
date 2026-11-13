<?php

namespace App\Http\Controllers;

use App\Models\HealthMeasurement;
use App\Services\CdcAssessment;
use App\Services\CdcLifestyleAssessment;
use App\Services\ModelSelection;
use App\Support\DisplayTime;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, ModelSelection $modelSelection)
    {
        $selectedModel = $modelSelection->results()['selection']['selected_model'] ?? 'logistic_regression';
        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:end_date'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $user = $request->user();
        $latestRecord = $user->healthRecords()
            ->with([
                'predictionResults' => fn ($query) => $query
                    ->where('user_id', $user->id),
            ])
            ->orderByRaw('COALESCE(measured_at, assessment_date) DESC')
            ->latest('id')
            ->first();

        $latestHealthMeasurements = collect(HealthMeasurement::TYPES)
            ->mapWithKeys(fn (string $type): array => [
                $type => $user->healthMeasurements()->where('measurement_type', $type)
                    ->orderByDesc('measured_at')->orderByDesc('id')->first(),
            ]);

        $historyQuery = $user->healthRecords()
            ->with([
                'predictionResults' => fn ($query) => $query
                    ->where('user_id', $user->id),
            ]);

        if (! empty($filters['start_date'])) {
            $historyQuery->whereRaw(
                'COALESCE(measured_at, assessment_date) >= ?',
                [DisplayTime::localDayStartUtc($filters['start_date'])],
            );
        }

        if (! empty($filters['end_date'])) {
            $historyQuery->whereRaw(
                'COALESCE(measured_at, assessment_date) < ?',
                [DisplayTime::localDayEndExclusiveUtc($filters['end_date'])],
            );
        }

        $history = $historyQuery
            ->orderByRaw('COALESCE(measured_at, assessment_date)')
            ->orderBy('id')
            ->get();

        $legacyVersion = $history->flatMap->predictionResults
            ->where('model_name', $selectedModel)->last()?->model_version;
        $historyRows = $history->map(function ($record) use ($selectedModel, $legacyVersion): array {
            $result = $record->predictionResults->where('model_name', $selectedModel)
                ->where('model_version', $legacyVersion)->first();

            return [
                'date' => ($record->measured_at ?? $record->assessment_date)
                    ->format('Y-m-d\TH:i:sP'),
                'glucose' => (float) $record->glucose === 0.0 ? null : (float) $record->glucose,
                'bmi' => (float) $record->bmi === 0.0 ? null : (float) $record->bmi,
                'blood_pressure' => (float) $record->blood_pressure === 0.0
                    ? null
                    : (float) $record->blood_pressure,
                'selected_probability' => $result?->probability_of_outcome_1 === null
                    ? null
                    : $result->probability_of_outcome_1 * 100,
            ];
        });

        $hasMultipleMeasurementTimes = $history
            ->map(fn ($record) => ($record->measured_at ?? $record->assessment_date)->getTimestamp())
            ->unique()
            ->count() >= 2;

        $dates = $historyRows->pluck('date')->all();
        $measurementCharts = [
            [
                'title' => 'Glucose over assessment dates',
                'description' => 'Separate line chart of glucose measurements in milligrams per deciliter.',
                'axis_label' => 'Glucose (mg/dL)',
                'unit' => 'mg/dL',
                'dates' => $dates,
                'series' => [[
                    'label' => 'Glucose',
                    'values' => $historyRows->pluck('glucose')->all(),
                    'color' => '#176b50',
                    'dash' => '',
                    'marker' => 'circle',
                ]],
            ],
            [
                'title' => 'BMI over assessment dates',
                'description' => 'Separate line chart of body mass index measurements in kilograms per square metre.',
                'axis_label' => 'BMI (kg/mÂ²)',
                'unit' => 'kg/mÂ²',
                'dates' => $dates,
                'series' => [[
                    'label' => 'BMI',
                    'values' => $historyRows->pluck('bmi')->all(),
                    'color' => '#7046a0',
                    'dash' => '',
                    'marker' => 'circle',
                ]],
            ],
            [
                'title' => 'Blood pressure over assessment dates',
                'description' => 'Separate line chart of diastolic blood pressure measurements in millimetres of mercury.',
                'axis_label' => 'Blood pressure (mm Hg)',
                'unit' => 'mm Hg',
                'dates' => $dates,
                'series' => [[
                    'label' => 'Blood pressure',
                    'values' => $historyRows->pluck('blood_pressure')->all(),
                    'color' => '#a34524',
                    'dash' => '',
                    'marker' => 'circle',
                ]],
            ],
        ];

        $predictionChart = [
            'title' => 'Legacy Pima scores over assessment dates',
            'description' => "Historical {$selectedModel} ({$legacyVersion}) only. CDC scores are excluded; open a CDC assessment for compatible-version comparisons. This is not a medically validated personal risk.",
            'axis_label' => 'Probability of outcome 1 (%)',
            'unit' => '%',
            'fixed_min' => 0,
            'fixed_max' => 100,
            'dates' => $dates,
            'series' => [[
                'label' => 'Prototype estimate',
                'values' => $historyRows->pluck('selected_probability')->all(),
                'color' => '#176b50',
                'dash' => '',
                'marker' => 'circle',
            ]],
        ];

        return view('dashboard', [
            'user' => $user,
            'latestRecord' => $latestRecord,
            'latestHealthMeasurements' => $latestHealthMeasurements,
            'history' => $history,
            'historyRows' => $historyRows,
            'hasMultipleMeasurementTimes' => $hasMultipleMeasurementTimes,
            'measurementCharts' => $measurementCharts,
            'predictionChart' => $predictionChart,
            'latestCdcAssessment' => $user->predictionResults()->whereIn('model_name', [CdcAssessment::MODEL, CdcLifestyleAssessment::MODEL])
                ->whereHas('healthRecord', fn ($query) => $query->where('user_id', $user->id))
                ->latest('assessment_date')->latest('id')->first(),
            'filters' => $filters,
            'unreadNotificationCount' => $user->inAppNotifications()->whereNull('read_at')->count(),
        ]);
    }
}
