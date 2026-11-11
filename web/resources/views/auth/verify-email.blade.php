@extends('layouts.auth')

@section('title', 'Verify Your Email')

@section('content')
    @php($isAdmin = auth()->user()->isAdmin())

    <h1>{{ $isAdmin ? 'Verify your Admin email' : 'Verify your email' }}</h1>

    <p>
        Before using CarePulse, please verify this email address:
        <strong>{{ auth()->user()->email }}</strong>
    </p>

    <p>
        Open the CarePulse verification email and select
        <strong>{{ $isAdmin ? 'Verify Admin Email' : 'Verify Email Address' }}</strong>.
        Check your inbox and spam or junk folder.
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
        <button type="submit">Sign out</button>
    </form>
    <x-logout-confirmation />
@endsection
