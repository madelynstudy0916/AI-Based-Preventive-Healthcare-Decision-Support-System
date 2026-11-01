<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\UniqueNormalizedEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ProfilePreferenceController extends Controller
{
    private const EMAIL_CONFIRMATION_KEY = 'profile.email_confirmation';

    private const EMAIL_CONFIRMATION_SECONDS = 300;

    public function edit(Request $request): View
    {
        return view('profile.preferences', [
            'user' => $request->user(),
            'foodPatterns' => User::FOOD_PATTERNS,
            'movementInterests' => User::MOVEMENT_INTERESTS,
            'emailChangeUnlocked' => $this->emailChangeIsConfirmed($request),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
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
            // Keep requests compatible with the unapplied consent migration while inactive.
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

    public function confirmEmailPassword(Request $request): RedirectResponse
    {
        // An unsuccessful confirmation must not leave an earlier unlock active.
        $request->session()->forget(self::EMAIL_CONFIRMATION_KEY);

        $request->validateWithBag('emailPassword', [
            'password' => [
                'bail',
                'required',
                'string',
                'current_password',
            ],
        ], [
            'password.required' => 'Enter your current CarePulse password.',
            'password.current_password' => 'Your current password is incorrect. Confirm the correct password before changing your email address.',
        ]);

        $request->session()->regenerate();

        $user = $request->user();

        // Store confirmation details, never the submitted password.
        $request->session()->put(self::EMAIL_CONFIRMATION_KEY, [
            'user_id' => (string) $user->getAuthIdentifier(),
            'email' => $user->email,
            'password_fingerprint' => hash('sha256', $user->getAuthPassword()),
            'confirmed_at' => now()->timestamp,
        ]);

        return redirect()
            ->route('profile.preferences.edit')
            ->with(
                'status',
                'Password confirmed. You can now update your email address within five minutes.'
            );
    }

    public function updateEmail(Request $request): RedirectResponse
    {
        if (! $this->emailChangeIsConfirmed($request)) {
            throw ValidationException::withMessages([
                'password' => 'Confirm your current CarePulse password first. Confirmation expires after five minutes.',
            ])->errorBag('emailPassword');
        }

        $user = $request->user();
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge([
                'email' => Str::lower(trim($email)),
            ]);
        }

        $validated = $request->validateWithBag('emailUpdate', [
            'email' => [
                'bail',
                'required',
                'string',
                'email',
                'max:255',
                new UniqueNormalizedEmail($user->getKey()),
            ],
        ]);

        if (Str::lower(trim($user->email)) === $validated['email']) {
            return redirect()
                ->route('profile.preferences.edit')
                ->with('status', 'Your email address has not changed.');
        }

        try {
            $user->forceFill([
                'email' => $validated['email'],
                'email_verified_at' => null,
            ])->save();
        } catch (UniqueConstraintViolationException $exception) {
            $emailExists = User::query()
                ->where('id', '<>', $user->getKey())
                ->whereRaw(
                    'LOWER(TRIM(email)) = ?',
                    [$validated['email']]
                )
                ->exists();

            if (! $emailExists) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'email' => 'This email address is already registered. Please use another address.',
            ])->errorBag('emailUpdate');
        }

        // A successful email change consumes the confirmation.
        $request->session()->forget(self::EMAIL_CONFIRMATION_KEY);
        $request->session()->regenerate();

        RateLimiter::hit(
            'email-verification:'.$user->getAuthIdentifier(),
            60
        );

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            Log::warning('Email-change verification delivery failed.', [
                'exception' => $exception::class,
            ]);

            return redirect()
                ->route('verification.notice')
                ->with(
                    'verification_error',
                    'Your email address was updated, but we could not send the verification email. Please use the resend button after one minute.'
                );
        }

        return redirect()
            ->route('verification.notice')
            ->with(
                'status',
                'Your email address was updated. Please check your new inbox and Spam folder to verify it.'
            );
    }

    private function emailChangeIsConfirmed(Request $request): bool
    {
        $confirmation = $request->session()->get(
            self::EMAIL_CONFIRMATION_KEY
        );

        $user = $request->user();

        if (
            ! is_array($confirmation)
            || ! is_int($confirmation['confirmed_at'] ?? null)
            || ! is_string($confirmation['password_fingerprint'] ?? null)
        ) {
            $request->session()->forget(self::EMAIL_CONFIRMATION_KEY);

            return false;
        }

        $age = now()->timestamp - $confirmation['confirmed_at'];

        $valid = ($confirmation['user_id'] ?? null)
                === (string) $user->getAuthIdentifier()
            && ($confirmation['email'] ?? null) === $user->email
            && $age >= 0
            && $age < self::EMAIL_CONFIRMATION_SECONDS
            && hash_equals(
                hash('sha256', $user->getAuthPassword()),
                $confirmation['password_fingerprint']
            );

        if (! $valid) {
            $request->session()->forget(self::EMAIL_CONFIRMATION_KEY);
        }

        return $valid;
    }
}
