<?php

namespace App\Http\Controllers;

use App\Services\PersonalisedRecommendationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RecommendationController extends Controller
{
    public function index(Request $request, PersonalisedRecommendationService $recommendations): View
    {
        $recommendation = $recommendations->generateFor($request->user());

        return view('recommendations.index', [
            'recommendation' => $recommendation,
            'prediction' => $recommendation?->predictionResult,
            'unreadNotificationCount' => $request->user()->inAppNotifications()->whereNull('read_at')->count(),
        ]);
    }
}
