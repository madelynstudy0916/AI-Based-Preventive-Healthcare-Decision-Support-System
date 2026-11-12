@extends('layouts.experience')
@section('title', 'Health Indicator Trends')
@section('authenticated-navigation', 'true')
@section('navigation')<x-app-navigation :unread-notification-count="$unreadNotificationCount" />@endsection
@section('content')
    <x-page-header eyebrow="My Health" title="Health Indicator Trends" description="Track changes in the health measurements you have recorded over time." />

    <p class="health-trends-note">These charts show your recorded measurements for personal monitoring. CarePulse does not diagnose conditions or automatically change your diabetes-risk assessment based on these measurements.</p>

    <section class="health-latest" aria-labelledby="latest-measurements-heading">
        <div class="health-trends-section-heading">
            <h2 id="latest-measurements-heading">Latest Measurements</h2>
            <a href="{{ route('my-health', ['add' => 1]) }}#add-update">Add health update</a>
        </div>
        <div class="health-latest-grid">
            @foreach (\App\Models\HealthMeasurement::TYPES as $type)
                @php
                    $measurement = $latestMeasurements[$type];
                @endphp
                <article class="health-latest-card">
                    <h3>{{ \App\Models\HealthMeasurement::LABELS[$type] }}</h3>
                    @if ($measurement)
                        <p class="health-latest-value">{{ $measurement->displayValue() }} <span>{{ $measurement->unit }}</span></p>
                        <p class="health-latest-date">{{ \App\Support\DisplayTime::format($measurement->measured_at, 'j M Y, g:i A') }} MYT</p>
                    @else
                        <p class="health-latest-missing">No measurement yet</p>
                    @endif
                </article>
            @endforeach
        </div>
    </section>

    <section class="health-trends-panel" id="health-indicator-trends" aria-labelledby="health-trends-heading">
        <div class="health-trends-section-heading">
            <div>
                <h2 id="health-trends-heading">Recorded measurement trends</h2>
                <p class="muted">Filter your measurement history by date. Dates and times use Malaysia time (UTC+08:00).</p>
            </div>
        </div>

        <form class="health-trends-filter" method="GET" action="{{ route('health-trends') }}">
            <fieldset>
                <legend>Date range</legend>
                <label>From <input type="date" name="start_date" value="{{ $filters['start_date'] ?? '' }}"></label>
                @error('start_date')<span class="health-filter-error">{{ $message }}</span>@enderror
                <label>To <input type="date" name="end_date" value="{{ $filters['end_date'] ?? '' }}"></label>
                @error('end_date')<span class="health-filter-error">{{ $message }}</span>@enderror
            </fieldset>
            <label class="health-context-filter">Blood glucose context
                <select name="glucose_context">
                    <option value="">All</option>
                    @foreach (['fasting' => 'Fasting', 'before_meal' => 'Before meal', 'after_meal' => 'After meal', 'bedtime' => 'Bedtime', 'random' => 'Random / Other'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['glucose_context'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="health-filter-actions">
                <button type="submit">Apply filter</button>
                <a href="{{ route('health-trends') }}">Clear</a>
            </div>
        </form>

        @if (! $hasAnyMeasurements)
            <div class="health-trends-empty" role="status">
                <h3>No health measurements recorded yet.</h3>
                <p>Record measurements you already have from My Health to begin viewing trends.</p>
                <a class="button" href="{{ route('my-health', ['add' => 1]) }}#add-update">Add health update</a>
            </div>
        @elseif (! $hasMeasurementsInRange)
            <p class="health-trends-empty" role="status">No measurements were recorded in the selected date range or context.</p>
        @endif

        <div class="health-trends-grid">
            @foreach ($charts as $chart)
                <article class="health-trend-card" aria-labelledby="{{ $chart['type'] }}-heading">
                    <h3 id="{{ $chart['type'] }}-heading">{{ $chart['title'] }}</h3>
                    <p class="health-trend-description">{{ $chart['description'] }} Values are shown as recorded.</p>
                    @if ($chart['has_trend'])
                        @include('components.line-chart-plot', ['chart' => array_merge($chart, ['show_chart' => true])])
                    @else
                        @if ($chart['row_count'] === 1)
                            <p class="health-trend-empty">At least two measurements recorded at different times are needed to display a trend.</p>
                        @elseif ($chart['row_count'] === 0)
                            <p class="health-trend-empty">No {{ strtolower(\App\Models\HealthMeasurement::LABELS[$chart['type']]) }} measurements in this selection.</p>
                        @else
                            <p class="health-trend-empty">At least two measurements recorded at different times are needed to display a trend.</p>
                        @endif
                        @include('components.line-chart-plot', ['chart' => array_merge($chart, ['show_chart' => false])])
                    @endif
                </article>
            @endforeach
        </div>
    </section>
@endsection
