<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class HealthRecordController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $records = $user
            ->healthRecords()
            ->with([
                'predictionResults' => fn ($query) => $query->where('user_id', $user->id),
            ])
            ->latest('assessment_date')
            ->paginate(20);

        return view('health-records.index', ['records' => $records]);
    }
}
