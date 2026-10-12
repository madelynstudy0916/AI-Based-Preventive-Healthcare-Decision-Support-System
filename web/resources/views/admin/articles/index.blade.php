<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage education articles | {{ config('app.name', 'Laravel') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2f7f4; color: #18332d; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
        main { width: min(100% - 32px, 1040px); margin: 0 auto; padding: 34px 0 64px; }
        nav, header, .article, .actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; }
        nav { margin-bottom: 36px; }
        a { color: #18704f; font-weight: 700; text-decoration: none; }
        h1 { margin: 8px 0; font-size: clamp(2rem, 5vw, 2.8rem); letter-spacing: -.04em; }
        h2 { margin: 0; font-size: 1.12rem; }
        p { line-height: 1.55; }
        .eyebrow, .muted { color: #62766e; }
        .eyebrow { color: #28745d; font-size: .76rem; font-weight: 800; letter-spacing: .13em; text-transform: uppercase; }
        .article, .empty { margin-top: 16px; border: 1px solid #dce9e2; border-radius: 14px; background: #fff; padding: 19px; }
        .actions { justify-content: flex-start; }
        button, .button { display: inline-block; border: 0; border-radius: 8px; padding: 9px 13px; background: #18704f; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .secondary { background: #e9f3ed; color: #18704f; }
        .danger { background: #f7eaea; color: #8b3838; }
        .flash { margin-top: 16px; padding: 12px 15px; border-radius: 8px; background: #e9f3ed; color: #285d49; }
        form { margin: 0; }
        @media (max-width: 600px) { main { padding-top: 24px; } }
    </style>
</head>
<body>
<main>
    <nav aria-label="Admin navigation">
        <div>
            <a href="{{ route('admin.dashboard') }}">Admin dashboard</a>
            <span aria-hidden="true"> · </span>
            <a href="{{ route('education.index') }}">View education library</a>
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="secondary" type="submit">Sign out</button>
        </form>
    </nav>
    <header>
        <div>
            <div class="eyebrow">Administrator tools</div>
            <h1>Education articles</h1>
            <p class="muted">Keep content general and educational; do not include diagnoses or personal treatment advice.</p>
        </div>
        <a class="button" href="{{ route('admin.articles.create') }}">Create article</a>
    </header>

    @if (session('status'))
        <div class="flash" role="status">{{ session('status') }}</div>
    @endif

    @forelse ($articles as $article)
        <article class="article">
            <div>
                <h2>{{ $article->title }}</h2>
                <p class="muted">{{ \App\Models\EducationalArticle::CATEGORIES[$article->category] ?? 'Uncategorized' }} · {{ $article->targetPreferenceLabel() }}</p>
                <p class="muted">{{ $article->isPublished() ? 'Published ' . $article->published_at->format('M j, Y') : 'Draft' }}</p>
            </div>
            <div class="actions">
                <a class="button secondary" href="{{ route('admin.articles.edit', $article) }}">Edit</a>
                @if ($article->isPublished())
                    <form method="POST" action="{{ route('admin.articles.unpublish', $article) }}">
                        @csrf
                        @method('PATCH')
                        <button class="danger" type="submit">Unpublish</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.articles.publish', $article) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit">Publish</button>
                    </form>
                @endif
            </div>
        </article>
    @empty
        <p class="empty">No articles yet. Create an article to start the health education library.</p>
    @endforelse

    {{ $articles->links() }}
</main>
</body>
</html>
