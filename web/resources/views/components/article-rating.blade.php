<p class="cp-article-rating" aria-label="Article helpfulness rating">
    @if (($article->reviews_count ?? 0) > 0)
        <span aria-hidden="true">★</span>
        <strong>{{ number_format((float) $article->reviews_avg_rating, 1) }} / 5.0</strong>
        <span>· {{ number_format($article->reviews_count) }} {{ $article->reviews_count === 1 ? 'rating' : 'ratings' }}</span>
    @else
        <span>Not yet rated</span>
    @endif
</p>
