<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin dashboard | {{ config('app.name', 'Laravel') }}</title>
    <style>
        body { margin: 0; background: #f2f7f4; color: #18332d; font-family: system-ui, sans-serif; }
        main { width: min(100% - 32px, 900px); margin: 48px auto; }
        nav { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; }
        a { color: #18704f; font-weight: 700; }
        button { border: 0; background: transparent; color: #18704f; font: inherit; font-weight: 700; cursor: pointer; }
        section { margin-top: 28px; padding: 26px; border: 1px solid #dce9e2; border-radius: 16px; background: #fff; }
        h1 { margin: 0 0 10px; }
        p { color: #62766e; line-height: 1.6; }
        .badge { display: inline-block; padding: 4px 10px; border: 1px solid #b8d8c9; border-radius: 99px; color: #285d49; font-size: .85rem; font-weight: 700; }
    </style>
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <x-admin-navigation />
<main>
    @if (session('status'))
        <p role="status" style="margin-top: 18px; padding: 12px 15px; border-radius: 8px; background: #e9f3ed; color: #285d49;">
            {{ session('status') }}
        </p>
    @endif
    <section>
        <span class="badge">Administrator</span>
        <h1>Admin dashboard</h1>
        <p>Signed in as {{ auth()->user()->name }} ({{ auth()->user()->email }}).</p>
        <p>Manage general educational content for signed-in users. Keep articles educational and avoid diagnoses or personal medical treatment advice.</p>
        <p><a href="{{ route('admin.model-evaluation') }}">View model evaluation results</a></p>
        <p><a href="{{ route('research.model-evaluation') }}">View CDC research evaluation</a></p>
        <p><a href="{{ route('admin.articles.index') }}">Manage health education articles</a></p>
        <p><a href="{{ route('admin.education.index') }}">View published education articles</a></p>
    </section>
</main>
</body>
</html>
