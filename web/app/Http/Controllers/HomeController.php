<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $recentRecords = $user->healthRecords()
            ->orderByRaw('COALESCE(measured_at, assessment_date) DESC')
            ->latest('id')
            ->limit(3)
            ->get();

        return view('home', [
            'user' => $user,
            'latestRecord' => $recentRecords->first(),
            'recentRecords' => $recentRecords,
            'recordCount' => $user->healthRecords()->count(),
        ]);
    }
}
