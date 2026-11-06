<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('description', 'CarePulse brings your health measurements, assessment history and education together.')">
    <title>@yield('title', 'Your health, thoughtfully connected') | CarePulse</title>
    @include('layouts.partials.assets')
</head>
<body class="carepulse-experience @yield('body-class') @hasSection('authenticated-navigation') carepulse-authenticated @endif">
    <a class="skip-link" href="#main-content">Skip to content</a>
    @hasSection('authenticated-navigation')
        @yield('navigation')
    @else
        <header class="experience-header">
            <div class="experience-container">@yield('navigation')</div>
        </header>
    @endif
    <main id="main-content" class="experience-main">@yield('content')</main>
    <footer class="experience-footer experience-container">
        <x-brand-link />
        <p>Thoughtful tools for a more informed you.<br><span class="muted">A preventive-health research prototype.</span></p>
        <a href="{{ url('/') }}">About CarePulse <x-icon name="arrow" size="16" /></a>
    </footer>
</body>
</html>
