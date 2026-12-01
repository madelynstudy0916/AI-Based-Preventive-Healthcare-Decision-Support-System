<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }} | CarePulse</title>
    @vite('resources/css/error-pages.css')
</head>
<body class="carepulse-error-page">
    <main class="carepulse-error-page__main" id="main-content">
        <div class="carepulse-error-page__illustration" aria-hidden="true">
            @include('errors.illustration')
        </div>
        <div class="carepulse-error-page__message">
            <h1>{{ $heading }}</h1>
            <p>{{ $description }}</p>
            <a class="carepulse-error-page__action" href="{{ $actionUrl }}">{{ $actionLabel }}</a>
        </div>
    </main>
</body>
</html>
