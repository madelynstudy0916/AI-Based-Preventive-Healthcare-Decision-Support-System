<div class="admin-panel-heading"><div><h2 id="category-heading">Educational Content Distribution</h2><p>Published articles by category and preference match · all time.</p></div><span class="admin-panel-icon"><x-icon name="book" size="21" /></span></div>
<p class="admin-chart-summary"><strong>{{ number_format($publishedArticles) }}</strong> published <span>Expand a category to explore its selections.</span></p>
@if ($publishedArticles === 0)
    <p class="admin-distribution-empty"><x-icon name="book" size="18" /><span>No published articles yet. Existing categories and editor selections are shown with zero counts.</span></p>
@endif
<div class="admin-distribution" aria-label="Published article distribution">
    @foreach ($contentDistribution as $category)
        <details class="admin-distribution-category" data-content-category @if ($loop->first) open @endif>
            <summary>
                <span class="admin-distribution-chevron" aria-hidden="true"><x-icon name="arrow" size="16" /></span>
                <span class="admin-distribution-category-label">{{ $category['label'] }}<span>{{ count($category['selections']) }} selections</span></span>
                <span class="admin-distribution-total">{{ number_format($category['count']) }}<span class="sr-only"> published {{ $category['count'] === 1 ? 'article' : 'articles' }}</span></span>
            </summary>
            <div class="admin-distribution-content">
                <ul aria-label="{{ $category['label'] }} selections">
                    @foreach ($category['selections'] as $selection)
                        <li class="admin-distribution-selection">
                            <div><span>{{ $selection['label'] }}</span><strong>{{ number_format($selection['count']) }}<span class="sr-only"> published {{ $selection['count'] === 1 ? 'article' : 'articles' }}</span></strong></div>
                            <div class="admin-distribution-track" aria-hidden="true"><span style="width: {{ $selection['count'] / $distributionMax * 100 }}%"></span></div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </details>
    @endforeach
</div>
<p class="admin-distribution-note">Bars share one scale across all selections. Articles for any preference are counted in their own selection.</p>
