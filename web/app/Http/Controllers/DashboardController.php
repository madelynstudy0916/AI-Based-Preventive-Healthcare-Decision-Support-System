<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date', 'before_or_equal:end_date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $user = $request->user();
        $latestRecord = $user->healthRecords()
            ->with([
                'predictionResults' => fn ($query) => $query->where('user_id', $user->id),
            ])
            ->latest('measured_at')
            ->latest('id')
            ->first();

        $historyQuery = $user->healthRecords()
            ->with([
                'predictionResults' => fn ($query) => $query->where('user_id', $user->id),
            ]);

        if (! empty($filters['start_date'])) {
            $historyQuery->whereDate('measured_at', '>=', $filters['start_date']);
        }

        if (! empty($filters['end_date'])) {
            $historyQuery->whereDate('measured_at', '<=', $filters['end_date']);
        }

        $history = $historyQuery
            ->orderBy('measured_at')
            ->orderBy('id')
            ->get();

        $historyRows = $history->map(function ($record): array {
            $results = $record->predictionResults->keyBy('model_name');

            return [
                'date' => $record->measured_at?->format('Y-m-d H:i') ?? $record->assessment_date->format('Y-m-d H:i'),
                'glucose' => (float) $record->glucose === 0.0 ? null : (float) $record->glucose,
                'bmi' => (float) $record->bmi === 0.0 ? null : (float) $record->bmi,
                'blood_pressure' => (float) $record->blood_pressure === 0.0
                    ? null
                    : (float) $record->blood_pressure,
                'logistic_regression' => $results->get('logistic_regression')?->probability_of_outcome_1 * 100,
                'random_forest' => $results->get('random_forest')?->probability_of_outcome_1 * 100,
            ];
        });

        $hasMultipleMeasurementTimes = $history
            ->map(fn ($record) => $record->measured_at?->format('Y-m-d H:i:s') ?? $record->assessment_date->format('Y-m-d H:i:s'))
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
                'axis_label' => 'BMI (kg/m²)',
                'unit' => 'kg/m²',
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
            'title' => 'Prototype model estimates over assessment dates',
            'description' => 'Separate probability lines from the Logistic Regression and Random Forest models. These are Pima dataset prototype estimates, not medically validated personal risk.',
            'axis_label' => 'Probability of outcome 1 (%)',
            'unit' => '%',
            'fixed_min' => 0,
            'fixed_max' => 100,
            'dates' => $dates,
            'series' => [
                [
                    'label' => 'Logistic Regression',
                    'values' => $historyRows->pluck('logistic_regression')->all(),
                    'color' => '#176b50',
                    'dash' => '',
                    'marker' => 'circle',
                ],
                [
                    'label' => 'Random Forest',
                    'values' => $historyRows->pluck('random_forest')->all(),
                    'color' => '#285ba8',
                    'dash' => '8 5',
                    'marker' => 'square',
                ],
            ],
        ];

        return view('dashboard', [
            'user' => $user,
            'latestRecord' => $latestRecord,
            'history' => $history,
            'historyRows' => $historyRows,
            'hasMultipleMeasurementTimes' => $hasMultipleMeasurementTimes,
            'measurementCharts' => $measurementCharts,
            'predictionChart' => $predictionChart,
            'filters' => $filters,
        ]);
    }
}
