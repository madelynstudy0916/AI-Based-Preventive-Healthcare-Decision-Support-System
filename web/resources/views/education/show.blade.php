<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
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
        .supporting-gallery { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 16px; }
        .supporting-image { width: 100%; max-height: 320px; object-fit: contain; }
        .video-button { margin: 8px 8px 0 0; border: 0; border-radius: 8px; padding: 12px 16px; background: #18704f; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .video-dialog { width: min(900px, calc(100% - 24px)); border: 0; border-radius: 14px; padding: 20px; color: #18332d; }
        .video-dialog::backdrop { background: rgb(12 28 22 / 75%); }
        .dialog-header { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .dialog-header button { border: 1px solid #b9d1c4; border-radius: 8px; padding: 8px 12px; background: #e9f3ed; color: #18332d; font: inherit; cursor: pointer; }
        .video-frame { width: 100%; aspect-ratio: 16 / 9; margin-top: 14px; border: 0; }
        button:focus-visible, a:focus-visible { outline: 3px solid #65a987; outline-offset: 3px; }
    </style>
</head>
<body>
<main>
    <nav aria-label="Account navigation">
        <a href="{{ route('education.index') }}">← Health education</a>
        <a href="{{ route('dashboard') }}">Dashboard</a>
    </nav>
    <article>
        <div class="eyebrow">Published {{ $article->published_at->format('M j, Y') }}</div>
        <h1>{{ $article->title }}</h1>
        <p class="summary">{{ $article->summary }}</p>
        <p class="eyebrow">{{ \App\Models\EducationalArticle::CATEGORIES[$article->category] ?? 'Health education' }} · {{ $article->estimatedReadingMinutes() }} min read</p>
        @if ($article->cover_image_path)
            <img class="cover" src="{{ $article->coverImageUrl() }}" alt="{{ $article->cover_image_alt }}">
        @endif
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
                        <img class="supporting-image" src="{{ $article->supportingImageUrl($image['path']) }}" alt="{{ $image['alt'] }}">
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
                        <button class="video-button" type="button" data-video-url="https://www.youtube-nocookie.com/embed/{{ $videoId }}" aria-haspopup="dialog" aria-controls="video-dialog">
                            Play video {{ $index + 1 }}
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
    <iframe class="video-frame" id="video-frame" title="YouTube video player" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
</dialog>
<script>
    const videoDialog = document.getElementById('video-dialog');
    const videoFrame = document.getElementById('video-frame');

    document.querySelectorAll('[data-video-url]').forEach((button) => {
        button.addEventListener('click', () => {
            videoFrame.src = button.dataset.videoUrl;
            videoDialog.showModal();
        });
    });

    function closeVideoDialog() {
        videoDialog.close();
        videoFrame.src = '';
    }

    document.getElementById('close-video-dialog').addEventListener('click', closeVideoDialog);
    videoDialog.addEventListener('close', () => {
        videoFrame.src = '';
    });
</script>
</body>
</html>
