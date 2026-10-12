<article class="chart-card">
    <h3>{{ $chart['title'] }}</h3>
    <p class="chart-description">{{ $chart['description'] }}</p>
    @include('components.line-chart-plot', ['chart' => $chart])
</article>
