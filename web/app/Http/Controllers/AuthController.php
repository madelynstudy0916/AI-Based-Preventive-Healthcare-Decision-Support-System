<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\NewPasswordRequirements;
use App\Rules\UniqueNormalizedEmail;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthController extends Controller
{
    public function showRegistrationForm()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge([
                'email' => Str::lower(trim($email)),
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'bail',
                'required',
                'string',
                'email',
                'max:255',
                new UniqueNormalizedEmail,
            ],
            'password' => [
                'required',
                'string',
                'confirmed',
                new NewPasswordRequirements,
            ],
        ], [
            'password.confirmed' => 'Your password confirmation does not match.',
        ]);

        try {
            $user = User::create($validated);
        } catch (UniqueConstraintViolationException $exception) {
            // Only treat an email conflict as an email validation error.
            $emailExists = User::query()
                ->whereRaw(
                    'LOWER(TRIM(email)) = ?',
                    [$validated['email']]
                )
                ->exists();

            if (! $emailExists) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'email' => UniqueNormalizedEmail::MESSAGE,
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        // Prevent an immediate resend after the registration email.
        RateLimiter::hit(
            'email-verification:'.$user->getAuthIdentifier(),
            60
        );

        try {
            event(new Registered($user));
        } catch (Throwable $exception) {
            Log::warning('Registration verification email delivery failed.', [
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
                'Your account was created. Please check your inbox and Spam folder for the verification email.'
            );
    }

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = Str::transliterate(
            Str::lower($request->string('email')).'|'.$request->ip()
        );

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Too many sign-in attempts. Please try again in '
                    .RateLimiter::availableIn($throttleKey).' seconds.',
            ]);
        }

        if (! Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withErrors([
                    'email' => 'The provided credentials do not match our records.',
                ])
                ->onlyInput('email');
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        if (! Auth::user()->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        return Auth::user()?->isAdmin()
            ? redirect()->intended(route('admin.dashboard'))
            : redirect()->intended(route('home'));
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
