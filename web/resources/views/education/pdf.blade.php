<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>CarePulse - {{ $article->title }}</title>
    <style>
        @page { margin: 18mm 15mm 20mm; }
        body { color: #20302E; font-family: DejaVu Sans, sans-serif; font-size: 10.5pt; line-height: 1.55; }
        .document-header { margin-bottom: 18pt; }
        .brand { color: #32756F; font-size: 14pt; font-weight: bold; }
        .brand img { width: 52pt; height: 39pt; vertical-align: middle; }
        h1 { margin: 10pt 0; font-size: 22pt; line-height: 1.2; }
        h2 { margin: 0 0 9pt; font-size: 14pt; color: #32756F; page-break-after: avoid; }
        p { margin: 0 0 10pt; white-space: pre-line; }
        .metadata, .summary { color: #596763; }
        .metadata { margin: 6pt 0; font-size: 9pt; }
        .classification { display: inline-block; margin: 2pt 4pt 2pt 0; padding: 3pt 6pt; background: #E8F3F0; font-size: 9pt; }
        .article-section { margin: 16pt 0 0; padding-top: 12pt; border-top: 1pt solid #DCE5E1; }
        .article-section:first-child { margin-top: 0; }
        .cp-article-prose { word-wrap: break-word; }
        .cp-article-prose > :last-child { margin-bottom: 0; }
        .cp-article-takeaways, .cp-article-example { padding: 10pt 12pt; border-left: 3pt solid #3B8780; background: #F1F7F5; }
        .cp-article-example { border-left-color: #5580AC; background: #F2F6FA; }
        ul, ol { padding-left: 18pt; margin: 0 0 10pt; }
        li { margin: 0 0 7pt; }
        a { color: #3F6388; text-decoration: underline; word-wrap: break-word; }
        .source-url { font-size: 9pt; color: #596763; word-wrap: break-word; }
        .disclaimer { margin-top: 20pt; padding: 10pt; border: 1pt solid #3B8780; background: #F5FAF8; page-break-inside: avoid; font-size: 9pt; }
    </style>
</head>
<body>
    <header class="document-header">
        <div class="brand"><img src="{{ public_path('images/carepulse-logo.png') }}" alt=""> CarePulse Health Education</div>
        <h1>{{ $article->title }}</h1>
        @foreach ($article->classificationEntries() as $classification)
            <span class="classification">{{ $classification['label'] }}</span>
        @endforeach
        <p class="metadata">Published {{ \App\Support\DisplayTime::format($article->published_at) }} Malaysia time (UTC+08:00)</p>
        @if ($article->reviewed_at)
            <p class="metadata">Recorded content review date: {{ $article->reviewed_at->format('M j, Y') }}. This record does not establish a medical review.</p>
        @endif
        @if (filled($article->summary))<p class="summary">{{ $article->summary }}</p>@endif
    </header>
    @foreach ($sections as $sectionKey => $sectionTitle)
        <section class="article-section">
            <h2>{{ $sectionTitle }}</h2>
            @include('education.partials.section-content', ['sectionKey' => $sectionKey, 'pdf' => true])
        </section>
    @endforeach
    <aside class="disclaimer">@include('education.partials.disclaimer')</aside>
</body>
</html>
