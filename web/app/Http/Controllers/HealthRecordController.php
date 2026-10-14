<?php

namespace App\Http\Controllers;

use App\Services\ModelSelection;
use Illuminate\Http\Request;

class HealthRecordController extends Controller
{
    public function index(Request $request, ModelSelection $modelSelection)
    {
        $user = $request->user();
        $selectedModel = $modelSelection->requireResults()['selection']['selected_model'];
        $records = $user
            ->healthRecords()
            ->with([
                'predictionResults' => fn ($query) => $query
                    ->where('user_id', $user->id)
                    ->where('model_name', $selectedModel),
            ])
            ->latest('assessment_date')
            ->paginate(20);

        return view('health-records.index', ['records' => $records]);
    }
}
