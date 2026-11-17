@extends('layouts.auth')

@section('title', 'Verify Your Email')
@section('auth-mode', 'verify')

@section('content')
    @php($isAdmin = auth()->user()->isAdmin())

    <div class="verification-icon">
        <x-icon name="mail" size="24" />
    </div>

    <h1>{{ $isAdmin ? 'Verify your Admin email' : 'Verify your email' }}</h1>
    <p class="verification-intro">Please verify your email address to continue to CarePulse.</p>

    <div class="verification-address">
        <p class="verification-address-label">
            @if (session('status'))
                Verification email sent to:
            @else
                Email address to verify
            @endif
        </p>
        <p class="verification-address-value">{{ auth()->user()->email }}</p>
    </div>

    <p class="verification-instructions">
        Open the email and select
        <strong>{{ $isAdmin ? 'Verify Admin Email' : 'Verify Email Address' }}</strong>.
        If you cannot find it, check your spam or junk folder.
    </p>

    <p class="verification-resend-guidance">If you have not received the email, request another one below.</p>

    <div class="verification-actions">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button type="submit">Resend verification email</button>
        </form>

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

        @if ($errors->any())
            <x-alert type="error" role="alert">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('logout') }}" data-confirm-logout class="verification-logout-form">
            @csrf
            <button type="submit">Log out</button>
        </form>
    </div>

    <x-logout-confirmation />
@endsection
