@extends('layouts.auth')

@section('title', 'Create Account')
@section('auth-mode', 'register')

@section('content')
    <h1>Create your account</h1>
    <p>Create an account to get started with CarePulse.</p>

    @if ($errors->any())
        <x-alert type="error" role="alert">{{ $errors->first() }}</x-alert>
    @endif

    <form method="POST" action="{{ route('register.store') }}">
        @csrf

        <x-field name="name" label="Name" :value="old('name')" required autocomplete="name" autofocus />
        <x-field name="email" label="Email" type="email" :value="old('email')" required autocomplete="email" />
        <x-field name="password" label="Password" type="password" required autocomplete="new-password" data-password-policy :show-password-toggle="true" />

        <section class="password-policy" data-password-checklist aria-label="Password requirements">
            <p class="password-progress-label" id="password-progress-label">Password requirements met</p>
            <div
                class="password-progress-track"
                role="progressbar"
                aria-labelledby="password-progress-label"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-valuenow="0"
                aria-valuetext="0 of 5 requirements met — 0%"
                data-password-progress
            >
                <div class="password-progress-fill" data-password-progress-fill></div>
            </div>
            <p class="password-progress-text" aria-live="polite" data-password-progress-text>0 of 5 requirements met — 0%</p>
            <ul class="password-requirements">
                <li data-password-requirement="length" data-met="false">
                    <span class="password-requirement-icon" aria-hidden="true" data-password-requirement-icon>✕</span>
                    <span>At least 8 characters</span>
                    <span class="password-requirement-status" data-password-requirement-status>Not met</span>
                </li>
                <li data-password-requirement="lowercase" data-met="false">
                    <span class="password-requirement-icon" aria-hidden="true" data-password-requirement-icon>✕</span>
                    <span>At least one lowercase letter (a–z)</span>
                    <span class="password-requirement-status" data-password-requirement-status>Not met</span>
                </li>
                <li data-password-requirement="uppercase" data-met="false">
                    <span class="password-requirement-icon" aria-hidden="true" data-password-requirement-icon>✕</span>
                    <span>At least one uppercase letter (A–Z)</span>
                    <span class="password-requirement-status" data-password-requirement-status>Not met</span>
                </li>
                <li data-password-requirement="number" data-met="false">
                    <span class="password-requirement-icon" aria-hidden="true" data-password-requirement-icon>✕</span>
                    <span>At least one number (0–9)</span>
                    <span class="password-requirement-status" data-password-requirement-status>Not met</span>
                </li>
                <li data-password-requirement="special" data-met="false">
                    <span class="password-requirement-icon" aria-hidden="true" data-password-requirement-icon>✕</span>
                    <span>At least one ASCII punctuation or symbol character (whitespace and non-ASCII characters do not count)</span>
                    <span class="password-requirement-status" data-password-requirement-status>Not met</span>
                </li>
            </ul>
        </section>

        <x-field name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" data-password-confirmation-for="password" :show-password-toggle="true" />
        <p class="field-error password-confirmation-message" id="password-confirmation-mismatch" role="status" aria-live="polite" hidden>Your password confirmation does not match.</p>

        <button type="submit">Create account</button>
    </form>

    <p>
        Already registered?
        <a href="{{ route('login') }}" data-auth-transition-link>Sign in</a>.
    </p>

    <p>
        Forgot your password?
        <a href="{{ route('password.request') }}" data-auth-transition-link>Reset your password</a>.
    </p>
@endsection
