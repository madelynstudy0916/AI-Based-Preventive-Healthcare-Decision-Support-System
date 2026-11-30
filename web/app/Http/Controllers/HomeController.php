<?php

namespace App\Http\Controllers;

use App\Support\HealthRecordSummary;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $recentRecords = $user->healthRecords()
            ->with(['predictionResults' => fn ($query) => $query->where('user_id', $user->id)
                ->select(['id', 'user_id', 'health_record_id', 'model_name', 'input_snapshot'])])
            ->orderByRaw('COALESCE(measured_at, assessment_date) DESC')
            ->latest('id')
            ->limit(3)
            ->get();
        $recordSummaries = $recentRecords->mapWithKeys(fn ($record) => [$record->id => HealthRecordSummary::forRecord($record)]);

        return view('home', [
            'user' => $user,
            'latestRecord' => $recentRecords->first(),
            'recentRecords' => $recentRecords,
            'recordSummaries' => $recordSummaries,
            'latestRecordSummary' => $recentRecords->isEmpty() ? null : $recordSummaries[$recentRecords->first()->id],
            'recordCount' => $user->healthRecords()->count(),
        ]);
    }
}
