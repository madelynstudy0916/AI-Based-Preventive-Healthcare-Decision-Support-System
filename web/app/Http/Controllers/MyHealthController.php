<?php

namespace App\Http\Controllers;

use App\Models\HealthMeasurement;
use App\Support\DisplayTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MyHealthController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', Rule::in(HealthMeasurement::TYPES)],
            'pulse' => ['nullable', 'integer', 'min:0', 'max:400'],
        ]);
        $timezone = config('app.display_timezone');
        $nowLocal = CarbonImmutable::now($timezone);
        $currentMonth = $nowLocal->startOfMonth();
        $selectedDate = isset($filters['date'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['date'], $timezone)
            : null;
        $month = isset($filters['month'])
            ? CarbonImmutable::createFromFormat('!Y-m', $filters['month'], $timezone)->startOfMonth()
            : ($selectedDate?->startOfMonth() ?? $currentMonth);

        abort_if($selectedDate !== null && $selectedDate->format('Y-m') !== $month->format('Y-m'), 404);

        $selectedDate ??= $month->format('Y-m') === $currentMonth->format('Y-m') ? $nowLocal->startOfDay() : $month;

        $user = $request->user();
        $monthMeasurements = $user->healthMeasurements()
            ->where('measured_at', '>=', DisplayTime::localDayStartUtc($month->format('Y-m-d')))
            ->where('measured_at', '<', DisplayTime::localDayStartUtc($month->addMonth()->format('Y-m-d')))
            ->orderBy('measured_at')
            ->orderBy('id')
            ->get();
        $measurementsByDay = $monthMeasurements->groupBy(
            fn (HealthMeasurement $measurement): string => DisplayTime::format($measurement->measured_at, 'Y-m-d')
        );
        $completedDayCounts = $measurementsByDay->map->count();
        $calendarStart = $month->startOfWeek(CarbonInterface::MONDAY);
        $calendarEnd = $month->endOfMonth()->endOfWeek(CarbonInterface::SUNDAY);
        $calendarDays = [];

        for ($day = $calendarStart; $day <= $calendarEnd; $day = $day->addDay()) {
            $date = $day->format('Y-m-d');
            $calendarDays[] = [
                'date' => $date,
                'day' => $day->day,
                'in_month' => $day->month === $month->month,
                'is_today' => $date === $nowLocal->format('Y-m-d'),
                'measurement_count' => $completedDayCounts->get($date, 0),
            ];
        }

        $currentMonthCount = $month->format('Y-m') === $currentMonth->format('Y-m')
            ? $completedDayCounts->count()
            : $user->healthMeasurements()
                ->where('measured_at', '>=', DisplayTime::localDayStartUtc($currentMonth->format('Y-m-d')))
                ->where('measured_at', '<', DisplayTime::localDayStartUtc($currentMonth->addMonth()->format('Y-m-d')))
                ->get(['measured_at'])
                ->map(fn (HealthMeasurement $measurement): string => DisplayTime::format($measurement->measured_at, 'Y-m-d'))
                ->unique()
                ->count();
        $totalRecordedDays = $user->healthMeasurements()
            ->get(['measured_at'])
            ->map(fn (HealthMeasurement $measurement): string => DisplayTime::format($measurement->measured_at, 'Y-m-d'))
            ->unique()
            ->count();
        $treeStage = match (true) {
            $currentMonthCount === 0 => ['key' => 'seed', 'label' => 'Seed'],
            $currentMonthCount <= 3 => ['key' => 'sprout', 'label' => 'Sprout'],
            $currentMonthCount <= 7 => ['key' => 'small-plant', 'label' => 'Small plant'],
            $currentMonthCount <= 14 => ['key' => 'young-tree', 'label' => 'Young tree'],
            default => ['key' => 'growing-tree', 'label' => 'Growing tree'],
        };
        $selectedMeasurements = $selectedDate === null
            ? collect()
            : $measurementsByDay->get($selectedDate->format('Y-m-d'), collect());
        $earliestAddDate = $nowLocal->startOfDay()->subDays(3);
        $canAddForSelectedDate = $selectedDate !== null
            && $selectedDate >= $earliestAddDate
            && $selectedDate <= $nowLocal->startOfDay()
            && $selectedMeasurements->isEmpty();
        $latestMeasurements = collect(HealthMeasurement::TYPES)
            ->mapWithKeys(fn (string $type): array => [
                $type => $user->healthMeasurements()
                    ->where('measurement_type', $type)
                    ->whereNotNull('value_primary')
                    ->when($type === 'blood_pressure', fn ($query) => $query->whereNotNull('value_secondary'))
                    ->orderByDesc('measured_at')
                    ->orderByDesc('id')
                    ->first(),
            ]);
        $formOpen = $request->boolean('add') || isset($filters['type']);

        return view('health-records.overview', [
            'month' => $month,
            'currentMonth' => $currentMonth,
            'calendarDays' => $calendarDays,
            'currentMonthCount' => $currentMonthCount,
            'totalRecordedDays' => $totalRecordedDays,
            'treeStage' => $treeStage,
            'selectedDate' => $selectedDate,
            'selectedMeasurements' => $selectedMeasurements,
            'canAddForSelectedDate' => $canAddForSelectedDate,
            'datePrefill' => $canAddForSelectedDate && $formOpen ? $selectedDate->format('Y-m-d') : null,
            'formOpen' => $formOpen,
            'measurementType' => $filters['type'] ?? null,
            'pulsePrefill' => ($filters['type'] ?? null) === 'heart_rate' ? ($filters['pulse'] ?? null) : null,
            'latestMeasurements' => $latestMeasurements,
            'hasAnyMeasurements' => $totalRecordedDays > 0,
        ]);
    }
}
