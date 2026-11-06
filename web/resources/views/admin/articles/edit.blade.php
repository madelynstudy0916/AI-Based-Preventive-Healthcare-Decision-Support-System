<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit education article | {{ config('app.name', 'Laravel') }}</title>
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <x-admin-navigation />
<main class="article-editor">
    <x-page-header title="Edit education article" description="Keep the content general and educational, without diagnoses or personal medical treatment instructions." />
    @if (session('status'))
        <p class="flash" role="status">{{ session('status') }}</p>
    @endif
    @if (! $article->isPublished())
        <form class="publish-form" method="POST" action="{{ route('admin.articles.publish', $article) }}" data-publish-form>
            @csrf
            @method('PATCH')
            <p>This article is a draft. Saving changes does not publish it. Publishing requires a source name, source URL, and review date.</p>
            <button type="submit" data-loading-label="Publishing…">Publish article</button>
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
