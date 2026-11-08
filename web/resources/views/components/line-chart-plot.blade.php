@php
    $chartId = 'chart-'.str($chart['title'])->slug();
    $width = 760;
    $height = 320;
    $left = 76;
    $right = 22;
    $top = 18;
    $bottom = 64;
    $plotWidth = $width - $left - $right;
    $plotHeight = $height - $top - $bottom;
    $dates = $chart['dates'];
    $dateCount = count($dates);
    $values = collect($chart['series'])
        ->flatMap(fn (array $series) => $series['values'])
        ->filter(fn ($value) => is_numeric($value))
        ->map(fn ($value) => (float) $value);
    $hasValues = $values->isNotEmpty();
    $min = $chart['fixed_min'] ?? ($hasValues ? $values->min() : 0);
    $max = $chart['fixed_max'] ?? ($hasValues ? $values->max() : 1);
    if (! isset($chart['fixed_min']) && $min === $max) {
        $padding = max(abs($min) * 0.1, 1);
        $min -= $padding;
        $max += $padding;
    } elseif (! isset($chart['fixed_min'])) {
        $padding = ($max - $min) * 0.1;
        $min -= $padding;
        $max += $padding;
    }
    $xFor = fn (int $index) => $dateCount > 1
        ? $left + ($index * $plotWidth / ($dateCount - 1))
        : $left + ($plotWidth / 2);
    $yFor = fn (float $value) => $top + (($max - $value) * $plotHeight / ($max - $min));
    $labelIndexes = $dateCount <= 5
        ? range(0, max(0, $dateCount - 1))
        : array_values(array_unique([0, (int) floor(($dateCount - 1) / 2), $dateCount - 1]));
@endphp

@if ($hasValues && ($chart['show_chart'] ?? true))
    <div class="chart-scroll" role="region" tabindex="0" aria-label="{{ $chart['title'] }} chart, horizontally scrollable">
        <svg
            class="line-chart"
            viewBox="0 0 {{ $width }} {{ $height }}"
            role="img"
            aria-labelledby="{{ $chartId }}-title {{ $chartId }}-description"
            xmlns="http://www.w3.org/2000/svg"
        >
            <title id="{{ $chartId }}-title">{{ $chart['title'] }}</title>
            <desc id="{{ $chartId }}-description">{{ $chart['description'] }} Horizontal axis: measurement date and time. Vertical axis: {{ $chart['axis_label'] }}.</desc>

            @for ($tick = 0; $tick <= 4; $tick++)
                @php
                    $tickValue = $max - (($max - $min) * $tick / 4);
                    $tickY = $top + ($plotHeight * $tick / 4);
                @endphp
                <line class="grid-line" x1="{{ $left }}" y1="{{ $tickY }}" x2="{{ $width - $right }}" y2="{{ $tickY }}"></line>
                <text x="{{ $left - 10 }}" y="{{ $tickY + 4 }}" text-anchor="end">{{ number_format($tickValue, $chart['unit'] === '%' ? 0 : 1) }}</text>
            @endfor

            <line class="axis-line" x1="{{ $left }}" y1="{{ $top }}" x2="{{ $left }}" y2="{{ $top + $plotHeight }}"></line>
            <line class="axis-line" x1="{{ $left }}" y1="{{ $top + $plotHeight }}" x2="{{ $width - $right }}" y2="{{ $top + $plotHeight }}"></line>
            <text x="18" y="{{ $top + ($plotHeight / 2) }}" text-anchor="middle" transform="rotate(-90 18 {{ $top + ($plotHeight / 2) }})">{{ $chart['axis_label'] }}</text>
            <text x="{{ $left + ($plotWidth / 2) }}" y="{{ $height - 8 }}" text-anchor="middle">Measurement date and time</text>

            @foreach ($chart['series'] as $series)
                @php
                    $path = '';
                    $inSegment = false;
                    foreach ($series['values'] as $index => $value) {
                        if (! is_numeric($value)) {
                            $inSegment = false;
                            continue;
                        }
                        $command = $inSegment ? 'L' : 'M';
                        $path .= $command.' '.$xFor($index).' '.$yFor((float) $value).' ';
                        $inSegment = true;
                    }
                @endphp
                @if ($path !== '')
                    <path data-series-index="{{ $loop->index }}" d="{{ trim($path) }}" fill="none" stroke="{{ ($chart['theme_series'] ?? false) ? 'var(--cp-chart-series-'.$loop->iteration.', '.$series['color'].')' : $series['color'] }}" stroke-width="3" @if ($series['dash'] !== '') stroke-dasharray="{{ $series['dash'] }}" @endif></path>
                    @foreach ($series['values'] as $index => $value)
                        @if (is_numeric($value))
                            @if ($series['marker'] === 'square')
                                <rect data-series-index="{{ $loop->parent->index }}" x="{{ $xFor($index) - 4 }}" y="{{ $yFor((float) $value) - 4 }}" width="8" height="8" fill="{{ ($chart['theme_series'] ?? false) ? 'var(--cp-surface)' : 'white' }}" stroke="{{ ($chart['theme_series'] ?? false) ? 'var(--cp-chart-series-'.$loop->parent->iteration.', '.$series['color'].')' : $series['color'] }}" stroke-width="2"></rect>
                            @else
                                <circle data-series-index="{{ $loop->parent->index }}" cx="{{ $xFor($index) }}" cy="{{ $yFor((float) $value) }}" r="4" fill="{{ ($chart['theme_series'] ?? false) ? 'var(--cp-surface)' : 'white' }}" stroke="{{ ($chart['theme_series'] ?? false) ? 'var(--cp-chart-series-'.$loop->parent->iteration.', '.$series['color'].')' : $series['color'] }}" stroke-width="2"></circle>
                            @endif
                        @endif
                    @endforeach
                @endif
            @endforeach

            @foreach ($labelIndexes as $index)
                <text x="{{ $xFor($index) }}" y="{{ $top + $plotHeight + 20 }}" text-anchor="middle">{{ \App\Support\DisplayTime::format(new \DateTimeImmutable($dates[$index]), 'm-d H:i') }}</text>
            @endforeach
        </svg>
    </div>
    @if (count($chart['series']) > 1)
        <div class="legend" aria-label="Chart series">
            @foreach ($chart['series'] as $series)
                <span class="legend-item" style="color: {{ ($chart['theme_series'] ?? false) ? 'var(--cp-chart-series-'.$loop->iteration.', '.$series['color'].')' : $series['color'] }}">
                    <span class="legend-mark {{ $series['dash'] !== '' ? 'dashed' : '' }}" aria-hidden="true"></span>
                    <span>{{ $series['label'] }}</span>
                </span>
            @endforeach
        </div>
    @endif
@elseif (! $hasValues && ! ($chart['suppress_empty_message'] ?? false))
    <p class="muted">No non-missing values are available for this chart in the selected dates.</p>
@endif

<details class="chart-data">
    <summary>View data table for {{ $chart['title'] }}</summary>
    <div class="table-wrap" role="region" tabindex="0" aria-label="Scrollable data table for {{ $chart['title'] }}">
        <table>
            <thead>
            <tr>
                <th scope="col">Measurement date and time</th>
                @foreach ($chart['series'] as $series)
                    <th scope="col">{{ $series['label'] }} ({{ $chart['unit'] }})</th>
                @endforeach
                @foreach ($chart['table_columns'] ?? [] as $label => $values)
                    <th scope="col">{{ $label }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody>
            @foreach ($dates as $index => $date)
                <tr>
                    <th scope="row">{{ \App\Support\DisplayTime::format(new \DateTimeImmutable($date), 'Y-m-d H:i') }} MYT</th>
                    @foreach ($chart['series'] as $series)
                        <td>
                            @if (is_numeric($series['values'][$index] ?? null))
                                {{ number_format((float) $series['values'][$index], 1) }} {{ $chart['unit'] }}
                            @elseif (in_array($chart['unit'], ['mg/dL', 'kg/m²', 'mm Hg'], true))
                                Missing (zero sentinel)
                            @else
                                Not available
                            @endif
                        </td>
                    @endforeach
                    @foreach ($chart['table_columns'] ?? [] as $values)
                        <td>{{ $values[$index] ?? 'Not recorded' }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</details>
