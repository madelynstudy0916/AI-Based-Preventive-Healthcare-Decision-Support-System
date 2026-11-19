<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Private Article Feedback" />
    @include('layouts.partials.assets')
    @vite('resources/css/article-feedback.css')
</head>
<body class="carepulse-authenticated">
    <x-app-navigation />
    <main class="cp-admin-feedback" id="main-content">
        <p><a class="cp-feedback-back" href="{{ route('notifications.index') }}">Back to Notifications</a></p>
        <header class="cp-admin-feedback-heading">
            <p class="eyebrow">Private article feedback</p>
            <h1>Your review and response</h1>
            <p>This private page is visible only to you. It shows your feedback and the Education Team response without displaying article content.</p>
        </header>
        <section class="cp-feedback-detail-card" aria-labelledby="private-review-title">
            <div class="cp-feedback-detail-heading">
                <div><p class="eyebrow">Article</p><h2 id="private-review-title">{{ $review->educationalArticle->title }}</h2></div>
                <span class="cp-review-status is-reviewed">Reviewed</span>
            </div>
            <dl class="cp-feedback-detail-meta">
                <div><dt>Your rating</dt><dd>{{ $review->rating }} / 5</dd></div>
                <div><dt>Submitted</dt><dd><time datetime="{{ $review->created_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($review->created_at) }} MYT</time></dd></div>
            </dl>
            <div class="cp-feedback-detail-copy">
                <h3>Your original feedback</h3>
                <p>{{ $review->feedback_text ?: 'No written feedback was submitted.' }}</p>
            </div>
        </section>
        <section class="cp-admin-response-card" aria-labelledby="private-response-title">
            <p class="eyebrow">Private response</p>
            <h2 id="private-response-title">Response from CarePulse Education Team</h2>
            <p class="cp-admin-response-text">{{ $review->admin_response }}</p>
            <p class="cp-review-submitted">Sent <time datetime="{{ $review->admin_replied_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($review->admin_replied_at) }} MYT</time></p>
            <p class="cp-muted">This is general educational information, not a diagnosis or personal medical advice.</p>
        </section>
    </main>
    <x-footer />
</body>
</html>
