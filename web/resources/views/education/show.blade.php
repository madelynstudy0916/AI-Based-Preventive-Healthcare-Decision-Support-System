<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $article->title }} | {{ config('app.name', 'Laravel') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2f7f4; color: #18332d; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
        main { width: min(100% - 32px, 860px); margin: 0 auto; padding: 34px 0 64px; }
        nav { display: flex; justify-content: space-between; gap: 14px; margin-bottom: 36px; }
        a { color: #18704f; font-weight: 700; text-decoration: none; }
        article, .notice { border: 1px solid #dce9e2; border-radius: 15px; background: #fff; padding: 26px; }
        h1 { margin: 8px 0; font-size: clamp(2rem, 5vw, 2.8rem); letter-spacing: -.04em; }
        p { line-height: 1.7; }
        .eyebrow, .muted { color: #62766e; }
        .eyebrow { font-size: .85rem; }
        .summary { color: #52685f; font-size: 1.1rem; }
        .body { margin-top: 24px; white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.75; }
        .notice { margin-top: 18px; border-left: 4px solid #52846d; border-radius: 8px; background: #e9f3ed; color: #40564f; font-size: .9rem; }
    </style>
</head>
<body>
<main>
    <nav aria-label="Account navigation">
        <a href="{{ route('education.index') }}">← Health education</a>
        <a href="{{ route('dashboard') }}">Dashboard</a>
    </nav>
    <article>
        <div class="eyebrow">Published {{ $article->published_at->format('M j, Y') }}</div>
        <h1>{{ $article->title }}</h1>
        <p class="summary">{{ $article->summary }}</p>
        <div class="body">{{ $article->body }}</div>
    </article>
    <aside class="notice">This article provides general education, not a diagnosis or personal medical treatment. Consult a qualified health professional for personal health concerns.</aside>
</main>
</body>
</html>
