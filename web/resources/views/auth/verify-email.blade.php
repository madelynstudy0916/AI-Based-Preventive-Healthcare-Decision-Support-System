@extends('layouts.auth')

@section('title', 'Verify Your Email')

@section('content')
    <h1>Verify your email</h1>

    <p>
        Before using CarePulse, please verify your email address:
        <strong>{{ auth()->user()->email }}</strong>
    </p>

    <p>
        Open the verification email and click “Verify Email Address”.
        Please check your inbox and Spam folder.
    </p>

    @if (session('status'))
        <x-alert type="success" role="status">
            {{ session('status') }}
        </x-alert>
    @endif

    @if (session('verification_error'))
        <x-alert type="error" role="alert">
            {{ session('verification_error') }}
        </x-alert>
    @endif

    <p>
        If you have not received the email, you can request another one.
        Requests are limited to once per minute.
    </p>

    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button type="submit">Resend verification email</button>
    </form>

    <form method="POST" action="{{ route('logout') }}" data-confirm-logout>
        @csrf
        <button type="submit">Log out</button>
    </form>
    <x-logout-confirmation />
@endsection
