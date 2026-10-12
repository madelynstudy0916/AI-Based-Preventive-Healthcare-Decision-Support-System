<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create education article | {{ config('app.name', 'Laravel') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2f7f4; color: #18332d; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
        main { width: min(100% - 32px, 800px); margin: 0 auto; padding: 34px 0 64px; }
        nav { margin-bottom: 28px; }
        a { color: #18704f; font-weight: 700; text-decoration: none; }
        h1 { margin: 8px 0 20px; font-size: clamp(2rem, 5vw, 2.6rem); }
        form { padding: 24px; border: 1px solid #dce9e2; border-radius: 15px; background: #fff; }
        label { display: block; margin: 15px 0 6px; color: #40564f; font-weight: 700; }
        input, textarea { width: 100%; border: 1px solid #cbdad2; border-radius: 8px; padding: 11px; color: #18332d; font: inherit; }
        textarea { min-height: 240px; resize: vertical; }
        .hint, .error { color: #62766e; font-size: .88rem; line-height: 1.5; }
        .error { color: #a33f3f; }
        button { margin-top: 20px; border: 0; border-radius: 8px; padding: 11px 16px; background: #18704f; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
    </style>
</head>
<body>
<main>
    <nav><a href="{{ route('admin.articles.index') }}">← Back to articles</a></nav>
    <h1>Create education article</h1>
    <p class="hint">Write for general education only. Do not include diagnoses or personal medical treatment instructions. Article content is displayed as plain text.</p>
    @include('admin.articles.form', ['article' => null, 'action' => route('admin.articles.store'), 'method' => 'POST'])
</main>
</body>
</html>
