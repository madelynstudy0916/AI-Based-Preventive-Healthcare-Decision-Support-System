<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title :title="$article->title" />
    @include('layouts.partials.assets')
    @vite('resources/css/education.css')
    @vite('resources/css/article-detail.css')
    @vite('resources/css/article-feedback.css')
    @vite('resources/js/article-review.js')
    @vite('resources/js/article-detail.js')
</head>
@php($isAdminPreview = request()->routeIs('admin.education.*'))
@php($ratingDescriptions = [1 => 'Not helpful', 2 => 'Slightly helpful', 3 => 'Moderately helpful', 4 => 'Helpful', 5 => 'Very helpful'])
@php($sections = $article->readingSections())
<body class="carepulse-authenticated{{ $isAdminPreview ? ' carepulse-admin' : '' }}">
    @if ($isAdminPreview)
        <x-admin-navigation />
    @else
        <x-app-navigation />
    @endif
<main class="cp-article-detail">
    <a class="cp-article-back" href="{{ route($isAdminPreview ? 'admin.education.index' : 'education.index') }}"><span aria-hidden="true">&larr;</span> Health Education</a>
    <article>
        <header class="cp-article-header">
            <div class="cp-article-header-meta">
                <div class="cp-article-classifications">
                    @forelse ($article->classificationEntries() as $classification)
                        <span class="cp-education-category">{{ $classification['label'] }}</span>
                    @empty
                        <span class="cp-education-category">Health Education</span>
                    @endforelse
                </div>
                <time datetime="{{ $article->published_at->toIso8601String() }}">Published {{ \App\Support\DisplayTime::format($article->published_at) }} Malaysia time (UTC+08:00)</time>
            </div>
            <h1>{{ $article->title }}</h1>
            <p class="summary">{{ $article->summary }}</p>
            <div class="cp-article-stat-row"><span>{{ $article->estimatedReadingMinutes() }} min read</span><x-article-rating :article="$article" /></div>
        </header>
        <div class="cp-article-reader" data-article-reader @unless ($isAdminPreview) data-reading-activity-url="{{ route('education.reading-activity', $article) }}" @endunless>
            <nav class="cp-article-tabs" data-reader-tabs aria-label="Article sections" hidden>
                @foreach ($sections as $key => $title)
                    <a id="article-tab-{{ $key }}" class="cp-article-tab" href="#article-panel-{{ $key }}" data-reader-tab>{{ $title }}</a>
                @endforeach
            </nav>
            <div class="cp-article-paper">
                @foreach ($sections as $sectionKey => $sectionTitle)
                    <section id="article-panel-{{ $sectionKey }}" class="detail-section" data-reader-panel aria-labelledby="{{ $sectionKey }}-heading">
                        <h2 class="cp-article-section-heading" id="{{ $sectionKey }}-heading">{{ $sectionTitle }}</h2>
                        @include('education.partials.section-content', ['sectionKey' => $sectionKey, 'pdf' => false])
                        <span class="cp-article-reading-end" data-reading-end aria-hidden="true"></span>
                    </section>
                @endforeach
            </div>
        </div>
        @if ($article->reviewed_at)
            <p class="muted">Recorded content review date: <time datetime="{{ $article->reviewed_at->format('Y-m-d') }}">{{ $article->reviewed_at->format('M j, Y') }}</time>. This record does not establish a medical review.</p>
        @endif
    </article>
    <div class="cp-article-download">
        <a class="cp-education-read-action" href="{{ route($isAdminPreview ? 'admin.education.pdf' : 'education.pdf', $article) }}">Download Article PDF <span aria-hidden="true">&darr;</span></a>
    </div>
    @unless ($isAdminPreview)
        <section class="cp-article-feedback" aria-labelledby="rating-heading">
            <header class="cp-feedback-header">
                <div>
                    <p class="eyebrow">Your learning experience</p>
                    <h2 id="rating-heading">Rate This Article</h2>
                    <p>How helpful was this article for your learning?</p>
                </div>
                <p class="cp-feedback-note">Ratings reflect perceived helpfulness, not medical accuracy or clinical effectiveness.</p>
            </header>
            @if (session('review_status'))
                <p class="cp-feedback-success" role="status" aria-live="polite">{{ session('review_status') }}</p>
            @endif
            @if ($errors->review->any())
                <p class="cp-feedback-error cp-feedback-error-banner" role="alert">{{ $errors->review->first() }}</p>
            @endif
            @if ($myReview)
                <div class="cp-my-review" aria-label="Your existing feedback">
                    <h3>Your Article Review</h3>
                    <div class="cp-review-summary-rating">
                        <span class="cp-review-summary-stars" aria-label="{{ $myReview->rating }} out of 5 stars">{{ str_repeat('★', $myReview->rating) }}{{ str_repeat('☆', 5 - $myReview->rating) }}</span>
                        <strong>{{ $myReview->rating }} out of 5 — {{ $ratingDescriptions[$myReview->rating] }}</strong>
                    </div>
                    <div class="cp-review-summary-feedback"><strong>Your feedback</strong><p>{{ $myReview->feedback_text ?: 'No written feedback was submitted.' }}</p></div>
                    <p class="cp-review-submitted">Submitted on <time datetime="{{ $myReview->created_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($myReview->created_at) }}</time>.</p>
                    <p class="cp-feedback-success" role="status">Thank you for reviewing this article. Your review cannot be edited or submitted again.</p>
                    @if ($myReview->admin_response !== null)
                        <section class="cp-private-admin-response" id="my-review-admin-response" aria-labelledby="private-response-heading">
                            <p class="eyebrow">Private reply</p>
                            <h3 id="private-response-heading">Response from CarePulse Education Team</h3>
                            <p class="cp-private-admin-response-text">{{ $myReview->admin_response }}</p>
                            <p class="cp-review-submitted">Sent on <time datetime="{{ $myReview->admin_replied_at?->toIso8601String() }}">{{ \App\Support\DisplayTime::format($myReview->admin_replied_at) }} MYT</time>.</p>
                        </section>
                    @endif
                </div>
            @else
                <p class="cp-review-once-notice">Please review your submission carefully. You can submit one rating and optional written feedback per article. Once submitted, your review cannot be edited or submitted again.</p>
                <form class="cp-review-form" method="POST" action="{{ route('education.reviews.store', $article) }}" data-review-form>
                    @csrf
                    <fieldset class="cp-star-fieldset">
                        <legend>Your rating <span>(required)</span></legend>
                        <div class="cp-star-rating" role="radiogroup" aria-label="Rate how helpful this article was">
                            @foreach ($ratingDescriptions as $rating => $description)
                                <label class="cp-star-option" data-rating-option="{{ $rating }}">
                                    <input type="radio" name="rating" value="{{ $rating }}" required @checked((int) old('rating') === $rating) aria-label="{{ $rating }} out of 5 — {{ $description }}" aria-describedby="rating-selection">
                                    <span class="cp-star-mark" aria-hidden="true">★</span>
                                    <span class="sr-only">{{ $rating }} out of 5 — {{ $description }}</span>
                                </label>
                            @endforeach
                        </div>
                        <output id="rating-selection" class="cp-rating-selection" role="status" aria-live="polite" aria-atomic="true" data-rating-selection>Choose a rating from 1 to 5.</output>
                        @error('rating')<p class="cp-feedback-error" role="alert">{{ $message }}</p>@enderror
                    </fieldset>
                    <label class="cp-feedback-label" for="feedback_text">Written feedback <span>(optional)</span></label>
                    <textarea id="feedback_text" name="feedback_text" rows="4" maxlength="1000" aria-describedby="feedback-help feedback-count">{{ old('feedback_text') }}</textarea>
                    @error('feedback_text')<p class="cp-feedback-error" role="alert">{{ $message }}</p>@enderror
                    <div class="cp-feedback-meta"><span id="feedback-help">Please do not include personal medical information in your feedback.</span><span id="feedback-count" data-feedback-count>0 / 1,000</span></div>
                    <button class="cp-feedback-submit" type="submit" data-review-submit disabled>Submit Review</button>
                    <p class="cp-feedback-loading" role="status" aria-live="polite" data-review-loading hidden>Submitting your review…</p>
                    <p class="cp-feedback-result" role="status" aria-live="polite" data-review-result hidden></p>
                </form>
            @endif
        </section>
    @endunless
    <section class="cp-related-articles" aria-labelledby="related-articles-heading">
        <header><p class="eyebrow">Continue learning</p><h2 id="related-articles-heading">Related Articles</h2></header>
        @if ($relatedArticles->isEmpty())
            <p class="cp-related-empty">No other published articles in this category yet.</p>
        @else
            <div class="cp-related-grid">
                @foreach ($relatedArticles as $relatedArticle)
                    <x-related-article-card :article="$relatedArticle" :classifications="$article->sharedClassificationLabels($relatedArticle)" :url="route($isAdminPreview ? 'admin.education.show' : 'education.show', $relatedArticle)" />
                @endforeach
            </div>
        @endif
    </section>
    <section class="cp-explore-more" aria-labelledby="explore-more-heading">
        <div><p class="eyebrow">Continue learning</p><h2 id="explore-more-heading">Explore More Articles</h2><p>Browse the published Health Education library.</p></div>
        <a class="cp-education-read-action" href="{{ route($isAdminPreview ? 'admin.education.index' : 'education.index') }}">Back to Health Education <span aria-hidden="true">→</span></a>
    </section>
    <aside class="notice">@include('education.partials.disclaimer')</aside>
</main>
@if (! $isAdminPreview && ! $myReview)
<dialog class="cp-review-confirm-dialog" id="review-confirmation" data-review-confirmation aria-labelledby="review-confirm-title" aria-describedby="review-confirm-description">
    <div class="cp-review-confirm-content">
        <p class="eyebrow">One-time submission</p>
        <h2 id="review-confirm-title">Please review your submission carefully.</h2>
        <p id="review-confirm-description">This submission is irreversible. You can submit one rating and optional written feedback per article; after confirmation, it cannot be edited or submitted again.</p>
        <p class="cp-review-confirm-rating" data-confirm-rating>You have not selected a rating yet.</p>
        <div class="cp-review-confirm-actions">
            <button type="button" class="cp-review-cancel secondary" data-cancel-submission>Cancel</button>
            <button type="button" class="cp-feedback-submit" data-confirm-submission>Confirm Submission</button>
        </div>
    </div>
</dialog>
@endif
<dialog class="video-dialog cp-article-video-dialog" id="video-dialog" aria-labelledby="video-dialog-title">
    <div class="dialog-header">
        <h2 id="video-dialog-title">YouTube video player</h2>
        <button type="button" id="close-video-dialog">Close video</button>
    </div>
    <div class="video-frame-wrap">
        <iframe class="video-frame" id="video-frame" title="YouTube video player" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
    </div>
</dialog>
<script>
    const videoDialog = document.getElementById('video-dialog');
    const videoFrame = document.getElementById('video-frame');

    document.querySelectorAll('[data-video-url]').forEach((button) => {
        button.addEventListener('click', () => {
            document.getElementById('video-dialog-title').textContent = button.dataset.videoTitle;
            videoFrame.src = button.dataset.videoUrl;
            videoDialog.showModal();
        });
    });

    function clearVideoPlayer() {
        videoFrame.src = '';
    }

    document.getElementById('close-video-dialog').addEventListener('click', () => videoDialog.close());
    videoDialog.addEventListener('close', clearVideoPlayer);
</script>
<x-footer />
</body>
</html>
