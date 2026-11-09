<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('description', 'CarePulse brings your health measurements, assessment history and education together.')">
    <x-page-title :title="trim($__env->yieldContent('title', 'CarePulse'))" />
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
    <footer class="experience-footer experience-container" data-reveal>
        <x-brand-link />
        <p>Thoughtful tools for a more informed you.<br><span class="muted">A preventive-health research prototype.</span></p>
        <nav class="experience-footer-links" aria-label="CarePulse information">
            <a href="{{ route('about') }}">About CarePulse</a>
            <a href="{{ route('public.ai') }}">How Our AI Works</a>
            <a href="{{ route('public.privacy') }}">Privacy &amp; My Health Data</a>
        </nav>
    </footer>
</body>
</html>
