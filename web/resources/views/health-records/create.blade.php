<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title :title="$measurement ? 'Edit health measurement' : 'Add health update'" />
    <style>
        :root { --page: var(--cp-page, #f6f7ed); --surface: var(--cp-surface, #fff); --text: var(--cp-text, #001f3f); --muted: var(--cp-muted, #52636f); --border: var(--cp-border, #d9e2df); --primary: var(--cp-primary, #00804c); --selected: var(--cp-selected, #f0f4c4); }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--page); color: var(--text); font-family: ui-sans-serif, system-ui, sans-serif; }
        main { width: min(calc(100% - 2rem), 62rem); margin: 0 auto; padding: 2rem 0 3rem; }
        h1, h2, h3 { color: var(--text); }
        h1 { margin: .5rem 0; font-size: 2rem; }
        h2 { margin: 0; font-size: 1.35rem; }
        h3 { margin: 0; font-size: 1.05rem; }
        p { line-height: 1.55; }
        .muted { color: var(--muted); }
        .intro { max-width: 68ch; }
        .panel { margin-top: 2rem; border: 1px solid var(--border); border-radius: .75rem; background: var(--surface); padding: 1.5rem; }
        .button { display: inline-flex; align-items: center; justify-content: center; min-height: 2.75rem; border: 0; border-radius: .5rem; padding: .625rem 1rem; background: var(--primary); color: var(--cp-on-primary, #fff) !important; font: inherit; font-weight: 650; text-decoration: none; cursor: pointer; }
        .button.secondary { border: 1px solid var(--border); background: transparent; color: var(--text) !important; }
        .flash { color: var(--cp-success, #21613c); }
        :focus-visible { outline: 3px solid var(--primary); outline-offset: 3px; }
    </style>
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated">
    <x-app-navigation />
    <main>
        <p class="muted">My Health</p>
        <h1>{{ $measurement ? 'Edit health measurement' : 'Add health update' }}</h1>
        <p class="intro">My Health keeps measurements you record over time for personal history and trend monitoring. It is separate from Assessment and does not automatically run a prediction. Record only measurements you already have; you do not need to perform new tests for CarePulse.</p>
        @if (session('status'))
            <p class="flash" role="status">{{ session('status') }}</p>
        @endif
        <section class="panel" aria-labelledby="health-update-heading">
            <h2 id="health-update-heading">{{ $measurement ? 'Edit a measurement' : 'Add Health Update' }}</h2>
            <x-health-update-form :measurement-type="$measurementType" :measurement="$measurement" />
        </section>
    </main>
    <x-footer />
</body>
</html>
