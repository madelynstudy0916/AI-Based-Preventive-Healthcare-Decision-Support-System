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
            'healthGoals' => User::HEALTH_GOALS,
            'foodPatterns' => User::FOOD_PATTERNS,
            'dietaryRestrictions' => User::DIETARY_RESTRICTIONS,
            'movementInterests' => User::MOVEMENT_INTERESTS,
            'exerciseAbilities' => User::EXERCISE_ABILITIES,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'health_goal' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(User::HEALTH_GOALS)),
            ],
            'food_pattern' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(User::FOOD_PATTERNS)),
            ],
            'dietary_restrictions' => ['sometimes', 'array'],
            'dietary_restrictions.*' => [
                'string',
                Rule::in(array_keys(User::DIETARY_RESTRICTIONS)),
            ],
            'movement_interest' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(User::MOVEMENT_INTERESTS)),
            ],
            'exercise_ability' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(User::EXERCISE_ABILITIES)),
            ],
            'health_update_reminders_enabled' => ['sometimes', 'boolean'],
            'health_update_reminder_interval_days' => [
                'sometimes',
                'required',
                'integer',
                Rule::in(User::HEALTH_UPDATE_REMINDER_INTERVALS),
            ],
        ]);

        if (array_key_exists('dietary_restrictions', $validated)) {
            $restrictions = array_values(array_unique($validated['dietary_restrictions']));

            if (count($restrictions) === 0) {
                $restrictions = ['none'];
            } elseif (count($restrictions) > 1) {
                $restrictions = array_values(array_diff($restrictions, ['none']));
            }

            $validated['dietary_restrictions'] = $restrictions;
        }

        $request->user()->update($validated);

        return redirect()
            ->route('profile.preferences.edit')
            ->with('status', 'Your preferences have been saved.');
    }
}
