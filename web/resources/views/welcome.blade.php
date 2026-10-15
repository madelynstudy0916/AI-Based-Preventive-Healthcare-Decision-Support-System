<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="CarePulse is a diabetes outcome classification and health-record monitoring prototype.">
    <title>CarePulse | Health monitoring prototype</title>
    @include('layouts.partials.assets')
</head>
<body>
<main id="main-content">
    <nav aria-label="Main navigation">
        <a class="site-brand" href="{{ url('/') }}" aria-label="CarePulse home">
            CarePulse
        </a>
        <div class="site-nav-links">
            @auth
                <a href="{{ route('dashboard') }}">Dashboard</a>
            @else
                @if (Route::has('login'))
                    <a href="{{ route('login') }}">Sign in</a>
                @endif
                @if (Route::has('register'))
                    <a class="button" href="{{ route('register') }}">Create account</a>
                @endif
            @endauth
        </div>
    </nav>

    <x-card as="section" class="welcome-hero" aria-labelledby="welcome-heading">
        <x-page-header eyebrow="CarePulse · health monitoring prototype" title="Your health records, thoughtfully organized." description="Record measurements, review an experimental Pima dataset outcome classification, and keep your assessment history together." />
        <p class="note">This prototype is not a medical device. Classifications are not diagnoses, are not clinically validated, and may not apply to an individual or population.</p>
        <div class="welcome-actions">
            @auth
                <a class="button" href="{{ route('dashboard') }}">Go to dashboard</a>
            @else
                @if (Route::has('register'))
                    <a class="button" href="{{ route('register') }}">Create an account</a>
                @endif
                @if (Route::has('login'))
                    <a href="{{ route('login') }}">Sign in</a>
                @endif
            @endauth
        </div>
    </x-card>
</main>
</body>
</html>
