<p class="cp-article-rating {{ ($article->reviews_count ?? 0) > 0 ? 'is-rated' : 'is-unrated' }}" aria-label="{{ ($article->reviews_count ?? 0) > 0 ? 'Rated '.number_format((float) $article->reviews_avg_rating, 1).' out of 5 from '.number_format($article->reviews_count).' '.($article->reviews_count === 1 ? 'rating' : 'ratings') : 'No ratings yet' }}">
    @if (($article->reviews_count ?? 0) > 0)
        <span aria-hidden="true">★</span>
        <strong>{{ number_format((float) $article->reviews_avg_rating, 1) }} / 5.0</strong>
        <span>· {{ number_format($article->reviews_count) }} {{ $article->reviews_count === 1 ? 'rating' : 'ratings' }}</span>
    @else
        <span aria-hidden="true">☆</span>
        <span>No ratings yet</span>
    @endif
</p>
