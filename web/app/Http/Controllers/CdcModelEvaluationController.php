<?php

namespace App\Http\Controllers;

use App\Services\CdcEvaluationResults;
use Illuminate\View\View;

class CdcModelEvaluationController extends Controller
{
    public function index(CdcEvaluationResults $evaluationResults): View
    {
        $results = $evaluationResults->results();
        $datasetPath = config('cdc_evaluation.dataset_path');

        return view('admin.cdc-model-evaluation', [
            'results' => $results,
            'datasetAudit' => $results['dataset']['audit'] ?? $evaluationResults->audit(),
            'datasetLoaded' => is_string($datasetPath) && is_file($datasetPath),
        ]);
    }
}
