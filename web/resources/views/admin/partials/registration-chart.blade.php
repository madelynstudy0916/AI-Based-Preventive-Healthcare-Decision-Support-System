@php
    $points = $activity['trend'];
    $ceiling = max(4, (int) ceil(max(array_column($points, 'count')) / 4) * 4);
    $step = 600 / count($points);
    $barWidth = min(42, $step * .58);
@endphp
<div class="admin-chart-viewport" role="region" aria-label="Registration chart; scroll horizontally on smaller screens" tabindex="0">
<div class="admin-chart-plot" data-chart-plot>
    <svg class="admin-registration-chart" viewBox="0 0 680 270" role="group" aria-label="Daily user registrations, {{ $activity['range'] }}">
        <text x="50" y="16" class="admin-axis-title">New users</text>
        @for ($tick = 0; $tick <= 4; $tick++)
            @php
                $y = 222 - $tick * 46;
            @endphp
            <line x1="50" y1="{{ $y }}" x2="650" y2="{{ $y }}" class="admin-chart-gridline" />
            <text x="38" y="{{ $y + 4 }}" text-anchor="end">{{ $ceiling * $tick / 4 }}</text>
        @endfor
        @foreach ($points as $point)
            @php
                $x = 50 + $loop->index * $step + ($step - $barWidth) / 2;
                $height = $point['count'] / $ceiling * 184;
                $tooltip = $point['label'].': '.$point['count'].' new '.($point['count'] === 1 ? 'user' : 'users');
            @endphp
            <g>
                <rect class="admin-chart-bar" x="{{ $x }}" y="{{ 222 - $height }}" width="{{ $barWidth }}" height="{{ $height }}" rx="4" />
                <rect class="admin-chart-hit" x="{{ 50 + $loop->index * $step }}" y="32" width="{{ $step }}" height="194" tabindex="0" role="img" aria-label="{{ $tooltip }}" data-tooltip="{{ $tooltip }}"><title>{{ $tooltip }}</title></rect>
                @if (count($points) <= 7 || $loop->index % 5 === 0 || $loop->last)
                    <text x="{{ $x + $barWidth / 2 }}" y="246" text-anchor="middle">{{ $point['label'] }}</text>
                @endif
            </g>
        @endforeach
        <text x="650" y="266" text-anchor="end" class="admin-axis-title">Date (MYT)</text>
    </svg>
    <div class="admin-chart-tooltip" data-chart-tooltip hidden aria-hidden="true"></div>
</div>
</div>
@if ($activity['registrations'] === 0)
    <p class="admin-chart-empty">No registrations during this period. Every day is shown above.</p>
@endif
<details class="admin-chart-data">
    <summary>View registration data</summary>
    <div class="table-wrap" role="region" aria-label="Daily registration counts" tabindex="0">
        <table>
            <caption class="sr-only">Regular user registrations by Malaysia calendar date</caption>
            <thead><tr><th scope="col">Date (MYT)</th><th scope="col">New users</th></tr></thead>
            <tbody>@foreach ($points as $point)<tr><th scope="row">{{ $point['date'] }}</th><td>{{ number_format($point['count']) }}</td></tr>@endforeach</tbody>
        </table>
    </div>
</details>
