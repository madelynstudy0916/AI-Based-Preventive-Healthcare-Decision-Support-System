@extends('layouts.auth')

@section('title', 'Reset your password')

@section('content')
    <h1>Reset your password</h1>
    <p>Enter the email address registered to your CarePulse account. If an account uses it, we will email you a reset link.</p>
    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <x-alert type="error" role="alert">{{ $errors->first() }}</x-alert>
    @endif
    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <x-field name="email" label="Email" type="email" :value="old('email')" required autocomplete="email" autofocus />
        <button type="submit">Email password reset link</button>
    </form>
    <p><a href="{{ route('login') }}">Return to sign in</a></p>
@endsection
