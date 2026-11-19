<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Feedback Unavailable" />
    @include('layouts.partials.assets')
    @vite('resources/css/article-feedback.css')
</head>
<body class="carepulse-authenticated">
    <x-app-navigation />
    <main class="cp-admin-feedback" id="main-content">
        <section class="cp-feedback-detail-card" aria-labelledby="feedback-unavailable-title">
            <p class="eyebrow">Private article feedback</p>
            <h1 id="feedback-unavailable-title">This feedback is no longer available</h1>
            <p>The review or its associated article may have been removed. No private feedback or article content is available from this notification.</p>
            <a class="cp-feedback-back" href="{{ route('notifications.index') }}">Return to Notifications</a>
        </section>
    </main>
    <x-footer />
</body>
</html>
