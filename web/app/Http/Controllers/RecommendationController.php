<?php

namespace App\Http\Controllers;

use App\Services\PersonalisedRecommendationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RecommendationController extends Controller
{
    public function index(Request $request, PersonalisedRecommendationService $recommendations): View
    {
        $prediction = null;
        if ($request->filled('prediction_result')) {
            $prediction = $request->user()->predictionResults()
                ->whereHas('healthRecord', fn ($query) => $query->where('user_id', $request->user()->id))
                ->findOrFail($request->integer('prediction_result'));
        }

        $recommendation = $recommendations->generateFor($request->user(), $prediction);

        return view('recommendations.index', [
            'recommendation' => $recommendation,
            'prediction' => $recommendation?->predictionResult,
            'unreadNotificationCount' => $request->user()->inAppNotifications()->whereNull('read_at')->count(),
        ]);
    }
}
