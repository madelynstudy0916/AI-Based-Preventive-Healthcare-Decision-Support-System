<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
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
        article, .notice, .detail-section { border: 1px solid #dce9e2; border-radius: 15px; background: #fff; padding: 26px; }
        h1 { margin: 8px 0; font-size: clamp(2rem, 5vw, 2.8rem); letter-spacing: -.04em; }
        p { line-height: 1.7; }
        .eyebrow, .muted { color: #62766e; }
        .eyebrow { font-size: .85rem; }
        .summary { color: #52685f; font-size: 1.1rem; }
        .body { margin-top: 24px; white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.75; }
        .notice { margin-top: 18px; border-left: 4px solid #52846d; border-radius: 8px; background: #e9f3ed; color: #40564f; font-size: .9rem; }
        .cover, .supporting-image { display: block; max-width: 100%; max-height: 560px; margin: 22px auto; border-radius: 10px; }
        .cover { width: 100%; max-height: 420px; object-fit: cover; }
        .supporting-gallery { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 16px; }
        .supporting-image { width: 100%; height: 220px; max-height: 320px; object-fit: cover; }
        .video-gallery { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: 14px; margin-top: 16px; }
        .video-thumbnail { position: relative; display: block; width: 100%; overflow: hidden; border: 0; border-radius: 12px; padding: 0; background: #18332d; cursor: pointer; text-align: left; }
        .video-thumbnail img { display: block; width: 100%; aspect-ratio: 16 / 9; object-fit: cover; transition: transform .2s ease; }
        .video-thumbnail:hover img { transform: scale(1.04); }
        .play-icon { position: absolute; top: 50%; left: 50%; display: grid; width: 58px; height: 42px; place-items: center; border-radius: 12px; background: #18704f; color: #fff; font-size: 1.35rem; transform: translate(-50%, -50%); box-shadow: 0 2px 12px rgb(0 0 0 / 30%); }
        .video-label { display: block; padding: 10px 12px; color: #fff; font-weight: 700; }
        .video-dialog { width: min(900px, calc(100% - 24px)); max-width: 900px; max-height: calc(100dvh - 24px); overflow: auto; border: 0; border-radius: 14px; padding: clamp(14px, 3vw, 24px); color: #18332d; box-shadow: 0 18px 60px rgb(0 0 0 / 35%); }
        .video-dialog::backdrop { background: rgb(12 28 22 / 75%); }
        .dialog-header { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .dialog-header h2 { margin: 0; font-size: clamp(1.1rem, 3vw, 1.5rem); }
        .dialog-header button { border: 1px solid #b9d1c4; border-radius: 8px; padding: 8px 12px; background: #e9f3ed; color: #18332d; font: inherit; cursor: pointer; }
        .video-frame-wrap { width: 100%; aspect-ratio: 16 / 9; margin-top: 16px; overflow: hidden; border-radius: 10px; background: #111; }
        .video-frame { display: block; width: 100%; height: 100%; border: 0; }
        button:focus-visible, a:focus-visible { outline: 3px solid #65a987; outline-offset: 3px; }
        @media (max-width: 600px) { main { padding-top: 24px; } article, .notice, .detail-section { padding: 18px; } .supporting-image { height: auto; max-height: 320px; } .video-dialog { margin: auto; } }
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
    <article>
        @if ($article->cover_image_path)
            <img class="cover" src="{{ $article->coverImageUrl() }}" alt="{{ $article->cover_image_alt }}">
        @endif
        <div class="eyebrow">Published {{ \App\Support\DisplayTime::format($article->published_at) }} Malaysia time (UTC+08:00)</div>
        <h1>{{ $article->title }}</h1>
        <p class="summary">{{ $article->summary }}</p>
        <p class="eyebrow">{{ \App\Models\EducationalArticle::CATEGORIES[$article->category] ?? 'Health education' }} · {{ $article->estimatedReadingMinutes() }} min read</p>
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
        <div class="body">{{ $article->body }}</div>
        @if (! empty($article->supporting_images))
            <section class="detail-section" aria-labelledby="supporting-images-heading">
                <h2 id="supporting-images-heading">Supporting images</h2>
                <div class="supporting-gallery">
                    @foreach ($article->supporting_images ?? [] as $image)
                        <img class="supporting-image" src="{{ $article->supportingImageUrl($image) }}" alt="{{ $image['alt'] }}">
                    @endforeach
                </div>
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
        <section class="detail-section" aria-labelledby="source-heading">
            <h2 id="source-heading">Source and review</h2>
            @if ($article->source_name && $article->source_url)
                <p>Source: <a href="{{ $article->source_url }}" target="_blank" rel="noopener noreferrer">{{ $article->source_name }} (opens in a new tab)</a></p>
            @endif
            @if ($article->reviewed_at)
                <p>Last reviewed: <time datetime="{{ $article->reviewed_at->format('Y-m-d') }}">{{ $article->reviewed_at->format('M j, Y') }}</time></p>
            @endif
        </section>
    </article>
    <aside class="notice">This article provides general education, not a diagnosis or personal medical treatment. Consult a qualified health professional for personal health concerns.</aside>
</main>
<dialog class="video-dialog" id="video-dialog" aria-labelledby="video-dialog-title">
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
</body>
</html>
