@if ($latestMeasurements && collect($latestMeasurements)->filter()->isNotEmpty())
    <div class="health-latest-grid">
        @foreach (\App\Models\HealthMeasurement::TYPES as $type)
            @php($measurement = $latestMeasurements[$type] ?? null)
            <article class="health-latest-card">
                <h4>{{ \App\Models\HealthMeasurement::LABELS[$type] }}</h4>
                @if ($measurement)
                    <p class="health-latest-value"><strong>{{ $measurement['value'] }}</strong> <span>{{ $measurement['unit'] }}</span></p>
                    <p class="health-latest-date">Recorded {{ \App\Support\DisplayTime::format(\Illuminate\Support\Carbon::parse($measurement['measured_at']), 'j M Y, g:i A') }} MYT</p>
                @else
                    <p class="health-latest-missing">No reading available</p>
                @endif
            </article>
        @endforeach
    </div>
@else
    <x-empty-state id="snapshot-measurements-empty" title="No health measurements available" description="No stored measurements are available to show in this snapshot."><a class="button secondary" href="{{ route('health-records.create') }}">Add Health Update</a></x-empty-state>
@endif
