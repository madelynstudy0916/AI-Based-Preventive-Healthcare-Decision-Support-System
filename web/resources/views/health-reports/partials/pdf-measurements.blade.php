@if ($measurements)
    <table class="measurement-table"><thead><tr><th class="indicator">Indicator</th><th class="value">Value</th><th class="unit">Unit</th><th class="recorded">Recorded date</th></tr></thead><tbody>
        @foreach ($measurements as $measurement)
            <tr><td>{{ $measurement['label'] }}</td><td>{{ $measurement['value'] }}</td><td>{{ $measurement['unit'] }}</td><td>{{ \App\Support\DisplayTime::format(\Illuminate\Support\Carbon::parse($measurement['measured_at']), 'j M Y, g:i A') }} MYT</td></tr>
        @endforeach
    </tbody></table>
@else
    <p>No health measurements were recorded in the selected period.</p>
@endif
