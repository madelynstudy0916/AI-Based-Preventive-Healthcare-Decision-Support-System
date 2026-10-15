<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Account') | CarePulse</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <main class="auth-shell card" id="main-content">
        <a class="site-brand" href="{{ url('/') }}" aria-label="CarePulse home">
            CarePulse
        </a>
        @yield('content')
    </main>
</body>
</html>
