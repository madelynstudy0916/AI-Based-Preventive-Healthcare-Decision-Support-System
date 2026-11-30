@switch($sectionKey)
    @case('body')
        <div class="cp-article-prose body">
            @foreach ($article->textParagraphs($article->body) as $paragraph)
                <p>{{ $paragraph }}</p>
            @endforeach
        </div>
        @break
    @case('takeaways')
        <div class="cp-article-prose cp-article-takeaways">
            <ul>
                @foreach (array_filter($article->takeaways ?? [], fn ($value) => filled($value)) as $takeaway)
                    <li>{{ $takeaway }}</li>
                @endforeach
            </ul>
        </div>
        @break
    @case('example')
        <div class="cp-article-prose cp-article-example">
            @foreach ($article->textParagraphs($article->practical_example) as $paragraph)
                <p>{{ $paragraph }}</p>
            @endforeach
        </div>
        @break
    @case('videos')
        <div class="cp-article-prose cp-article-videos">
            @foreach ($article->youtube_urls ?? [] as $index => $url)
                @php($videoId = is_string($url) ? $article->youtubeVideoId($url) : null)
                @php($savedVideoTitle = is_array($article->youtube_titles) ? ($article->youtube_titles[$index] ?? null) : null)
                @php($videoTitle = is_string($savedVideoTitle) && filled($savedVideoTitle) ? trim($savedVideoTitle) : 'Related video '.($index + 1))
                @if ($videoId)
                    @unless ($pdf ?? false)
                        <button class="video-thumbnail" type="button" data-video-url="https://www.youtube-nocookie.com/embed/{{ $videoId }}" data-video-title="{{ $videoTitle }}" aria-label="Play {{ $videoTitle }}" aria-haspopup="dialog" aria-controls="video-dialog">
                            <img src="https://i.ytimg.com/vi/{{ $videoId }}/hqdefault.jpg" alt="YouTube thumbnail for {{ $videoTitle }}" loading="lazy">
                            <span class="play-icon" aria-hidden="true">&#9654;</span>
                            <span class="video-label">{{ $videoTitle }}</span>
                        </button>
                    @endunless
                    <p class="cp-article-video-link"><a href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ $videoTitle }}</a>@if ($pdf ?? false)<br><span class="source-url">{{ $url }}</span>@else <span>(opens on YouTube in a new tab)</span>@endif</p>
                @endif
            @endforeach
        </div>
        @break
    @case('references')
        <div class="cp-article-prose">
            <ol class="article-references">
                @foreach ($article->referenceEntries() as $reference)
                    @php($url = $reference['url'] ?? '')
                    @if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true))
                        <li><a href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ ($reference['label'] ?? '') ?: $url }}</a>@if ($pdf ?? false)@if (filled($reference['label'] ?? null))<br><span class="source-url">{{ $url }}</span>@endif @else <span>(opens in a new tab)</span>@endif</li>
                    @elseif (filled($reference['label'] ?? null))
                        <li>{{ $reference['label'] }} - no reference link recorded</li>
                    @endif
                @endforeach
            </ol>
        </div>
        @break
@endswitch
