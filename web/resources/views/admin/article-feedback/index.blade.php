<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Article Feedback" />
    @include('layouts.partials.assets')
    @vite('resources/css/article-feedback.css')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <x-admin-navigation />
    <main class="cp-admin-feedback">
        <header class="cp-admin-feedback-heading">
            <div><p class="eyebrow">Education Management</p><h1>Article Feedback</h1><p>Review reader ratings and optional written feedback. Ratings describe perceived helpfulness only.</p></div>
        </header>
        @if (session('status'))<p class="cp-feedback-success" role="status">{{ session('status') }}</p>@endif
        @if ($selectedArticle)
            <section class="cp-selected-article" aria-label="Selected article rating statistics">
                <div><span>Selected article</span><strong>{{ $selectedArticle->title }}</strong></div>
                <div><span>Average rating</span><strong>{{ $selectedArticle->reviews_count ? number_format((float) $selectedArticle->reviews_avg_rating, 1).' / 5.0' : 'Not yet rated' }}</strong></div>
                <div><span>Total ratings</span><strong>{{ number_format($selectedArticle->reviews_count) }}</strong></div>
            </section>
        @endif
        <section class="cp-feedback-stats" aria-label="Feedback overview">
            <article><span>Total Ratings</span><strong>{{ number_format($reviewCount) }}</strong></article>
            <article><span>Overall Average Rating</span><strong>{{ $averageRating === null ? '—' : number_format((float) $averageRating, 1).' / 5.0' }}</strong></article>
            <article><span>Written Feedback</span><strong>{{ number_format($writtenFeedbackCount) }}</strong></article>
            <article><span>Pending Review</span><strong>{{ number_format($pendingCount) }}</strong></article>
        </section>
        <section class="cp-feedback-inbox-section" aria-labelledby="feedback-inbox-heading">
            <div class="cp-feedback-inbox-header"><div><h2 id="feedback-inbox-heading">Submitted Feedback</h2><p>Private written feedback is visible to authorised administrators and its author only.</p></div></div>
            <form class="cp-feedback-filters" method="GET" action="{{ route('admin.article-feedback.index') }}" aria-label="Filter article feedback">
                <div class="cp-feedback-filter-field">
                    <label for="article-filter">Article</label>
                    <select id="article-filter" name="article">
                        <option value="">All articles</option>
                        @foreach ($articles as $article)
                            <option value="{{ $article->id }}" @selected((string) ($filters['article'] ?? '') === (string) $article->id)>{{ $article->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="cp-feedback-filter-field">
                    <label for="status-filter">Review status</label>
                    <select id="status-filter" name="status"><option value="">All statuses</option><option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Pending Review</option><option value="reviewed" @selected(($filters['status'] ?? '') === 'reviewed')>Reviewed</option></select>
                </div>
                <div class="cp-feedback-filter-field">
                    <label for="reply-status-filter">Reply status</label>
                    <select id="reply-status-filter" name="reply_status"><option value="">All reply statuses</option><option value="not_replied" @selected(($filters['reply_status'] ?? '') === 'not_replied')>Not Replied</option><option value="replied" @selected(($filters['reply_status'] ?? '') === 'replied')>Replied</option></select>
                </div>
                <button type="submit">Apply filters</button>
                <a class="cp-feedback-clear" href="{{ route('admin.article-feedback.index') }}">Clear</a>
            </form>
            <div class="cp-feedback-inbox" aria-label="Feedback submissions">
                @forelse ($reviews as $review)
                    <article class="cp-feedback-card" aria-labelledby="feedback-article-{{ $review->id }}">
                        <header class="cp-feedback-card-header">
                            <div class="cp-feedback-card-title">
                                <p class="eyebrow">Article</p>
                                <h3 id="feedback-article-{{ $review->id }}">{{ $review->educationalArticle?->title ?? 'Article removed' }}</h3>
                            </div>
                            <div class="cp-feedback-card-statuses" aria-label="Feedback statuses">
                                <span class="cp-feedback-status {{ $review->reviewed_at ? 'is-reviewed' : 'is-pending' }}"><span>Review status</span><strong>{{ $review->reviewed_at ? 'Reviewed' : 'Pending Review' }}</strong></span>
                                <span class="cp-feedback-status {{ $review->admin_replied_at ? 'is-replied' : 'is-not-replied' }}"><span>Reply status</span><strong>{{ $review->admin_replied_at ? 'Replied' : 'Not Replied' }}</strong></span>
                            </div>
                        </header>
                        <div class="cp-feedback-card-content">
                            <dl class="cp-feedback-card-meta" aria-label="Review information">
                                <div class="cp-feedback-card-rating">
                                    <dt>Rating</dt>
                                    <dd><span class="cp-rating-stars" aria-label="{{ $review->rating }} out of 5 stars">{{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}</span><strong>{{ $review->rating }} / 5</strong></dd>
                                </div>
                                <div><dt>User</dt><dd>{{ $review->user?->name ?? 'Account removed' }}</dd></div>
                                <div><dt>Submitted</dt><dd><time datetime="{{ $review->created_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($review->created_at) }}</time></dd></div>
                            </dl>
                            <section class="cp-feedback-card-copy" aria-label="User feedback">
                                <h4>User Feedback</h4>
                                <p>{{ $review->feedback_text ?: 'No written feedback was submitted.' }}</p>
                            </section>
                        </div>
                        <footer class="cp-feedback-card-actions">
                            <a class="cp-mark-reviewed cp-feedback-action" href="{{ route('admin.article-feedback.show', $review) }}">{{ $review->admin_replied_at ? 'View Response' : 'View & Reply' }}</a>
                            @unless ($review->reviewed_at)
                                <form method="POST" action="{{ route('admin.article-feedback.reviewed', $review) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="cp-mark-reviewed cp-mark-reviewed-secondary" type="submit">Mark Reviewed</button>
                                </form>
                            @endunless
                        </footer>
                    </article>
                @empty
                    <div class="cp-feedback-empty"><strong>No feedback to show</strong><p>When readers rate published education articles, their ratings will appear here.</p></div>
                @endforelse
            </div>            {{ $reviews->links() }}
        </section>
    </main>
    <x-footer />
</body>
</html>
