<?php

namespace App\Http\Controllers;

use App\Services\AdminDashboardData;
use App\Services\EducationalArticleReviewSummary;
use App\Support\DisplayTime;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(Request $request, AdminDashboardData $data, EducationalArticleReviewSummary $feedback): View|JsonResponse
    {
        $validated = $request->validate([
            'period' => ['sometimes', 'string', Rule::in(array_keys(AdminDashboardData::PERIODS))],
        ]);
        $activity = $data->activity($validated['period'] ?? '7d');

        if ($request->wantsJson()) {
            return response()->json([
                'period' => $activity['period'],
                'range' => $activity['range'],
                'registrations' => $activity['registrations'],
                'assessments' => $activity['assessments'],
                'chart' => view('admin.partials.registration-chart', compact('activity'))->render(),
            ])->header('Cache-Control', 'private, no-store');
        }

        return view('admin.dashboard', [...$data->overview($feedback), 'activity' => $activity]);
    }

    public function report(Request $request, AdminDashboardData $data, EducationalArticleReviewSummary $feedback)
    {
        $validated = $request->validate([
            'period' => ['required', 'string', Rule::in(array_keys(AdminDashboardData::PERIODS))],
        ]);
        $activity = $data->activity($validated['period']);
        $dashboard = $data->overview($feedback);
        $generatedAt = Carbon::now(config('app.display_timezone'));
        $periodLabels = ['today' => 'Today', '7d' => 'Last 7 Days', '30d' => 'Last 30 Days'];

        return Pdf::loadView('admin.dashboard-report', [
            'overview' => array_intersect_key($dashboard, array_flip([
                'totalUsers', 'newUsersToday', 'totalArticles', 'publishedArticles', 'draftArticles',
                'publishedToday', 'engagedUsers', 'categories',
            ])),
            'activity' => $activity,
            'periodLabel' => $periodLabels[$activity['period']],
            'startDate' => Carbon::parse($activity['start_date'], config('app.display_timezone'))->format('j F Y'),
            'endDate' => Carbon::parse($activity['end_date'], config('app.display_timezone'))->format('j F Y'),
            'generatedAtLabel' => DisplayTime::format($generatedAt, 'j F Y, g:i A').' MYT',
        ])->download('carepulse-admin-report-'.$activity['period'].'-'.$activity['start_date'].'-to-'.$activity['end_date'].'.pdf');
    }
}
