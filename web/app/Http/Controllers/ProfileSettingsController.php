<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\NewPasswordRequirements;
use App\Rules\UniqueNormalizedEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ProfileSettingsController extends Controller
{
    private const EMAIL_CONFIRMATION_KEY = 'profile.email_confirmation';

    private const EMAIL_CONFIRMATION_SECONDS = 300;

    public function edit(Request $request): View
    {
        $adminProfile = $request->routeIs('admin.profile.*');
        $emailChangeAllowed = ! $adminProfile || $request->user()->isSuperAdmin();

        return view('profile.settings', [
            'user' => $request->user(),
            'emailChangeUnlocked' => $emailChangeAllowed && $this->emailChangeIsConfirmed($request),
            'emailChangeAllowed' => $emailChangeAllowed,
            'adminProfile' => $adminProfile,
            'profileRoutePrefix' => $adminProfile ? 'admin.profile.' : 'profile.',
            'passwordRouteName' => $adminProfile ? 'admin.profile.password.update' : 'profile.settings.password.update',
        ]);
    }

    public function updateName(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('nameUpdate', [
            'current_password' => ['bail', 'required', 'string', 'current_password'],
            'name' => ['required', 'string', 'max:255'],
        ], [
            'current_password.required' => 'Enter your current CarePulse password to change your name.',
            'current_password.current_password' => 'Your current password is incorrect.',
        ]);

        $request->user()->forceFill(['name' => $validated['name']])->save();

        return redirect()->route($this->settingsRoute($request))->with('status', 'Your name has been updated.');
    }

    public function updateTheme(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'theme' => ['bail', 'required', 'string', Rule::in(User::THEME_PREFERENCES)],
        ]);

        $request->user()->forceFill([
            'theme_preference' => $validated['theme'],
        ])->save();

        return response()->json([
            'message' => 'Appearance preference saved.',
            'theme' => $request->user()->theme_preference,
        ]);
    }

    public function confirmEmailPassword(Request $request): RedirectResponse
    {
        $this->authorizeEmailChange($request);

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
            ->route($this->settingsRoute($request))
            ->with(
                'status',
                'Password confirmed. You can now update your email address within five minutes.'
            );
    }

    public function updateEmail(Request $request): RedirectResponse
    {
        $this->authorizeEmailChange($request);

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
                ->route($this->settingsRoute($request))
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
                'message' => $exception->getMessage(),
            ]);

            return redirect()
                ->route('verification.notice')
                ->with(
                    'verification_error',
                    "We couldn't send the verification email right now. Please try again."
                );
        }

        return redirect()
            ->route('verification.notice')
            ->with(
                'status',
                'Your email address was updated. Please check your new inbox and Spam folder to verify it.'
            );
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('passwordUpdate', [
            'current_password' => [
                'bail',
                'required',
                'string',
                'current_password',
            ],
            'password' => [
                'bail',
                'required',
                'string',
                'confirmed',
                new NewPasswordRequirements,
            ],
        ], [
            'current_password.required' => 'Enter your current CarePulse password.',
            'current_password.current_password' => 'Your current password is incorrect.',
            'password.confirmed' => 'Your new password confirmation does not match.',
        ]);

        if (Hash::check($validated['password'], $request->user()->getAuthPassword())) {
            throw ValidationException::withMessages([
                'password' => 'Your new password must be different from your current password.',
            ])->errorBag('passwordUpdate');
        }

        $request->user()->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        return redirect()
            ->route($this->settingsRoute($request))
            ->with('status', 'Your password has been changed.');
    }

    private function settingsRoute(Request $request): string
    {
        return $request->routeIs('admin.profile.*') ? 'admin.profile.settings' : 'profile.settings.edit';
    }

    private function authorizeEmailChange(Request $request): void
    {
        if ($request->routeIs('admin.profile.email.*')) {
            abort_unless($request->user()?->isSuperAdmin(), 403);
        }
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
