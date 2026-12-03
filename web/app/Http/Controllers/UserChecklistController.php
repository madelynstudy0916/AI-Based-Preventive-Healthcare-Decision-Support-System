<?php

namespace App\Http\Controllers;

use App\Services\UserChecklist;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserChecklistController extends Controller
{
    public function show(Request $request, UserChecklist $checklist): JsonResponse
    {
        try {
            return response()->json($checklist->forUser($request->user()))->header('Cache-Control', 'private, no-store');
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['message' => 'Your checklist is temporarily unavailable. Please try again.'], 503)->header('Cache-Control', 'private, no-store');
        }
    }
}
