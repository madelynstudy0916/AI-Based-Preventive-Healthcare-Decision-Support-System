<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Edit Education Article" />
    @include('layouts.partials.assets')
    @vite('resources/js/article-editor.js')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <x-admin-navigation />
<main class="article-editor cp-article-editor">
    <x-page-header title="Edit education article" description="Keep the content general and educational, without diagnoses or personal medical treatment instructions." />
    @if (session('status'))
        <p class="flash" role="status">{{ session('status') }}</p>
    @endif
    <p class="ae-note">
        @if ($article->isPublished())
            This article is published. Saving published updates keeps it visible and preserves its original publication time. Saving a draft explicitly unpublishes it.
        @elseif ($article->isScheduled())
            This article is scheduled for {{ \App\Support\DisplayTime::format($article->scheduled_at, 'j M Y, g:i A') }} MYT. Update the schedule, publish now, or save a draft to cancel it.
        @else
            This article is a draft. Saving changes does not publish it.
        @endif
    </p>
    @include('admin.articles.form', ['action' => route('admin.articles.update', ['article' => $article, ...$listingQuery]), 'method' => 'PUT'])
</main>
<x-footer />
</body>
</html>
