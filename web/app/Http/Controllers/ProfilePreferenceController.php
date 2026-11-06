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
        if (is_string($request->input('dietary_restriction_other'))) {
            $request->merge([
                'dietary_restriction_other' => trim($request->input('dietary_restriction_other')),
            ]);
        }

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
            'dietary_restriction_other' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(function () use ($request): bool {
                    return in_array(
                        'other',
                        (array) $request->input('dietary_restrictions', []),
                        true,
                    );
                }),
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

        $restrictions = $validated['dietary_restrictions']
            ?? $request->user()->dietary_restrictions
            ?? ['none'];
        $restrictions = is_array($restrictions) ? $restrictions : ['none'];
        $restrictions = array_values(array_unique(array_filter(
            $restrictions,
            static fn (mixed $value): bool => is_string($value)
                && array_key_exists($value, User::DIETARY_RESTRICTIONS),
        )));

        if (count($restrictions) > 1) {
            $restrictions = array_values(array_diff($restrictions, ['none']));
        }

        if ($restrictions === []) {
            $restrictions = ['none'];
        }

        $validated['dietary_restrictions'] = $restrictions;
        $validated['dietary_restriction_other'] = in_array('other', $restrictions, true)
            ? trim((string) ($validated['dietary_restriction_other'] ?? ''))
            : null;

        $request->user()->update($validated);

        return redirect()
            ->route('profile.preferences.edit')
            ->with('status', 'Your preferences have been saved.');
    }
}
