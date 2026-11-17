<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Create Education Article" />
    @include('layouts.partials.assets')
    @vite('resources/js/article-editor.js')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <x-admin-navigation />
<main class="article-editor cp-article-editor">
    <x-page-header title="Create education article" description="Write for general education only. Do not include diagnoses or personal medical treatment instructions. Article content is displayed as plain text." />
    @include('admin.articles.form', ['article' => null, 'action' => route('admin.articles.store'), 'method' => 'POST'])
</main>
<x-footer />
</body>
</html>
