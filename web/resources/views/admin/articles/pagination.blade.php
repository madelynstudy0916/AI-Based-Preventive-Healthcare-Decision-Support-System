@if ($paginator->hasPages())
    <nav class="article-pagination" role="navigation" aria-label="{{ $paginationLabel ?? 'Article pages' }}">
        <ul class="article-pagination-list">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="article-page-link is-disabled" aria-disabled="true" aria-label="Previous page"><span aria-hidden="true">‹</span></span>
                @else
                    <a class="article-page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page"><span aria-hidden="true">‹</span></a>
                @endif
            </li>

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="article-page-ellipsis" aria-hidden="true">{{ $element }}</span></li>
                @elseif (is_array($element))
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page == $paginator->currentPage())
                                <span class="article-page-link is-current" aria-current="page" aria-label="Current page, page {{ $page }}">{{ $page }}</span>
                            @else
                                <a class="article-page-link" href="{{ $url }}" aria-label="Go to page {{ $page }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            <li>
                @if ($paginator->hasMorePages())
                    <a class="article-page-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page"><span aria-hidden="true">›</span></a>
                @else
                    <span class="article-page-link is-disabled" aria-disabled="true" aria-label="Next page"><span aria-hidden="true">›</span></span>
                @endif
            </li>
        </ul>
    </nav>
@endif
