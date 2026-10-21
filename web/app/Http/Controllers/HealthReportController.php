<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ModelSelection;
use App\Support\DisplayTime;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class HealthReportController extends Controller
{
    public function index(Request $request, ModelSelection $modelSelection): View
    {
        return view('health-reports.index', $this->reportData($request, false, $modelSelection));
    }

    public function download(Request $request, ModelSelection $modelSelection): Response
    {
        $data = $this->reportData($request, true, $modelSelection);

        return Pdf::loadView('health-reports.pdf', $data)
            ->download("health-report-{$data['startDate']}-to-{$data['endDate']}.pdf");
    }

    /**
     * @return array{
     *     records: Collection,
     *     startDate: ?string,
     *     endDate: ?string,
     *     hasDateRange: bool,
     *     generatedAt: Carbon,
     *     isDemoAccount: bool
     * }
     */
    private function reportData(Request $request, bool $requireDateRange, ModelSelection $modelSelection): array
    {
        $selectedModel = $modelSelection->requireResults()['selection']['selected_model'];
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

        $records = collect();
        if ($hasDateRange) {
            $user = $request->user();
            $records = $user->healthRecords()
                ->with([
                    'predictionResults' => fn ($query) => $query
                        ->where('user_id', $user->id)
                        ->where('model_name', $selectedModel),
                ])
                ->where('assessment_date', '>=', DisplayTime::localDayStartUtc($startDate))
                ->where('assessment_date', '<', DisplayTime::localDayEndExclusiveUtc($endDate))
                ->orderBy('assessment_date')
                ->orderBy('id')
                ->get();
        }

        return [
            'records' => $records,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'hasDateRange' => $hasDateRange,
            'generatedAt' => now(),
            'isDemoAccount' => $request->user()->email === User::DEMO_ACCOUNT_EMAIL,
        ];
    }
}
