@extends('layouts.auth')

@section('title', 'Reset your password')
@section('auth-mode', 'forgot')

@section('content')
    <p class="auth-form-eyebrow">Account recovery</p>
    <h1>Forgot your password?</h1>
    <p>Enter the email address associated with your CarePulse account. If it is registered, we will send you a secure reset link.</p>
    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <x-alert type="error" role="alert">{{ $errors->first() }}</x-alert>
    @endif
    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <x-field name="email" label="Email" type="email" :value="old('email')" required autocomplete="email" autofocus />
        <button type="submit">Send reset link</button>
    </form>
    <p><a href="{{ route('login') }}" data-auth-transition-link>Back to Sign In</a></p>
@endsection
