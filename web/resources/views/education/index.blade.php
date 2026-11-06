<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Health education | {{ config('app.name', 'Laravel') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2f7f4; color: #18332d; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
        main { width: min(100% - 32px, 960px); margin: 0 auto; padding: 34px 0 64px; }
        header, nav { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; }
        nav { margin-bottom: 36px; }
        a { color: #18704f; font-weight: 700; text-decoration: none; }
        h1 { margin: 8px 0; font-size: clamp(2rem, 5vw, 2.8rem); letter-spacing: -.04em; }
        h2 { margin: 0 0 8px; font-size: 1.2rem; }
        h3 { margin: 0 0 6px; font-size: 1.05rem; }
        p { line-height: 1.55; }
        .eyebrow { color: #28745d; font-size: .76rem; font-weight: 800; letter-spacing: .13em; text-transform: uppercase; }
        .muted { color: #62766e; }
        .article, .notice, .empty, .match-section { margin-top: 18px; border: 1px solid #dce9e2; border-radius: 15px; background: #fff; padding: 22px; }
        .article p { margin: 8px 0; }
        .article-cover { width: 100%; max-height: 300px; object-fit: cover; border-radius: 10px; }
        .matched-article { margin-top: 14px; padding-top: 14px; border-top: 1px solid #e6eee9; }
        .matched-article h3 { margin: 0 0 6px; font-size: 1.05rem; }
        .matched-article p { margin: 6px 0; }
        .matched-cover { display: block; width: 100%; max-height: 240px; margin-bottom: 12px; border-radius: 10px; object-fit: cover; }
        .notice { border-left: 4px solid #52846d; border-radius: 8px; background: #e9f3ed; color: #40564f; font-size: .9rem; }
        @media (max-width: 600px) { main { padding-top: 24px; } .article, .notice, .empty, .match-section { padding: 17px; } }
    </style>
    @include('layouts.partials.assets')
</head>
@php($isAdminPreview = request()->routeIs('admin.education.*'))
<body class="carepulse-authenticated{{ $isAdminPreview ? ' carepulse-admin' : '' }}">
    @if ($isAdminPreview)
        <x-admin-navigation />
    @else
        <x-app-navigation />
    @endif
<main>

    <header>
        <div>
            <div class="eyebrow">Learn and explore</div>
            <h1>Health education</h1>
            <p class="muted">General information to support everyday learning about health.</p>
        </div>
    </header>

    <aside class="notice">Articles are for general educational purposes only. They do not provide a diagnosis or personal medical treatment. For personal health questions, consult a qualified health professional.</aside>

    <section class="match-section" aria-labelledby="recommendations-heading">
        <h2 id="recommendations-heading">Preference-matched education recommendations</h2>
        <p class="muted">These knowledge-base cards are selected only from published education articles by category and your saved preference. A match is not a diagnosis or personalized medical advice, and the cards are not personal diet or exercise plans or treatment.</p>
        <h3 id="diet-matches-heading">Diet education for your preference: {{ $foodPatternLabel }}</h3>
        @forelse ($dietArticles as $article)
            <article class="matched-article" data-matched-education-card="diet">
                @if ($article->cover_image_path)
                    <a href="{{ route($isAdminPreview ? 'admin.education.show' : 'education.show', $article) }}" aria-label="Read {{ $article->title }}">
                        <img class="matched-cover" src="{{ $article->coverImageUrl() }}" alt="{{ $article->cover_image_alt }}" loading="lazy">
                    </a>
                @endif
                <h3><a href="{{ route($isAdminPreview ? 'admin.education.show' : 'education.show', $article) }}">{{ $article->title }}</a></h3>
                <p class="muted">{{ $article->summary }}</p>
                <p class="muted">{{ \App\Models\EducationalArticle::CATEGORIES[$article->category] ?? 'Education' }} · {{ $article->estimatedReadingMinutes() }} min read</p>
                <p class="muted">Published {{ \App\Support\DisplayTime::format($article->published_at) }} Malaysia time (UTC+08:00)</p>
                @if ($article->target_preference === null)
                    <p><strong>Why it matched:</strong> This published diet education article has no preference target, so it is general to all food-pattern preferences.</p>
                @else
                    <p><strong>Why it matched:</strong> Its {{ $article->targetPreferenceLabel() }} target matches your saved {{ $foodPatternLabel }} food-pattern preference.</p>
                @endif
                <p><strong>Source:</strong> Published diet education knowledge-base article “{{ $article->title }}”.</p>
            </article>
        @empty
            <p class="muted">No published diet education article matches this preference yet. Recommendations will appear here when an administrator publishes matching general education content.</p>
        @endforelse

        <h3 id="activity-matches-heading">Activity education for your preference: {{ $movementInterestLabel }}</h3>
        @forelse ($activityArticles as $article)
            <article class="matched-article" data-matched-education-card="activity">
                @if ($article->cover_image_path)
                    <a href="{{ route($isAdminPreview ? 'admin.education.show' : 'education.show', $article) }}" aria-label="Read {{ $article->title }}">
                        <img class="matched-cover" src="{{ $article->coverImageUrl() }}" alt="{{ $article->cover_image_alt }}" loading="lazy">
                    </a>
                @endif
                <h3><a href="{{ route($isAdminPreview ? 'admin.education.show' : 'education.show', $article) }}">{{ $article->title }}</a></h3>
                <p class="muted">{{ $article->summary }}</p>
                <p class="muted">{{ \App\Models\EducationalArticle::CATEGORIES[$article->category] ?? 'Education' }} · {{ $article->estimatedReadingMinutes() }} min read</p>
                <p class="muted">Published {{ \App\Support\DisplayTime::format($article->published_at) }} Malaysia time (UTC+08:00)</p>
                @if ($article->target_preference === null)
                    <p><strong>Why it matched:</strong> This published activity education article has no preference target, so it is general to all activity preferences.</p>
                @else
                    <p><strong>Why it matched:</strong> Its {{ $article->targetPreferenceLabel() }} target matches your saved {{ $movementInterestLabel }} activity preference.</p>
                @endif
                <p><strong>Source:</strong> Published activity education knowledge-base article “{{ $article->title }}”.</p>
            </article>
        @empty
            <p class="muted">No published activity education article matches this preference yet. Recommendations will appear here when an administrator publishes matching general education content.</p>
        @endforelse
    </section>

    <h2 style="margin-top: 30px;">All published education</h2>
    @forelse ($articles as $article)
        <article class="article">
            @if ($article->cover_image_path)
                <img class="article-cover" src="{{ $article->coverImageUrl() }}" alt="{{ $article->cover_image_alt }}" loading="lazy">
            @endif
            <h2><a href="{{ route($isAdminPreview ? 'admin.education.show' : 'education.show', $article) }}">{{ $article->title }}</a></h2>
            <p class="muted">{{ $article->summary }}</p>
            <p class="muted">{{ \App\Models\EducationalArticle::CATEGORIES[$article->category] ?? 'Education' }} · {{ $article->estimatedReadingMinutes() }} min read</p>
            <p class="muted">Published {{ \App\Support\DisplayTime::format($article->published_at) }} Malaysia time (UTC+08:00)</p>
        </article>
    @empty
        <p class="empty">There are no published education articles yet.</p>
    @endforelse

    {{ $articles->links() }}
</main>
</body>
</html>
