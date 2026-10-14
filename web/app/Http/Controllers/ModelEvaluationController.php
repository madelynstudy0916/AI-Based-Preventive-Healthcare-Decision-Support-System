<?php

namespace App\Http\Controllers;

use App\Services\ModelSelection;
use Illuminate\View\View;

class ModelEvaluationController extends Controller
{
    public function index(ModelSelection $modelSelection): View
    {
        $results = $modelSelection->results();

        return view('admin.model-evaluation', [
            'results' => $results,
            'modelLabels' => [
                'logistic_regression' => 'Logistic Regression',
                'random_forest' => 'Random Forest',
            ],
            'modelVersion' => config('services.ml_api.model_version'),
        ]);
    }
}
