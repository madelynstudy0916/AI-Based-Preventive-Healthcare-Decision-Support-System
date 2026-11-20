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
        $user = $request->user();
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
            'daily_activity_reminders_enabled' => ['sometimes', 'required', 'boolean'],
            'daily_activity_reminder_time' => [
                Rule::requiredIf(fn (): bool => $request->boolean(
                    'daily_activity_reminders_enabled',
                    (bool) $user->daily_activity_reminders_enabled,
                ) && ($request->exists('daily_activity_reminder_time') || $user->daily_activity_reminder_time === null)),
                'nullable',
                'date_format:H:i',
            ],
            'monthly_summaries_enabled' => ['sometimes', 'required', 'boolean'],
            'education_notifications_enabled' => ['sometimes', 'required', 'boolean'],
            'assessment_followups_enabled' => config('notifications.routine_delivery_enabled', false)
                ? ['sometimes', 'required', 'boolean'] : ['missing'],
            'daily_activity_reminders_enabled_at' => ['missing'],
            'monthly_summaries_enabled_at' => ['missing'],
            'education_notifications_enabled_at' => ['missing'],
            'assessment_followups_enabled_at' => ['missing'],
        ], [
            'daily_activity_reminder_time.required' => 'Choose a daily reminder time before enabling daily activity reminders.',
            'daily_activity_reminder_time.date_format' => 'Enter a valid 24-hour time, such as 08:30 or 18:45.',
            'daily_activity_reminders_enabled_at.missing' => 'Activation times are managed by CarePulse and cannot be submitted.',
            'monthly_summaries_enabled_at.missing' => 'Activation times are managed by CarePulse and cannot be submitted.',
            'education_notifications_enabled_at.missing' => 'Activation times are managed by CarePulse and cannot be submitted.',
            'assessment_followups_enabled_at.missing' => 'Activation times are managed by CarePulse and cannot be submitted.',
            'assessment_followups_enabled.missing' => 'Assessment follow-up preferences are not available yet.',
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

        $user->fill($validated);
        foreach ([
            'daily_activity_reminders_enabled' => 'daily_activity_reminders_enabled_at',
            'monthly_summaries_enabled' => 'monthly_summaries_enabled_at',
            'education_notifications_enabled' => 'education_notifications_enabled_at',
            'assessment_followups_enabled' => 'assessment_followups_enabled_at',
        ] as $preference => $activatedAt) {
            if (array_key_exists($preference, $validated) && $user->isDirty($preference)) {
                $user->setAttribute($activatedAt, $user->getAttribute($preference) ? now() : null);
            }
        }
        $user->save();

        return redirect()
            ->route('profile.preferences.edit')
            ->with('status', 'Your preferences have been saved.');
    }
}
