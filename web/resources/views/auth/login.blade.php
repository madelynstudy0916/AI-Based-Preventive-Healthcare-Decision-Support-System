@extends('layouts.auth')

@section('title', 'Sign In')
@section('auth-mode', 'login')

@section('content')
    <h1>Sign in</h1>
    <p>Sign in to view your health records and submit an estimate.</p>
    @if (session('password_reset_success'))
        <x-alert type="success" role="status" aria-live="polite" class="password-reset-success success">
            <svg class="password-reset-success-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" />
                <path d="m8 12 2.5 2.5L16.5 9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <span class="password-reset-success-copy">
                <strong class="password-reset-success-heading">Password reset successful!</strong>
                <span>{{ session('password_reset_success') }}</span>
            </span>
        </x-alert>
    @endif
    @if ($errors->any())
        <x-alert type="error" role="alert">{{ $errors->first() }}</x-alert>
    @endif
    <form method="POST" action="{{ route('login.store') }}">
        @csrf
        <x-field name="email" label="Email" type="email" :value="old('email')" required autocomplete="email" autofocus />
        <x-field name="password" label="Password" type="password" required autocomplete="current-password" :show-password-toggle="true" />
        <p><a href="{{ route('password.request') }}" data-auth-transition-link>Forgot your password?</a></p>
        <label class="remember-row" for="remember">
            <input id="remember" name="remember" type="checkbox" value="1">
            Remember me
        </label>
        <button type="submit">Sign in</button>
    </form>
    <p>New here? <a href="{{ route('register') }}" data-auth-transition-link>Create an account</a>.</p>
@endsection
