<?php

namespace App\Http\Controllers;

use App\Services\BoundedCdcEvaluationResults;
use App\Services\CdcAssessmentMode;
use App\Services\CdcEvaluationResults;
use App\Services\LifestyleEvaluationResults;
use Illuminate\View\View;

class CdcModelEvaluationController extends Controller
{
    public function index(CdcEvaluationResults $evaluationResults, LifestyleEvaluationResults $lifestyleResults, BoundedCdcEvaluationResults $boundedResults, CdcAssessmentMode $mode): View
    {
        $results = $evaluationResults->results();
        $datasetPath = config('cdc_evaluation.dataset_path');

        return view('admin.cdc-model-evaluation', [
            'boundedResults' => $boundedResults->results(),
            'lifestyleActive' => $mode->usesLifestyle(),
            'lifestyleResults' => $lifestyleResults->results(),
            'results' => $results,
            'datasetAudit' => $results['dataset']['audit'] ?? $evaluationResults->audit(),
            'datasetLoaded' => is_string($datasetPath) && is_file($datasetPath),
        ]);
    }
}
