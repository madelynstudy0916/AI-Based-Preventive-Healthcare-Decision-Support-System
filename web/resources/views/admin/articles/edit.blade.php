<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit education article | {{ config('app.name', 'Laravel') }}</title>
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
        .flash { margin: 14px 0; padding: 12px 15px; border-radius: 8px; background: #e9f3ed; color: #285d49; }
        .publish-form { margin: 14px 0 22px; padding: 14px 18px; border: 1px solid #dce9e2; border-radius: 12px; background: #fff; }
        .publish-form p { color: #62766e; line-height: 1.5; }
        .publish-form button { margin-top: 0; }
        button:disabled { cursor: wait; opacity: .7; }
    </style>
</head>
<body>
<main>
    <nav><a href="{{ route('admin.articles.index') }}">← Back to articles</a></nav>
    <h1>Edit education article</h1>
    <p class="hint">Keep the content general and educational, without diagnoses or personal medical treatment instructions.</p>
    @if (session('status'))
        <p class="flash" role="status">{{ session('status') }}</p>
    @endif
    @if (! $article->isPublished())
        <form class="publish-form" method="POST" action="{{ route('admin.articles.publish', $article) }}" data-publish-form>
            @csrf
            @method('PATCH')
            <p>This article is a draft. Saving changes does not publish it. Publishing requires a source name, source URL, and review date.</p>
            <button type="submit">Publish article</button>
        </form>
    @else
        <p class="flash" role="status">This article is currently published. Saving edits will return it to draft status; choose Publish again when the changes are ready.</p>
    @endif
    @include('admin.articles.form', ['action' => route('admin.articles.update', $article), 'method' => 'PUT'])
</main>
<script>
    document.querySelectorAll('[data-publish-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const button = form.querySelector('button[type="submit"]');
            if (button.disabled) {
                event.preventDefault();
                return;
            }

            button.disabled = true;
            button.textContent = 'Publishing…';
        });
    });
</script>
</body>
</html>
