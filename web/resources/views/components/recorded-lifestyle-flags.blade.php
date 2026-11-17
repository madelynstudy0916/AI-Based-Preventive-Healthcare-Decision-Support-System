@props(['flags'])
@php
    $known = count(array_filter($flags, fn ($flag) => $flag['value'] !== null));
    $ends = [[300, 65], [430, 185], [300, 305], [170, 185]];
    $points = array_map(fn ($flag, $end) => $flag['value'] === null ? null : [300 + ($end[0] - 300) * $flag['value'], 185 + ($end[1] - 185) * $flag['value']], $flags, $ends);
@endphp
<section class="lifestyle-panel lifestyle-profile" aria-labelledby="flags-heading">
    <h2 id="flags-heading">Recorded lifestyle flags</h2>
    <p>Four review rules applied to the answers saved with this assessment.</p>
    <div class="lifestyle-profile-layout">
        <div>
            @if ($known >= 3)
                <details class="lifestyle-radar-disclosure" open>
                    <summary>Review profile chart</summary>
                    <div class="lifestyle-chart-scroll" role="region" tabindex="0" aria-label="Review profile chart, scroll horizontally if needed">
                    <svg class="lifestyle-chart lifestyle-radar" viewBox="0 0 600 355" role="img" aria-labelledby="flags-chart-title flags-chart-desc">
                        <title id="flags-chart-title">Recorded lifestyle review rules, binary scale 0 to 1</title>
                        <desc id="flags-chart-desc">0 means Not flagged, 1 means Flagged. Squares mark triggered rules; hollow circles mark rules not triggered at the centre. Missing rules break the line. Exact values and unavailable states follow in the state list.</desc>
                        <polygon class="lifestyle-grid-line" points="300,65 430,185 300,305 170,185" fill="none" />
                        @foreach ($ends as [$x, $y])<line class="lifestyle-grid-line" x1="300" y1="185" x2="{{ $x }}" y2="{{ $y }}" />@endforeach
                        @if ($known === 4)<polygon data-profile-fill points="{{ implode(' ', array_map(fn ($point) => implode(',', $point), $points)) }}" class="lifestyle-profile-fill" />@endif
                        @foreach ($points as $index => $point)
                            @php($next = $points[($index + 1) % 4])
                            @if ($point !== null && $next !== null)<line data-profile-segment class="lifestyle-series-line" x1="{{ $point[0] }}" y1="{{ $point[1] }}" x2="{{ $next[0] }}" y2="{{ $next[1] }}" />@endif
                        @endforeach
                        @foreach ($points as $index => $point)
                            @if ($point !== null)
                                <g data-flag="{{ $flags[$index]['key'] }}" data-value="{{ $flags[$index]['value'] }}">
                                    <title>{{ $flags[$index]['label'] }}: {{ $flags[$index]['value'] === 1 ? 'Flagged' : 'Not flagged' }}. {{ $flags[$index]['evidence'] }}</title>
                                    @if ($flags[$index]['value'] === 1)<rect class="lifestyle-flag-point" x="{{ $point[0] - 5 }}" y="{{ $point[1] - 5 }}" width="10" height="10" />
                                    @else<circle class="lifestyle-clear-point" cx="{{ $point[0] }}" cy="{{ $point[1] }}" r="5" />@endif
                                </g>
                            @endif
                        @endforeach
                        <g class="lifestyle-axis-labels">
                            <text x="300" y="25" text-anchor="middle">BMI above reference</text>
                            <text x="450" y="174">Low recorded<tspan x="450" dy="19">activity</tspan></text>
                            <text x="300" y="337" text-anchor="middle">Fruit/juice less than daily</text>
                            <text x="150" y="174" text-anchor="end">Vegetables less<tspan x="150" dy="19">than daily</tspan></text>
                            <text x="316" y="208">0 · Not flagged</text>
                            <text x="325" y="67">1 · Flagged</text>
                        </g>
                    </svg>
                    </div>
                </details>
            @else<p class="lifestyle-neutral-note">Too few available dimensions for a profile chart. All four review states are listed here.</p>@endif
            <p class="lifestyle-profile-caption">Shows which review rules were triggered, not severity or overall health.</p>
            <p class="lifestyle-chart-legend"><span><i class="lifestyle-state-marker is-clear" aria-hidden="true"></i>0 · Not flagged</span><span><i class="lifestyle-state-marker is-flagged" aria-hidden="true"></i>1 · Flagged</span><span><i class="lifestyle-state-marker is-unavailable" aria-hidden="true"></i>Not available</span></p>
        </div>
        <dl class="lifestyle-flag-list">
            @foreach ($flags as $flag)
                <div data-review-state="{{ $flag['key'] }}" data-state="{{ $flag['value'] === null ? 'unavailable' : $flag['value'] }}">
                    <dt>{{ $flag['label'] }} <strong>{{ $flag['value'] === null ? 'Not available' : ($flag['value'] === 1 ? 'Flagged' : 'Not flagged') }}</strong></dt>
                    <dd>{{ $flag['evidence'] }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
</section>
