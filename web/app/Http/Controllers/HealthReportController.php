<?php

namespace App\Http\Controllers;

use App\Models\HealthMeasurement;
use App\Models\HealthReport;
use App\Models\PredictionResult;
use App\Support\DisplayTime;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class HealthReportController extends Controller
{
    public const REPORT_TYPES = [
        'personal_summary' => [
            'title' => 'Personal Health Summary',
            'description' => 'A concise overview of your latest recorded measurements and estimated risk.',
        ],
        'progress_monitoring' => [
            'title' => 'Health Progress & Monitoring',
            'description' => 'Review recorded measurements and assessments across a selected period.',
        ],
        'consultation_summary' => [
            'title' => 'Health Consultation Summary',
            'description' => 'Prepare dated health information for discussion with a healthcare professional.',
        ],
    ];

    public function index(Request $request): View
    {
        $today = DisplayTime::format(now(), 'Y-m-d');
        $data = [
            'reportTypes' => self::REPORT_TYPES,
            'reportType' => 'personal_summary',
            'startDate' => $today,
            'endDate' => $today,
            'hasDateRange' => false,
            'healthReport' => null,
        ];

        if ($request->query->has('start_date') || $request->query->has('end_date') || $request->query->has('report_type')) {
            $validated = $request->validate([
                'report_type' => ['nullable', 'string', Rule::in(array_keys(self::REPORT_TYPES))],
                'start_date' => ['required', 'date_format:Y-m-d'],
                'end_date' => ['required', 'date_format:Y-m-d'],
            ]);
            $type = $validated['report_type'] ?? 'personal_summary';
            $this->validateDateOrder($validated['start_date'], $validated['end_date']);

            $candidate = $this->makeReportData($request, $type, $validated['start_date'], $validated['end_date']);
            $report = $request->user()->healthReports()->firstOrCreate(
                [
                    'start_date' => $validated['start_date'],
                    'end_date' => $validated['end_date'],
                    'report_type' => $type,
                ],
                [
                    'generated_at' => $candidate['generatedAt'],
                    'report_snapshot' => $candidate['snapshot'],
                ],
            );

            // Eloquent's createOrFirst handles a unique-index race by loading
            // the row that won the insert, preserving the original snapshot.
            $data = $this->dataFromReport($report);
            $data['reportTypes'] = self::REPORT_TYPES;
            $data['healthReport'] = $report;
        }

        return view('health-reports.index', $data);
    }

    public function show(Request $request, int $healthReport): View
    {
        $report = $this->ownedReport($request, $healthReport);

        return view('health-reports.index', [
            ...$this->dataFromReport($report),
            'reportTypes' => self::REPORT_TYPES,
            'healthReport' => $report,
        ]);
    }

    public function history(Request $request): View
    {
        $reports = $request->user()->healthReports()
            ->latest('generated_at')->latest('id')->get();

        return view('health-reports.history', [
            'reports' => $reports,
            'reportTitles' => collect(self::REPORT_TYPES)->map(fn (array $type) => $type['title']),
        ]);
    }

    public function download(Request $request, int $healthReport): Response
    {
        return $this->downloadReport($this->ownedReport($request, $healthReport));
    }

    public function downloadForPeriod(Request $request): Response
    {
        $validated = $request->validate([
            'report_type' => ['nullable', 'string', Rule::in(array_keys(self::REPORT_TYPES))],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d'],
        ]);
        $this->validateDateOrder($validated['start_date'], $validated['end_date']);

        $query = $request->user()->healthReports()
            ->where('start_date', $validated['start_date'])
            ->where('end_date', $validated['end_date']);

        // Old period-only links resolve only to an explicitly legacy row.
        // They never guess among multiple typed reports.
        if (isset($validated['report_type'])) {
            $query->where('report_type', $validated['report_type']);
        } else {
            $query->whereNull('report_type');
        }

        return $this->downloadReport($query->firstOrFail());
    }

    private function downloadReport(HealthReport $report): Response
    {
        return Pdf::loadView('health-reports.pdf', $this->dataFromReport($report))
            ->download("health-report-{$report->start_date}-to-{$report->end_date}.pdf");
    }

    private function ownedReport(Request $request, int $reportId): HealthReport
    {
        return $request->user()->healthReports()->findOrFail($reportId);
    }

    private function validateDateOrder(string $startDate, string $endDate): void
    {
        if ($startDate > $endDate) {
            throw ValidationException::withMessages([
                'start_date' => 'The start date must be on or before the end date.',
                'end_date' => 'The end date must be on or after the start date.',
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function makeReportData(Request $request, string $type, string $startDate, string $endDate): array
    {
        $user = $request->user();
        $periodStart = DisplayTime::localDayStartUtc($startDate);
        $periodEnd = DisplayTime::localDayEndExclusiveUtc($endDate);
        $periodMeasurements = $user->healthMeasurements()
            ->where('measured_at', '>=', $periodStart)
            ->where('measured_at', '<', $periodEnd)
            ->orderBy('measured_at')->orderBy('id')->get();
        $latestMeasurements = collect(HealthMeasurement::TYPES)->mapWithKeys(function (string $kind) use ($user, $type, $periodStart, $periodEnd) {
            $query = $user->healthMeasurements()->where('measurement_type', $kind);
            if ($type !== 'personal_summary') {
                $query->where('measured_at', '>=', $periodStart)->where('measured_at', '<', $periodEnd);
            }
            $measurement = $query->latest('measured_at')->latest('id')->first();

            return [$kind => $measurement ? $this->measurementSnapshot($measurement) : null];
        })->all();

        $measurementRows = $type === 'personal_summary'
            ? collect($latestMeasurements)->filter()->values()->all()
            : $periodMeasurements->map(fn (HealthMeasurement $measurement) => $this->measurementSnapshot($measurement))->all();
        $changes = $type === 'personal_summary' ? [] : $this->measurementChanges($periodMeasurements);

        $recordCount = $user->healthRecords()
            ->where('assessment_date', '>=', $periodStart)->where('assessment_date', '<', $periodEnd)->count();
        $assessmentQuery = $user->predictionResults()->with('healthRecord');
        if ($type !== 'personal_summary') {
            $assessmentQuery->where('assessment_date', '>=', $periodStart)->where('assessment_date', '<', $periodEnd);
        }
        $assessments = $assessmentQuery->orderBy('assessment_date')->orderBy('id')->get();
        $assessmentRows = $assessments->map(fn (PredictionResult $assessment) => $this->assessmentSnapshot($assessment))->all();
        $latestAssessment = $assessmentRows === [] ? null : $assessmentRows[array_key_last($assessmentRows)];

        $snapshot = [
            'report_type' => $type,
            'measurements' => $measurementRows,
            'latest_measurements' => $latestMeasurements,
            'changes' => $changes,
            'health_record_count' => $recordCount,
            'assessment_count' => count($assessmentRows),
            'assessments' => $assessmentRows,
            'latest_assessment' => $latestAssessment,
        ];

        return [
            ...$this->presentSnapshot($snapshot, $startDate, $endDate, now(), false),
            'snapshot' => $snapshot,
        ];
    }

    private function measurementSnapshot(HealthMeasurement $measurement): array
    {
        $value = $measurement->measurement_type === 'blood_pressure'
            ? $this->formatValue($measurement->value_primary).' / '.$this->formatValue($measurement->value_secondary)
            : $this->formatValue($measurement->value_primary);

        return [
            'type' => $measurement->measurement_type,
            'label' => $measurement->label(),
            'value' => $value,
            'value_primary' => (float) $measurement->value_primary,
            'value_secondary' => $measurement->value_secondary === null ? null : (float) $measurement->value_secondary,
            'unit' => $measurement->unit,
            'measured_at' => $measurement->measured_at->toIso8601String(),
        ];
    }

    private function assessmentSnapshot(PredictionResult $assessment): array
    {
        return [
            'id' => $assessment->id,
            'risk_label' => $assessment->estimatedRiskLabel(),
            'assessment_date' => $assessment->assessment_date->toIso8601String(),
            'model_label' => $assessment->modelLabel(),
            'model_name' => $assessment->model_name,
            'model_version' => $assessment->model_version,
            'model_score' => $assessment->model_score,
            'probability' => $assessment->probability_of_outcome_1,
            'artifact_id' => $assessment->artifact_id,
            'dataset_identifier' => $assessment->dataset_identifier,
            'classification_threshold' => $assessment->classification_threshold,
            'features' => $assessment->featureNames(),
            'lifestyle_measurements' => $assessment->lifestyleMeasurements(),
        ];
    }

    private function measurementChanges($measurements): array
    {
        $changes = [];
        foreach (HealthMeasurement::TYPES as $type) {
            $rows = $measurements->where('measurement_type', $type)->values();
            if ($rows->isEmpty()) {
                $changes[] = 'No '.strtolower(HealthMeasurement::LABELS[$type]).' readings were recorded during this period.';

                continue;
            }
            if ($rows->count() < 2 || $rows->pluck('measured_at')->unique()->count() < 2) {
                continue;
            }
            $first = $rows->first();
            $last = $rows->last();
            if ($type === 'blood_pressure') {
                $changes[] = 'Blood pressure changed from '.$this->formatValue($first->value_primary).' / '.$this->formatValue($first->value_secondary).' to '.$this->formatValue($last->value_primary).' / '.$this->formatValue($last->value_secondary).' mmHg.';

                continue;
            }
            $a = (float) $first->value_primary;
            $b = (float) $last->value_primary;
            if ($b > $a) {
                $changes[] = HealthMeasurement::LABELS[$type].' increased from '.$this->formatValue($a).' '.$first->unit.' to '.$this->formatValue($b).' '.$last->unit.'.';
            } elseif ($b < $a) {
                $changes[] = HealthMeasurement::LABELS[$type].' decreased from '.$this->formatValue($a).' '.$first->unit.' to '.$this->formatValue($b).' '.$last->unit.'.';
            } else {
                $changes[] = HealthMeasurement::LABELS[$type].' remained at '.$this->formatValue($b).' '.$last->unit.'.';
            }
        }

        return $changes;
    }

    /** @return array<string, mixed> */
    private function dataFromReport(HealthReport $report): array
    {
        $snapshot = $report->report_snapshot ?? [];

        return $this->presentSnapshot(
            $snapshot,
            $report->start_date,
            $report->end_date,
            $report->generated_at,
            $report->report_type === null,
        );
    }

    /** @return array<string, mixed> */
    private function presentSnapshot(array $snapshot, string $start, string $end, Carbon $generatedAt, bool $legacy): array
    {
        $type = $legacy ? null : ($snapshot['report_type'] ?? null);
        $title = $legacy ? 'Legacy Report' : (self::REPORT_TYPES[$type]['title'] ?? self::REPORT_TYPES['personal_summary']['title']);
        $measurements = $snapshot['measurements'] ?? array_values(array_filter($snapshot['latest_measurements'] ?? []));
        $history = array_values($snapshot['assessments'] ?? array_filter([$snapshot['latest_assessment'] ?? null]));
        $latestHistoryAssessment = $history === [] ? null : $history[array_key_last($history)];
        $charts = $this->chartData($measurements);
        $comparisons = $this->assessmentComparison($history);

        return [
            'reportType' => $type,
            'reportTitle' => $title,
            'isLegacy' => $legacy,
            'startDate' => $start,
            'endDate' => $end,
            'generatedAt' => $generatedAt,
            'hasDateRange' => true,
            'measurements' => $measurements,
            'latestMeasurements' => $snapshot['latest_measurements'] ?? [],
            'changes' => $snapshot['changes'] ?? [],
            'healthRecordCount' => $snapshot['health_record_count'] ?? null,
            'assessmentCount' => $snapshot['assessment_count'] ?? count($history),
            'assessmentHistory' => array_values($history),
            'latestAssessment' => $snapshot['latest_assessment'] ?? $latestHistoryAssessment,
            'charts' => $charts,
            'assessmentComparison' => $comparisons,
        ];
    }

    private function chartData(array $measurements): array
    {
        $charts = [];
        foreach (HealthMeasurement::TYPES as $type) {
            $rows = collect($measurements)->where('type', $type)->values();
            if ($rows->count() < 2) {
                continue;
            }
            $series = $type === 'blood_pressure'
                ? [
                    ['label' => 'Systolic', 'values' => $rows->pluck('value_primary')->all(), 'color' => '#00804C', 'dash' => '', 'marker' => 'circle'],
                    ['label' => 'Diastolic', 'values' => $rows->pluck('value_secondary')->all(), 'color' => '#1E488F', 'dash' => '6 4', 'marker' => 'square'],
                ]
                : [[
                    'label' => HealthMeasurement::LABELS[$type],
                    'values' => $rows->pluck('value_primary')->all(),
                    'color' => '#00804C', 'dash' => '', 'marker' => 'circle',
                ]];
            $charts[] = [
                'type' => $type,
                'title' => HealthMeasurement::LABELS[$type].' Trend',
                'description' => 'Recorded values across the selected period. Changes are descriptive and do not establish clinical improvement or deterioration.',
                'axis_label' => HealthMeasurement::LABELS[$type].' ('.HealthMeasurement::UNITS[$type].')',
                'unit' => HealthMeasurement::UNITS[$type],
                'dates' => $rows->pluck('measured_at')->all(),
                'series' => $series,
                'theme_series' => true,
                'table_columns' => [],
                'row_count' => $rows->count(),
                'has_trend' => true,
                'show_chart' => true,
            ];
        }

        return $charts;
    }

    private function assessmentComparison(array $history): string
    {
        $comparableGroups = collect($history)
            ->filter(fn (array $row) => filled($row['model_name'] ?? null) && filled($row['model_version'] ?? null))
            ->groupBy(fn (array $row) => json_encode([
                $row['model_name'], $row['model_version'], $row['artifact_id'] ?? null,
                $row['dataset_identifier'] ?? null, $row['classification_threshold'] ?? null,
                $row['features'] ?? [],
            ], JSON_THROW_ON_ERROR))
            ->filter(fn ($rows) => $rows->count() > 1)
            ->sortByDesc(fn ($rows) => $rows->count());
        $comparable = $comparableGroups->first();
        if ($comparable === null) {
            return 'Assessments are shown chronologically. There are not enough assessments from a comparable recorded model configuration to summarize a risk-label trend.';
        }
        $labels = $comparable->pluck('risk_label')->unique();

        return $labels->count() === 1
            ? 'The estimated risk label stayed the same across '.$comparable->count().' assessments from the same recorded model configuration.'
            : 'Estimated risk labels varied across '.$comparable->count().' assessments from the same recorded model configuration. This is a summary of model outputs, not a clinical conclusion.';
    }

    private function formatValue(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
