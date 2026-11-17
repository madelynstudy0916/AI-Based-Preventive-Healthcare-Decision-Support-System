@props(['records'])
@php
    $values = array_values(array_filter(array_column($records, 'bmi'), fn ($value) => $value !== null));
    $dates = array_map(fn ($row) => $row['date']->getTimestamp(), $records);
    $minDate = min($dates);
    $span = max($dates) - $minDate;
    $min = $values ? max(0, floor(min($values) - 1)) : 0;
    $max = $values ? ceil(max($values) + 1) : 1;
    $xFor = fn ($index) => $span > 0 ? 65 + ($dates[$index] - $minDate) / $span * 365 : 250;
    $yFor = fn ($value) => 190 - ($value - $min) / ($max - $min) * 150;
    $path = '';
    $segment = false;
    foreach ($records as $index => $row) {
        if ($row['bmi'] === null) { $segment = false; continue; }
        $path .= ($segment ? ' L ' : ' M ').$xFor($index).' '.$yFor($row['bmi']);
        $segment = true;
    }
    $first = count($records) > 1 ? $records[count($records) - 2]['bmi'] : null;
    $selected = $records[count($records) - 1]['bmi'];
@endphp
@if ($values)
    <div class="lifestyle-chart-scroll" role="region" tabindex="0" aria-label="BMI chart, scroll horizontally if needed">
    <svg class="lifestyle-chart lifestyle-bmi-chart" viewBox="0 0 500 260" role="img" aria-labelledby="bmi-chart-title bmi-chart-desc">
        <title id="bmi-chart-title">BMI across saved assessments</title>
        <desc id="bmi-chart-desc">Assessment date and time on the horizontal axis; saved BMI in kg/m² on the vertical axis. Focused numeric range {{ $min }} to {{ $max }}. A filled square identifies the selected assessment. Missing or inapplicable values break the line. Exact dates and values follow.</desc>
        @for ($tick = 0; $tick <= 3; $tick++)
            @php($value = $min + ($max - $min) * $tick / 3)
            <line class="lifestyle-grid-line" x1="55" y1="{{ $yFor($value) }}" x2="440" y2="{{ $yFor($value) }}" />
            <text class="lifestyle-axis-labels" x="47" y="{{ $yFor($value) + 4 }}" text-anchor="end">{{ number_format($value, 1) }}</text>
        @endfor
        <text class="lifestyle-axis-labels" x="55" y="19">BMI (kg/m²)</text>
        <path class="lifestyle-series-line" d="{{ trim($path) }}" fill="none" />
        @foreach ($records as $index => $row)
            @if ($row['bmi'] !== null)
                <g data-bmi-record="{{ $row['id'] }}" data-bmi-value="{{ $row['bmi'] }}">
                    <title>{{ $row['selected'] ? 'Selected' : 'Previous' }} · {{ \App\Support\DisplayTime::format($row['date']) }} MYT · {{ number_format($row['bmi'], 1) }} kg/m²</title>
                    @if ($row['selected'])<rect class="lifestyle-flag-point" x="{{ $xFor($index) - 5 }}" y="{{ $yFor($row['bmi']) - 5 }}" width="10" height="10" />
                    @else<circle class="lifestyle-clear-point" cx="{{ $xFor($index) }}" cy="{{ $yFor($row['bmi']) }}" r="5" />@endif
                    @if (count($records) <= 2 || $row['selected'])<text class="lifestyle-axis-labels" x="{{ $xFor($index) }}" y="{{ $yFor($row['bmi']) - 12 }}" text-anchor="middle">{{ number_format($row['bmi'], 1) }}</text>@endif
                </g>
            @endif
            @if ($loop->first || $loop->last)<text class="lifestyle-axis-labels" x="{{ $xFor($index) }}" y="215" text-anchor="{{ count($records) === 1 ? 'middle' : ($loop->first ? 'start' : 'end') }}">{{ \App\Support\DisplayTime::format($row['date'], 'j M Y') }}</text>@endif
        @endforeach
        <text class="lifestyle-axis-labels" x="250" y="246" text-anchor="middle">Assessment date (MYT) · ■ Selected</text>
    </svg>
    </div>
@else<p>No comparable saved adult BMI values are available.</p>@endif
@if (count($records) === 2)<p>Two-assessment comparison; this does not establish a long-term trend.</p>@endif
@if ($first !== null && $selected !== null)<p class="lifestyle-recorded-change">Recorded change: {{ sprintf('%+.1f', $selected - $first) }} kg/m² <span>since the previous compatible assessment.</span></p>@endif
<dl class="lifestyle-chart-values">
    @foreach ($records as $row)<div><dt>{{ $row['selected'] ? 'Selected' : 'Previous' }}<time>{{ \App\Support\DisplayTime::format($row['date']) }} MYT</time></dt><dd>{{ $row['bmi'] === null ? 'Not available' : number_format($row['bmi'], 1).' kg/m²' }}</dd></div>@endforeach
</dl>
