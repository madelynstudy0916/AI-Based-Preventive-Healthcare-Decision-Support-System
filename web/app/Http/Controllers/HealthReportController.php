<?php

namespace App\Http\Controllers;

use App\Models\HealthMeasurement;
use App\Models\HealthReport;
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
            $report = $request->user()->healthReports()->firstOrCreate(
                [
                    'start_date' => $data['startDate'],
                    'end_date' => $data['endDate'],
                ],
                [
                    'generated_at' => $data['generatedAt'],
                    'report_snapshot' => $this->snapshotFromData($data),
                ],
            );

            $data = $this->dataFromReport($report);
            $data['healthReport'] = $report;
        }

        return view('health-reports.index', $data);
    }

    public function show(Request $request, int $healthReport): View
    {
        $report = $this->ownedReport($request, $healthReport);

        return view('health-reports.index', [
            ...$this->dataFromReport($report),
            'healthReport' => $report,
        ]);
    }

    public function history(Request $request): View
    {
        $reports = $request->user()->healthReports()
            ->latest('generated_at')
            ->latest('id')
            ->get();

        return view('health-reports.history', ['reports' => $reports]);
    }

    public function download(Request $request, int $healthReport): Response
    {
        $report = $this->ownedReport($request, $healthReport);

        return $this->downloadReport($report);
    }

    public function downloadForPeriod(Request $request): Response
    {
        $validated = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d'],
        ]);
        abort_if($validated['start_date'] > $validated['end_date'], 404);

        $report = $request->user()->healthReports()
            ->where('start_date', $validated['start_date'])
            ->where('end_date', $validated['end_date'])
            ->firstOrFail();

        return $this->downloadReport($report);
    }

    private function downloadReport(HealthReport $report): Response
    {
        $data = $this->dataFromReport($report);

        return Pdf::loadView('health-reports.pdf', $data)
            ->download("health-report-{$report->start_date}-to-{$report->end_date}.pdf");
    }

    /**
     * @return array{
     *     latestMeasurements: array<string, array<string, string>|null>,
     *     latestValues: array<string, string|null>,
     *     changes: array<int, string>,
     *     latestAssessment: array<string, mixed>|null,
     *     startDate: ?string,
     *     endDate: ?string,
     *     hasDateRange: bool,
     *     generatedAt: Carbon
     * }
     */
    private function dataFromReport(HealthReport $report): array
    {
        $snapshot = $report->report_snapshot;

        return [
            'latestMeasurements' => $snapshot['latest_measurements'] ?? [],
            'latestValues' => [],
            'changes' => $snapshot['changes'] ?? [],
            'latestAssessment' => $snapshot['latest_assessment'] ?? null,
            'startDate' => $report->start_date,
            'endDate' => $report->end_date,
            'hasDateRange' => true,
            'generatedAt' => $report->generated_at,
        ];
    }

    private function ownedReport(Request $request, int $reportId): HealthReport
    {
        return $request->user()->healthReports()->findOrFail($reportId);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function snapshotFromData(array $data): array
    {
        $latestMeasurements = [];
        foreach (HealthMeasurement::TYPES as $type) {
            $measurement = $data['latestMeasurements'][$type] ?? null;
            $latestMeasurements[$type] = $measurement === null ? null : [
                'value' => $data['latestValues'][$type],
                'unit' => $measurement->unit,
                'measured_at' => $measurement->measured_at->toIso8601String(),
            ];
        }

        $assessment = $data['latestAssessment'];
        $latestAssessment = $assessment === null ? null : [
            'id' => $assessment->id,
            'risk_label' => $assessment->estimatedRiskLabel(),
            'assessment_date' => $assessment->assessment_date->toIso8601String(),
        ];

        return [
            'latest_measurements' => $latestMeasurements,
            'changes' => $data['changes'],
            'latest_assessment' => $latestAssessment,
            'generated_at' => $data['generatedAt']->toIso8601String(),
        ];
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

    private function formatValue(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
