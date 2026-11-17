@props(['rows', 'unit', 'title', 'precision' => 0, 'minimumMax' => 1])
@php
    $largest = max($minimumMax, ...array_map(fn ($row) => $row['value'] ?? 0, $rows));
    $step = 10 ** floor(log10(max($largest, .01)));
    $maximum = ceil($largest * 1.1 / $step) * $step;
    $height = count($rows) * 72 + 58;
@endphp
<div class="lifestyle-chart-scroll" role="region" tabindex="0" aria-label="{{ $title }} chart, scroll horizontally if needed">
<svg class="lifestyle-chart lifestyle-bars" viewBox="0 0 500 {{ $height }}" role="img" aria-label="{{ $title }}. Horizontal axis: {{ $unit }}, from 0 to {{ $maximum }}. Exact values listed below.">
    @for ($tick = 0; $tick <= 4; $tick++)
        @php($x = 30 + $tick * 110)
        <line class="lifestyle-grid-line" x1="{{ $x }}" y1="34" x2="{{ $x }}" y2="{{ $height - 42 }}" />
        <text class="lifestyle-axis-labels" x="{{ $x }}" y="{{ $height - 23 }}" text-anchor="middle">{{ number_format($maximum * $tick / 4, $maximum < 10 ? 2 : 0) }}</text>
    @endfor
    @foreach ($rows as $row)
        @php($y = $loop->index * 72 + 20)
        <text class="lifestyle-axis-labels" x="30" y="{{ $y }}">{{ $row['label'] }}</text>
        <text class="lifestyle-axis-labels" x="470" y="{{ $y }}" text-anchor="end" font-weight="700">{{ $row['value'] === null ? 'Not available' : number_format($row['value'], $precision) }}</text>
        @if ($row['value'] !== null)
            <rect data-bar-value="{{ $row['value'] }}" class="lifestyle-value-bar {{ ($row['selected'] ?? false) ? 'is-selected' : '' }}" x="30" y="{{ $y + 15 }}" width="{{ 440 * $row['value'] / $maximum }}" height="14"><title>{{ $row['label'] }}: {{ number_format($row['value'], $precision) }} {{ $unit }}</title></rect>
            @if ($row['value'] == 0)<circle data-zero-marker cx="30" cy="{{ $y + 22 }}" r="5" class="lifestyle-clear-point"><title>{{ $row['label'] }}: 0 {{ $unit }}</title></circle>@endif
        @endif
    @endforeach
    <text class="lifestyle-axis-labels" x="250" y="{{ $height - 2 }}" text-anchor="middle">{{ $unit }} · shared scale</text>
</svg>
</div>
<dl class="lifestyle-chart-values">
    @foreach ($rows as $row)<div><dt>{{ $row['label'] }}@isset($row['date'])<time>{{ \App\Support\DisplayTime::format($row['date']) }} MYT</time>@endisset</dt><dd>{{ $row['value'] === null ? 'Not available' : number_format($row['value'], $precision).' '.$unit }}</dd></div>@endforeach
</dl>
