@props(['flags'])
@php
    $ends = [[210, 75], [305, 170], [210, 265], [115, 170]];
    $points = array_map(fn ($flag, $end) => $flag['value'] === null ? null : [210 + ($end[0] - 210) * $flag['value'], 170 + ($end[1] - 170) * $flag['value']], $flags, $ends);
@endphp
<section class="lifestyle-panel lifestyle-profile" aria-labelledby="flags-heading">
    <h2 id="flags-heading">Review your saved lifestyle answers</h2>
    <p>Based on saved answers; these rules do not explain the model's prediction.</p>
    <div class="lifestyle-profile-layout">
        <div class="lifestyle-radar-panel">
            <h3>Recorded lifestyle flags</h3>
            <p>This chart shows which review rules were triggered by your saved answers.</p>
            <div class="lifestyle-chart-scroll" role="region" tabindex="0" aria-label="Binary review rule chart; scroll if needed">
                <svg class="lifestyle-chart lifestyle-radar" viewBox="0 0 420 335" role="img" aria-labelledby="flags-chart-title flags-chart-desc">
                    <title id="flags-chart-title">Recorded lifestyle review rules, binary scale 0 to 1</title>
                    <desc id="flags-chart-desc">0 at the centre means review rule not triggered. 1 at an axis endpoint means review suggested. Unavailable rules have no point and break connecting lines. The table and cards provide every value and explanation. Shape and area do not measure health.</desc>
                    <polygon class="lifestyle-grid-line" points="210,75 305,170 210,265 115,170" fill="none" />
                    @foreach ($ends as $index => [$x, $y])<line class="lifestyle-grid-line {{ $flags[$index]['value'] === null ? 'is-unavailable' : '' }}" x1="210" y1="170" x2="{{ $x }}" y2="{{ $y }}" />@endforeach
                    @foreach ($points as $index => $point)
                        @php($next = $points[($index + 1) % 4])
                        @if ($point !== null && $next !== null)<line data-profile-segment class="lifestyle-series-line lifestyle-review-connector" x1="{{ $point[0] }}" y1="{{ $point[1] }}" x2="{{ $next[0] }}" y2="{{ $next[1] }}" />@endif
                    @endforeach
                    @foreach ($points as $index => $point)
                        @if ($point !== null)
                            <g data-flag="{{ $flags[$index]['key'] }}" data-value="{{ $flags[$index]['value'] }}">
                                @if ($flags[$index]['value'] === 1)<rect class="lifestyle-flag-point" x="{{ $point[0] - 5 }}" y="{{ $point[1] - 5 }}" width="10" height="10" />
                                @else<circle class="lifestyle-clear-point" cx="{{ $point[0] }}" cy="{{ $point[1] }}" r="5" />@endif
                            </g>
                        @endif
                    @endforeach
                    <g class="lifestyle-axis-labels">
                        <text x="210" y="37" text-anchor="middle">BMI review</text>
                        <text x="317" y="161">Non-work<tspan x="317" dy="18">activity</tspan></text>
                        <text x="210" y="295" text-anchor="middle">Fruit including<tspan x="210" dy="18">pure juice</tspan></text>
                        <text x="103" y="175" text-anchor="end">Vegetables</text>
                        <text data-scale="0" x="221" y="174">0</text>
                        <text data-scale="1" x="221" y="79">1</text>
                    </g>
                </svg>
            </div>
            <p class="lifestyle-chart-legend"><span><i class="lifestyle-state-marker is-clear" aria-hidden="true"></i>0 · Rule not triggered</span><span><i class="lifestyle-state-marker is-flagged" aria-hidden="true"></i>1 · Review suggested</span><span><i class="lifestyle-state-marker is-unavailable" aria-hidden="true"></i>Unavailable · No point</span></p>
            <table class="lifestyle-data-table">
                <caption>Text equivalent of review rules</caption>
                <thead><tr><th scope="col">Indicator</th><th scope="col">Rule result</th></tr></thead>
                <tbody>@foreach ($flags as $flag)<tr><th scope="row">{{ $flag['name'] }}</th><td>{{ $flag['value'] === null ? 'Unavailable' : $flag['value'] }}</td></tr>@endforeach</tbody>
            </table>
            <p class="lifestyle-profile-caption">Binary review prompts, not severity, overall health or model influence. Unavailable values are never treated as zero.</p>
        </div>
        <div class="lifestyle-review-cards" data-lifestyle-review-cards>
            @foreach ($flags as $flag)
                <article id="review-{{ $flag['key'] }}" class="lifestyle-review-card" data-review-state="{{ $flag['key'] }}" data-state="{{ $flag['value'] === null ? 'unavailable' : $flag['value'] }}">
                    <h3><x-icon :name="$flag['icon']" size="22" />{{ $flag['name'] }}</h3>
                    <p class="lifestyle-saved-value">{{ $flag['saved'] }}</p>
                    <p class="lifestyle-review-status"><x-icon :name="$flag['value'] === null ? 'clock' : ($flag['value'] === 1 ? 'assessment' : 'check-circle')" size="18" />{{ $flag['status'] }}</p>
                    <p>{{ $flag['explanation'] }}</p>
                    <p><strong>Next step:</strong> {{ $flag['next'] }} <a href="{{ $flag['action'] }}">{{ $flag['action_label'] }}</a></p>
                    <details class="lifestyle-evidence">
                        <summary id="review-toggle-{{ $flag['key'] }}" aria-controls="review-evidence-{{ $flag['key'] }}"><span data-review-toggle-label>Why this is shown</span><span class="sr-only">: {{ $flag['name'] }}</span><x-icon name="chevron-down" size="18" /></summary>
                        <div id="review-evidence-{{ $flag['key'] }}" role="region" aria-labelledby="review-toggle-{{ $flag['key'] }}"><p><strong>Rule:</strong> {{ $flag['rule'] }}</p><p><strong>Calculation:</strong> {{ $flag['calculation'] }}</p><p><strong>Reference:</strong> <a href="{{ $flag['reference_url'] }}">{{ $flag['reference'] }}</a></p><p><strong>Limitations:</strong> {{ $flag['limitations'] }}</p></div>
                    </details>
                </article>
            @endforeach
        </div>
    </div>
</section>
