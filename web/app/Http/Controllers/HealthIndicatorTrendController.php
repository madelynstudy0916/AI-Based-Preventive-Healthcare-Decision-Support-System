<?php

namespace App\Http\Controllers;

use App\Models\HealthMeasurement;
use App\Support\DisplayTime;
use Illuminate\Http\Request;

class HealthIndicatorTrendController extends Controller
{
    public function __invoke(Request $request)
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:end_date'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'glucose_context' => ['nullable', 'in:fasting,before_meal,after_meal,bedtime,random,other'],
        ]);

        $user = $request->user();
        $measurementsQuery = $user->healthMeasurements()
            ->orderBy('measured_at')
            ->orderBy('id');

        if (! empty($filters['start_date'])) {
            $measurementsQuery->where('measured_at', '>=', DisplayTime::localDayStartUtc($filters['start_date']));
        }

        if (! empty($filters['end_date'])) {
            $measurementsQuery->where('measured_at', '<', DisplayTime::localDayEndExclusiveUtc($filters['end_date']));
        }

        if (! empty($filters['glucose_context'])) {
            $contexts = $filters['glucose_context'] === 'random'
                ? ['random', 'other']
                : [$filters['glucose_context']];
            $measurementsQuery->where(function ($query) use ($contexts): void {
                $query->where('measurement_type', '!=', 'blood_glucose')
                    ->orWhereIn('measurement_context', $contexts);
            });
        }

        $measurements = $measurementsQuery->get();
        $latestMeasurements = collect(HealthMeasurement::TYPES)
            ->mapWithKeys(fn (string $type): array => [
                $type => $user->healthMeasurements()->where('measurement_type', $type)
                    ->orderByDesc('measured_at')->orderByDesc('id')->first(),
            ]);

        $charts = collect(HealthMeasurement::TYPES)
            ->map(function (string $type) use ($measurements): array {
                $rows = $measurements->where('measurement_type', $type)->values();
                $label = HealthMeasurement::LABELS[$type];
                $unit = HealthMeasurement::UNITS[$type];
                $dates = $rows->map(fn (HealthMeasurement $measurement): string => $measurement->measured_at->format('Y-m-d\\TH:i:sP'));

                $series = $type === 'blood_pressure'
                    ? [
                        ['label' => 'Systolic', 'values' => $rows->pluck('value_primary')->map(fn ($value): float => (float) $value)->all(), 'color' => '#00804C', 'dash' => '', 'marker' => 'circle'],
                        ['label' => 'Diastolic', 'values' => $rows->pluck('value_secondary')->map(fn ($value): ?float => $value === null ? null : (float) $value)->all(), 'color' => '#1E488F', 'dash' => '6 4', 'marker' => 'square'],
                    ]
                    : [[
                        'label' => $label,
                        'values' => $rows->pluck('value_primary')->map(fn ($value): float => (float) $value)->all(),
                        'color' => '#00804C',
                        'dash' => '',
                        'marker' => 'circle',
                    ]];

                $tableColumns = match ($type) {
                    'blood_glucose' => [
                        'Context' => $rows->map(fn (HealthMeasurement $row): string => HealthMeasurement::GLUCOSE_CONTEXTS[$row->measurement_context] ?? 'Not recorded')->all(),
                        'Meal context' => $rows->map(fn (HealthMeasurement $row): string => HealthMeasurement::MEAL_CONTEXTS[$row->meal_context] ?? 'Not recorded')->all(),
                    ],
                    'blood_pressure' => ['Context' => $rows->map(fn (HealthMeasurement $row): string => HealthMeasurement::ACTIVITY_CONTEXTS[$row->measurement_context] ?? 'Not recorded')->all()],
                    'heart_rate' => ['Context' => $rows->map(fn (HealthMeasurement $row): string => HealthMeasurement::ACTIVITY_CONTEXTS[$row->measurement_context] ?? 'Not recorded')->all()],
                    default => [],
                };

                return [
                    'type' => $type,
                    'title' => ucwords($label).' Trend',
                    'description' => "Your recorded {$label} measurements over time.",
                    'axis_label' => "{$label} ({$unit})",
                    'unit' => $unit,
                    'dates' => $dates->all(),
                    'series' => $series,
                    'theme_series' => true,
                    'table_columns' => $tableColumns,
                    'row_count' => $rows->count(),
                    'has_trend' => $dates->unique()->count() >= 2,
                    'suppress_empty_message' => true,
                ];
            })
            ->all();

        return view('health-trends.index', [
            'filters' => $filters,
            'charts' => $charts,
            'latestMeasurements' => $latestMeasurements,
            'hasAnyMeasurements' => $user->healthMeasurements()->exists(),
            'hasMeasurementsInRange' => $measurements->isNotEmpty(),
            'unreadNotificationCount' => $user->inAppNotifications()->whereNull('read_at')->count(),
        ]);
    }
}
