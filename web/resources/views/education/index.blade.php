<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Health Education" />
    @include('layouts.partials.assets')
    @vite('resources/css/education.css')
    @vite('resources/css/article-feedback.css')
</head>
@php($isAdminPreview = request()->routeIs('admin.education.*'))
<body class="carepulse-authenticated{{ $isAdminPreview ? ' carepulse-admin' : '' }}">
    @if ($isAdminPreview)
        <x-admin-navigation />
    @else
        <x-app-navigation />
    @endif

    <main class="cp-education-page">
        <header class="cp-education-intro">
            <div>
                <p class="cp-education-eyebrow">Learn and explore</p>
                <h1>Health Education</h1>
                <p>Explore educational articles to support your everyday health awareness.</p>
            </div>
        </header>

        <aside class="cp-education-disclaimer" aria-label="Health education disclaimer">
            <span class="cp-disclaimer-icon" aria-hidden="true">i</span>
            <p>Articles are for general educational purposes only. They do not provide a diagnosis or personal medical treatment. For personal health questions, consult a qualified health professional.</p>
        </aside>

        <section class="cp-recommendations" aria-labelledby="recommendations-heading">
            <div class="cp-education-section-heading">
                <div>
                    <p class="cp-education-eyebrow">Selected for your interests</p>
                    <h2 id="recommendations-heading">Recommended Education</h2>
                </div>
                <p>Recommendations are based on your saved food pattern and activity interest when available. Dietary restrictions do not currently affect article matching.</p>
            </div>

            <div class="cp-recommendation-grid">
                <section class="cp-recommendation-card" aria-labelledby="nutrition-heading">
                    <header class="cp-recommendation-header">
                        <div><span class="cp-category-icon" aria-hidden="true">N</span><div><h3 id="nutrition-heading">Nutrition Education</h3><p>Food pattern: <strong>{{ $foodPatternLabel }}</strong></p></div></div>
                        <span class="cp-recommendation-count">{{ $dietArticles->count() }} {{ $dietArticles->count() === 1 ? 'article' : 'articles' }}</span>
                    </header>
                    @forelse ($dietArticles as $article)
                        <article class="matched-article" data-matched-education-card="diet">
                            <div class="cp-recommendation-copy">
                                <h4><a href="{{ route($isAdminPreview ? 'admin.education.show' : 'education.show', $article) }}">{{ $article->title }}</a></h4>
                                <p>{{ $article->summary }}</p>
                                <div class="cp-education-card-meta">
                                    <span>{{ $article->estimatedReadingMinutes() }} min read</span>
                                    <x-article-rating :article="$article" />
                                </div>
                            </div>
                            <a class="cp-text-link" href="{{ route($isAdminPreview ? 'admin.education.show' : 'education.show', $article) }}">Read article <span aria-hidden="true">→</span></a>
                        </article>
                    @empty
                        <div class="cp-recommendation-empty"><strong>No matching nutrition articles yet</strong><p>New articles will appear here when published for your saved food pattern.</p></div>
                    @endforelse
                </section>

                <section class="cp-recommendation-card" aria-labelledby="activity-heading">
                    <header class="cp-recommendation-header">
                        <div><span class="cp-category-icon cp-category-icon-activity" aria-hidden="true">A</span><div><h3 id="activity-heading">Activity Education</h3><p>Activity interest: <strong>{{ $movementInterestLabel }}</strong></p></div></div>
                        <span class="cp-recommendation-count">{{ $activityArticles->count() }} {{ $activityArticles->count() === 1 ? 'article' : 'articles' }}</span>
                    </header>
                    @forelse ($activityArticles as $article)
                        <article class="matched-article" data-matched-education-card="activity">
                            <div class="cp-recommendation-copy">
                                <h4><a href="{{ route($isAdminPreview ? 'admin.education.show' : 'education.show', $article) }}">{{ $article->title }}</a></h4>
                                <p>{{ $article->summary }}</p>
                                <div class="cp-education-card-meta">
                                    <span>{{ $article->estimatedReadingMinutes() }} min read</span>
                                    <x-article-rating :article="$article" />
                                </div>
                            </div>
                            <a class="cp-text-link" href="{{ route($isAdminPreview ? 'admin.education.show' : 'education.show', $article) }}">Read article <span aria-hidden="true">→</span></a>
                        </article>
                    @empty
                        <div class="cp-recommendation-empty"><strong>No matching activity articles yet</strong><p>New articles will appear here when published for your saved activity interest.</p></div>
                    @endforelse
                </section>
            </div>
        </section>

        <section class="cp-education-library" aria-labelledby="all-articles-heading">
            <div class="cp-education-section-heading cp-library-heading" data-guide-target="education-library" @if ($articles->isEmpty()) data-guide-state="empty" @endif>
                <div><p class="cp-education-eyebrow">Browse the library</p><h2 id="all-articles-heading">All Published Articles</h2></div>
                <p>{{ $articles->total() }} {{ $articles->total() === 1 ? 'article' : 'articles' }} available</p>
            </div>
            @forelse ($articles as $article)
                @php($categoryLabel = match ($article->category) { 'diet' => 'Nutrition Education', 'activity' => 'Activity Education', default => 'General Education' })
                <article class="cp-education-article-card" @if ($loop->first) data-guide-target="education-article" @endif>
                    <div class="cp-education-article-content">
                        <span class="cp-education-category">{{ $categoryLabel }}</span>
                        <h3><a href="{{ route($isAdminPreview ? 'admin.education.show' : 'education.show', $article) }}">{{ $article->title }}</a></h3>
                        <p class="cp-education-article-summary">{{ $article->summary }}</p>
                        <div class="cp-education-article-meta">
                            <span>{{ $article->estimatedReadingMinutes() }} min read</span>
                            <span>Published {{ \App\Support\DisplayTime::format($article->published_at) }} Malaysia time</span>
                            <x-article-rating :article="$article" />
                        </div>
                    </div>
                    <a class="cp-education-read-action" href="{{ route($isAdminPreview ? 'admin.education.show' : 'education.show', $article) }}">Read Article <span aria-hidden="true">→</span></a>
                </article>
            @empty
                <div class="cp-education-empty" data-guide-target="education-article" data-guide-state="empty"><strong>No published articles yet</strong><p>Published health education articles will appear here.</p></div>
            @endforelse
            <div class="cp-education-results-pagination" aria-live="polite">
                <p class="cp-education-result-count">
                    @if ($articles->total() > 0)
                        Showing {{ $articles->firstItem() }} to {{ $articles->lastItem() }} of {{ number_format($articles->total()) }} results
                    @else
                        0 results
                    @endif
                </p>
                @if ($articles->hasPages())
                    <div class="cp-education-pagination">{{ $articles->withQueryString()->links('admin.articles.pagination', ['paginationLabel' => 'Education articles pages']) }}</div>
                @endif
            </div>
        </section>
    </main>
    <x-footer />
</body>
</html>
