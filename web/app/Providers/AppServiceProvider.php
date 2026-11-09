<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        VerifyEmail::toMailUsing(function ($notifiable, string $url): MailMessage {
            $isAdmin = $notifiable->isAdmin();

            return (new MailMessage)
                ->subject($isAdmin
                    ? 'Verify your CarePulse Admin account'
                    : 'Verify your CarePulse email address')
                ->greeting($isAdmin ? 'Verify your Admin email' : 'Verify your email')
                ->line($isAdmin
                    ? 'A CarePulse Admin account has been created for you.'
                    : 'Welcome to CarePulse.')
                ->line($isAdmin
                    ? 'Please verify this email address before accessing the CarePulse administration area.'
                    : 'Please verify your email address to finish setting up your account and securely access your CarePulse features.')
                ->action(
                    $isAdmin ? 'Verify Admin Email' : 'Verify Email Address',
                    $url,
                );
        });

        ResetPassword::toMailUsing(function ($notifiable, string $token): MailMessage {
            $resetUrl = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));
            $expireMinutes = (int) config(
                'auth.passwords.'.config('auth.defaults.passwords').'.expire'
            );

            return (new MailMessage)
                ->subject('Reset your CarePulse password')
                ->view('emails.password-reset', compact('resetUrl', 'expireMinutes'))
                ->text('emails.password-reset-text', compact('resetUrl', 'expireMinutes'));
        });
    }
}
