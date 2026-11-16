@if ($measurements)
    <div class="table-wrap" role="region" tabindex="0" aria-label="Recorded health measurements">
        <table>
            <thead><tr><th scope="col">Measurement</th><th scope="col">Value</th><th scope="col">Recorded date</th></tr></thead>
            <tbody>
            @foreach ($measurements as $measurement)
                <tr>
                    <th scope="row">{{ $measurement['label'] }}</th>
                    <td>{{ $measurement['value'] }} {{ $measurement['unit'] }}</td>
                    <td>{{ \App\Support\DisplayTime::format(\Illuminate\Support\Carbon::parse($measurement['measured_at']), 'j M Y, g:i A') }} MYT</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@else
    <p>No health measurements were recorded in the selected period.</p>
@endif
