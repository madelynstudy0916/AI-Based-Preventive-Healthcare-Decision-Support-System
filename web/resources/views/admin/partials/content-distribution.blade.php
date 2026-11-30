<div class="admin-panel-heading"><div><h2 id="category-heading">Educational Content Distribution</h2><p>Published articles by category and preference match · all time.</p></div><span class="admin-panel-icon"><x-icon name="book" size="21" /></span></div>
<p class="admin-chart-summary"><strong>{{ number_format($publishedArticles) }}</strong> published <span>Expand a category to explore its selections.</span></p>
@if ($publishedArticles === 0)
    <p class="admin-distribution-empty"><x-icon name="book" size="18" /><span>No published articles yet. Expand a category and show empty selections to inspect all available matches.</span></p>
@endif
<div class="admin-distribution" aria-label="Published article distribution">
    @foreach ($contentDistribution as $category)
        @php
            $totalSelections = count($category['selections']);
            $emptySelectionCount = count(array_filter($category['selections'], fn (array $selection): bool => $selection['count'] === 0));
            $allSelectionsEmpty = $totalSelections > 0 && $emptySelectionCount === $totalSelections;
            $emptySelectionLabel = 'Show '.number_format($emptySelectionCount).' empty '.($emptySelectionCount === 1 ? 'selection' : 'selections');
        @endphp
        <details class="admin-distribution-category" data-content-category>
            <summary>
                <span class="admin-distribution-chevron" aria-hidden="true"><x-icon name="arrow" size="16" /></span>
                <span class="admin-distribution-category-label">{{ $category['label'] }}<span>{{ number_format($totalSelections) }} {{ $totalSelections === 1 ? 'selection' : 'selections' }}</span></span>
                <span class="admin-distribution-total">{{ number_format($category['count']) }}<span class="sr-only"> published {{ $category['count'] === 1 ? 'article' : 'articles' }}</span></span>
            </summary>
            <div class="admin-distribution-content">
                @if ($allSelectionsEmpty)
                    <p class="admin-distribution-zero-state" role="status">Every selection currently has zero published articles. You can still inspect all {{ number_format($totalSelections) }} selections.</p>
                @endif
                <ul id="admin-category-selections-{{ $loop->index }}" aria-label="{{ $category['label'] }} selections">
                    @foreach ($category['selections'] as $selection)
                        <li class="admin-distribution-selection" data-selection-count="{{ $selection['count'] }}" @if ($selection['count'] === 0) hidden @endif>
                            <div><span>{{ $selection['label'] }}</span><strong>{{ number_format($selection['count']) }}<span class="sr-only"> published {{ $selection['count'] === 1 ? 'article' : 'articles' }}</span></strong></div>
                            <div class="admin-distribution-track" aria-hidden="true"><span style="width: {{ $selection['count'] / $distributionMax * 100 }}%"></span></div>
                        </li>
                    @endforeach
                </ul>
                @if ($emptySelectionCount > 0)
                    <button
                        class="admin-empty-selection-toggle"
                        type="button"
                        data-empty-selection-toggle
                        data-show-label="{{ $emptySelectionLabel }}"
                        data-hide-label="Hide {{ number_format($emptySelectionCount) }} empty {{ $emptySelectionCount === 1 ? 'selection' : 'selections' }}"
                        aria-expanded="false"
                        aria-controls="admin-category-selections-{{ $loop->index }}"
                    ><span data-empty-selection-label>{{ $emptySelectionLabel }}</span><x-icon name="arrow" size="16" class="admin-empty-selection-chevron" /></button>
                @endif
            </div>
        </details>
    @endforeach
</div>
<p class="admin-distribution-note">Bars share one scale across all selections. An article assigned to multiple categories counts once in each category, so category totals can exceed the unique published article total. Articles assigned to multiple subcategories count once in each matching selection.</p>
