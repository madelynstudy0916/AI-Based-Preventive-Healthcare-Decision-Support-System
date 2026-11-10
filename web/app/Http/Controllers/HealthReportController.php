<?php

namespace App\Http\Controllers;

use App\Models\HealthMeasurement;
use App\Models\PredictionResult;
use App\Support\DisplayTime;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class HealthReportController extends Controller
{
    public function index(Request $request): View
    {
        $data = $this->reportData($request, false);

        if ($data['hasDateRange']) {
            $key = $this->historyKey($data['startDate'], $data['endDate']);
            $history = $request->session()->get('health_report_history', []);
            $history[$key] ??= [
                'start_date' => $data['startDate'],
                'end_date' => $data['endDate'],
                'generated_at' => $data['generatedAt']->toIso8601String(),
            ];
            $request->session()->put('health_report_history', $history);
            $data['generatedAt'] = Carbon::parse($history[$key]['generated_at']);
        }

        return view('health-reports.index', $data);
    }

    public function history(Request $request): View
    {
        $history = collect($request->session()->get('health_report_history', []))
            ->sortByDesc('generated_at')
            ->values();

        return view('health-reports.history', ['reports' => $history]);
    }

    public function download(Request $request): Response
    {
        $data = $this->reportData($request, true);
        $key = $this->historyKey($data['startDate'], $data['endDate']);
        $report = $request->session()->get('health_report_history', [])[$key] ?? null;
        abort_unless(is_array($report), 404);
        $data['generatedAt'] = Carbon::parse($report['generated_at']);

        return Pdf::loadView('health-reports.pdf', $data)
            ->download("health-report-{$data['startDate']}-to-{$data['endDate']}.pdf");
    }

    /**
     * @return array{
     *     latestMeasurements: Collection,
     *     latestValues: Collection,
     *     changes: array<int, string>,
     *     latestAssessment: ?PredictionResult,
     *     startDate: ?string,
     *     endDate: ?string,
     *     hasDateRange: bool,
     *     generatedAt: Carbon
     * }
     */
    private function reportData(Request $request, bool $requireDateRange): array
    {
        $validated = $request->validate([
            'start_date' => [
                $requireDateRange ? 'required' : 'nullable',
                'required_with:end_date',
                'date_format:Y-m-d',
            ],
            'end_date' => [
                $requireDateRange ? 'required' : 'nullable',
                'required_with:start_date',
                'date_format:Y-m-d',
            ],
        ]);
        $startDate = $validated['start_date'] ?? null;
        $endDate = $validated['end_date'] ?? null;
        $hasDateRange = $startDate !== null && $endDate !== null;

        if ($hasDateRange && $startDate > $endDate) {
            throw ValidationException::withMessages([
                'start_date' => 'The start date must be on or before the end date.',
                'end_date' => 'The end date must be on or after the start date.',
            ]);
        }

        $measurements = collect();
        $latestMeasurements = collect(HealthMeasurement::TYPES)->mapWithKeys(fn (string $type) => [$type => null]);
        $latestValues = collect(HealthMeasurement::TYPES)->mapWithKeys(fn (string $type) => [$type => null]);
        $changes = [];
        $latestAssessment = null;
        if ($hasDateRange) {
            $user = $request->user();
            $measurements = $user->healthMeasurements()
                ->where('measured_at', '>=', DisplayTime::localDayStartUtc($startDate))
                ->where('measured_at', '<', DisplayTime::localDayEndExclusiveUtc($endDate))
                ->orderBy('measured_at')
                ->orderBy('id')
                ->get();

            foreach (HealthMeasurement::TYPES as $type) {
                $rows = $measurements->where('measurement_type', $type)->values();
                $latestMeasurements[$type] = $rows->last();
                if ($rows->isNotEmpty()) {
                    $latest = $rows->last();
                    $latestValues[$type] = $type === 'blood_pressure'
                        ? $this->formatValue($latest->value_primary).' / '.$this->formatValue($latest->value_secondary)
                        : $this->formatValue($latest->value_primary);
                }
                if ($rows->isEmpty()) {
                    $changes[] = 'No '.strtolower(HealthMeasurement::LABELS[$type]).' readings were recorded during this period.';
                } elseif ($rows->count() > 1) {
                    $first = $rows->first();
                    $last = $rows->last();
                    $difference = (float) $last->value_primary - (float) $first->value_primary;
                    if ($type === 'blood_pressure' && $first->value_secondary !== null && $last->value_secondary !== null) {
                        $changes[] = 'Blood pressure changed from '.$this->formatValue($first->value_primary).' / '.$this->formatValue($first->value_secondary).' to '.$this->formatValue($last->value_primary).' / '.$this->formatValue($last->value_secondary).' mmHg.';
                    } elseif ($difference > 0) {
                        $changes[] = HealthMeasurement::LABELS[$type].' increased from '.$this->formatValue($first->value_primary).' '.$last->unit.' to '.$this->formatValue($last->value_primary).' '.$last->unit.'.';
                    } elseif ($difference < 0) {
                        $changes[] = HealthMeasurement::LABELS[$type].' decreased from '.$this->formatValue($first->value_primary).' '.$last->unit.' to '.$this->formatValue($last->value_primary).' '.$last->unit.'.';
                    } else {
                        $changes[] = HealthMeasurement::LABELS[$type].' remained at '.$this->formatValue($last->value_primary).' '.$last->unit.'.';
                    }
                }
            }

            $latestAssessment = $user->predictionResults()
                ->where('assessment_date', '>=', DisplayTime::localDayStartUtc($startDate))
                ->where('assessment_date', '<', DisplayTime::localDayEndExclusiveUtc($endDate))
                ->latest('assessment_date')->latest('id')->first();
        }

        return [
            'latestMeasurements' => $latestMeasurements,
            'latestValues' => $latestValues,
            'changes' => $changes,
            'latestAssessment' => $latestAssessment,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'hasDateRange' => $hasDateRange,
            'generatedAt' => now(),
        ];
    }

    private function historyKey(string $startDate, string $endDate): string
    {
        return sha1($startDate.'|'.$endDate);
    }

    private function formatValue(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
