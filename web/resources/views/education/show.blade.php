<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title :title="$article->title" />
    @include('layouts.partials.assets')
    @vite('resources/css/article-detail.css')
</head>
@php($isAdminPreview = request()->routeIs('admin.education.*'))
<body class="carepulse-authenticated{{ $isAdminPreview ? ' carepulse-admin' : '' }}">
    @if ($isAdminPreview)
        <x-admin-navigation />
    @else
        <x-app-navigation />
    @endif
<main class="cp-article-detail">
    <article>
        <div class="eyebrow">Published {{ \App\Support\DisplayTime::format($article->published_at) }} Malaysia time (UTC+08:00)</div>
        <h1>{{ $article->title }}</h1>
        <p class="summary">{{ $article->summary }}</p>
        <p class="eyebrow">Health education · {{ $article->estimatedReadingMinutes() }} min read</p>
        @foreach ($article->preferenceLabels() as $label => $options)
            @if (count($options))<p class="article-tags"><strong>{{ $label }}:</strong> {{ implode(', ', $options) }}</p>@endif
        @endforeach
        <div class="body">{{ $article->body }}</div>
        @if (! empty($article->takeaways))
            <section class="detail-section" aria-labelledby="takeaways-heading">
                <h2 id="takeaways-heading">Key takeaways</h2>
                <ul>
                    @foreach ($article->takeaways ?? [] as $takeaway)
                        <li>{{ $takeaway }}</li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if ($article->practical_example)
            <section class="detail-section">
                <h2>A practical everyday example</h2>
                <p>{{ $article->practical_example }}</p>
            </section>
        @endif
        @if (! empty($article->youtube_urls))
            <section class="detail-section" aria-labelledby="videos-heading">
                <h2 id="videos-heading">Related videos</h2>
                @foreach ($article->youtube_urls ?? [] as $index => $url)
                    @php($videoId = $article->youtubeVideoId($url))
                    @if ($videoId)
                        <button class="video-thumbnail" type="button" data-video-url="https://www.youtube-nocookie.com/embed/{{ $videoId }}" data-video-title="Related video {{ $index + 1 }} for {{ $article->title }}" aria-label="Play related video {{ $index + 1 }} for {{ $article->title }}" aria-haspopup="dialog" aria-controls="video-dialog">
                            <img src="https://i.ytimg.com/vi/{{ $videoId }}/hqdefault.jpg" alt="YouTube thumbnail for related video {{ $index + 1 }}" loading="lazy">
                            <span class="play-icon" aria-hidden="true">▶</span>
                            <span class="video-label">Play video {{ $index + 1 }}</span>
                        </button>
                    @endif
                @endforeach
            </section>
        @endif
        @php($references = $article->referenceEntries())
        @if (count($references))
            <section class="detail-section" aria-labelledby="references-heading">
                <h2 id="references-heading">References</h2>
                <ol class="article-references">
                    @foreach ($references as $reference)
                        @php($url = $reference['url'] ?? '')
                        @if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true))
                            <li><a href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ ($reference['label'] ?? '') ?: $url }} <span>(opens in a new tab)</span></a></li>
                        @elseif (filled($reference['label'] ?? null))
                            <li>{{ $reference['label'] }} — no reference link recorded</li>
                        @endif
                    @endforeach
                </ol>
            </section>
        @endif
        @if ($article->reviewed_at)
            <p class="muted">Recorded content review date: <time datetime="{{ $article->reviewed_at->format('Y-m-d') }}">{{ $article->reviewed_at->format('M j, Y') }}</time>. This record does not establish a medical review.</p>
        @endif
    </article>
    <aside class="notice">This article provides general education, not a diagnosis or personal medical treatment. Consult a qualified health professional for personal health concerns.</aside>
</main>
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
