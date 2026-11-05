@extends('layouts.auth')

@section('title', 'Choose a new password')
@section('auth-mode', 'reset')

@section('content')
    <h1>Choose a new password</h1>
    <p>Use a new password to regain access to your CarePulse account.</p>
    @if ($errors->any())
        <x-alert type="error" role="alert">{{ $errors->first() }}</x-alert>
    @endif
    <form method="POST" action="{{ route('password.store') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field name="email" label="Email" type="email" :value="old('email', $email)" required autocomplete="email" />
        <x-field
            name="password"
            label="New password"
            type="password"
            help="Use at least 8 characters, including a lowercase letter, uppercase letter, number, and ASCII punctuation or symbol. Whitespace and non-ASCII characters do not count as special characters."
            required
            autocomplete="new-password"
            data-password-policy
            :show-password-toggle="true"
        />
        <x-field name="password_confirmation" label="Confirm new password" type="password" required autocomplete="new-password" data-password-confirmation-for="password" :show-password-toggle="true" />
        <p class="field-error password-confirmation-message" id="password-confirmation-mismatch" role="status" aria-live="polite" hidden>Your password confirmation does not match.</p>
        <button type="submit">Reset password</button>
    </form>
@endsection
