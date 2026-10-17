<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfilePreferenceController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.preferences', [
            'user' => $request->user(),
            'foodPatterns' => User::FOOD_PATTERNS,
            'movementInterests' => User::MOVEMENT_INTERESTS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'food_pattern' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(User::FOOD_PATTERNS)),
            ],
            'movement_interest' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(User::MOVEMENT_INTERESTS)),
            ],
            'health_update_reminders_enabled' => ['sometimes', 'boolean'],
        ]);

        $request->user()->update($validated);

        return redirect()
            ->route('profile.preferences.edit')
            ->with('status', 'Your preferences have been saved.');
    }
}
