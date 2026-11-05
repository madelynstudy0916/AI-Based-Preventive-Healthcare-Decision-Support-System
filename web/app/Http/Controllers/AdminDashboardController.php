<?php

namespace App\Http\Controllers;

use App\Services\AdminDashboardData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(Request $request, AdminDashboardData $data): View|JsonResponse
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

        return view('admin.dashboard', [...$data->overview(), 'activity' => $activity]);
    }
}
