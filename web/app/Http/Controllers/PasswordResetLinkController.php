<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use Throwable;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        try {
            Password::sendResetLink($validated);
        } catch (Throwable $exception) {
            Log::warning('Password reset email delivery failed.', [
                'exception' => $exception::class,
            ]);
        }

        return back()->with(
            'status',
            'If an account uses that email address, a password reset link has been sent.'
        );
    }
}
