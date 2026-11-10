<?php

namespace App\Http\Controllers;

use App\Services\CdcAssessmentMode;
use App\Services\CdcLifestyleAssessment;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;

class AssessmentController extends Controller
{
    public function __construct(
        private readonly PredictionController $legacy,
        private readonly CdcLifestyleController $lifestyle,
        private readonly CdcAssessmentMode $mode,
        private readonly Container $container,
    ) {}

    public function create(Request $request): mixed
    {
        return $this->dispatch('create', $request);
    }

    public function review(Request $request): mixed
    {
        return $this->dispatch('review', $request);
    }

    public function store(Request $request): mixed
    {
        return $this->dispatch('store', $request);
    }

    public function reviewDraft(Request $request): mixed
    {
        return $this->dispatch('reviewDraft', $request);
    }

    public function show(Request $request, int $predictionResult): mixed
    {
        $record = $request->user()->predictionResults()
            ->whereHas('healthRecord', fn ($query) => $query->where('user_id', $request->user()->id))
            ->findOrFail($predictionResult, ['id', 'model_name']);
        $controller = $record->model_name === CdcLifestyleAssessment::MODEL ? $this->lifestyle : $this->legacy;

        return $this->container->call([$controller, 'show'], ['request' => $request, 'predictionResult' => $predictionResult]);
    }

    private function dispatch(string $action, Request $request): mixed
    {
        return $this->container->call([$this->mode->usesLifestyle() ? $this->lifestyle : $this->legacy, $action], ['request' => $request]);
    }
}
