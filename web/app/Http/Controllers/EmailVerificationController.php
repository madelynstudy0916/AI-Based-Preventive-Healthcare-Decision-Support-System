<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Throwable;

class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return $this->redirectHome($request);
        }

        return view('auth.verify-email');
    }

    public function verify(
        EmailVerificationRequest $request
    ): RedirectResponse {
        $request->fulfill();

        return $this->redirectHome($request)
            ->with('status', 'Your email address has been verified.');
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return $this->redirectHome($request);
        }

        $key = 'email-verification:'.$user->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($key, 1)) {
            $seconds = RateLimiter::availableIn($key);

            return redirect()
                ->route('verification.notice')
                ->with(
                    'verification_error',
                    "Please wait {$seconds} seconds before requesting another email."
                );
        }

        RateLimiter::hit($key, 60);

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            Log::warning('Verification email delivery failed.', [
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
                'A new verification email has been sent. Please check your inbox and spam or junk folder.'
            );
    }

    private function redirectHome(Request $request): RedirectResponse
    {
        return $request->user()->isAdmin()
            ? redirect()->intended(route('admin.dashboard'))
            : redirect()->intended(route('home'));
    }
}
