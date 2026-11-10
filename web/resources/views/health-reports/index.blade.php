@extends('layouts.experience')
@section('title', 'Reports')
@section('authenticated-navigation', 'true')
@section('navigation')<x-app-navigation />@endsection
@section('content')
    <x-page-header eyebrow="Reports" title="Generate Report" description="A concise summary of measurements and assessment information recorded during a period you choose." />

    <section class="health-trends-panel" aria-labelledby="date-range-heading">
        <div class="health-trends-section-heading">
            <div>
                <h2 id="date-range-heading">Reporting period</h2>
                <p class="muted">Dates use Malaysia time (UTC+08:00).</p>
            </div>
            <a href="{{ route('health-reports.history') }}">Report History</a>
        </div>
        <form class="health-trends-filter" method="GET" action="{{ route('health-reports.index') }}">
            <fieldset>
                <legend>Choose dates</legend>
                <label for="start_date">From <input id="start_date" name="start_date" type="date" value="{{ old('start_date', $startDate) }}" required></label>
                @error('start_date')<span class="health-filter-error">{{ $message }}</span>@enderror
                <label for="end_date">To <input id="end_date" name="end_date" type="date" value="{{ old('end_date', $endDate) }}" required></label>
                @error('end_date')<span class="health-filter-error">{{ $message }}</span>@enderror
            </fieldset>
            <div class="health-filter-actions"><button type="submit">Generate Report</button></div>
        </form>
        @if ($errors->has('start_date') || $errors->has('end_date'))
            <p role="alert">Enter a valid date range with the start date on or before the end date.</p>
        @endif
    </section>

    @if ($hasDateRange)
        <div class="section-heading">
            <h2>Report</h2>
            <div class="experience-actions">
                <a class="button secondary" href="{{ route('health-reports.pdf', ['start_date' => $startDate, 'end_date' => $endDate]) }}">Download PDF</a>
                <button class="button secondary" type="button" onclick="window.print()">Print report</button>
            </div>
        </div>

        <section class="health-trends-panel" aria-labelledby="report-overview-heading">
            <h2 id="report-overview-heading">Report Overview</h2>
            <dl class="assessment-answer-list">
                <div><dt>Generated date</dt><dd>{{ \App\Support\DisplayTime::format($generatedAt, 'j M Y') }} MYT</dd></div>
                <div><dt>Reporting period</dt><dd>{{ $startDate }} to {{ $endDate }}</dd></div>
            </dl>
        </section>

        <section class="health-trends-panel" aria-labelledby="health-summary-heading">
            <h2 id="health-summary-heading">Health Summary</h2>
            <p class="muted">Latest recorded measurements in this period.</p>
            <div class="health-latest-grid">
                @foreach (\App\Models\HealthMeasurement::TYPES as $type)
                    @php($measurement = $latestMeasurements[$type])
                    <article class="health-latest-card">
                        <h3>{{ \App\Models\HealthMeasurement::LABELS[$type] }}</h3>
                        @if ($measurement)
                            <p class="health-latest-value">{{ $latestValues[$type] }} <span>{{ $measurement->unit }}</span></p>
                            <p class="health-latest-date">{{ \App\Support\DisplayTime::format($measurement->measured_at, 'j M Y, g:i A') }} MYT</p>
                        @else
                            <p class="health-latest-missing">No reading recorded in this period</p>
                        @endif
                    </article>
                @endforeach
            </div>
            <p><a href="{{ route('health-records.index') }}">View Health Records</a></p>
        </section>

        <section class="health-trends-panel" aria-labelledby="changes-heading">
            <h2 id="changes-heading">Changes During This Period</h2>
            @if ($changes)
                <ul>@foreach ($changes as $change)<li>{{ $change }}</li>@endforeach</ul>
            @else
                <p>No comparison is available because fewer than two measurements were recorded for each indicator.</p>
            @endif
            <p class="muted">Changes compare the earliest and latest recorded measurement of each type in this period.</p>
        </section>

        <section class="health-trends-panel" aria-labelledby="assessment-snapshot-heading">
            <h2 id="assessment-snapshot-heading">Latest Assessment Snapshot</h2>
            @if ($latestAssessment)
                @if ($latestAssessment->isCdc())
                    <p>Estimated risk level: <strong>{{ $latestAssessment->predicted_outcome === 1 ? 'Higher' : 'Lower' }}</strong></p>
                @else
                    <p>Recorded assessment result: <strong>{{ $latestAssessment->predicted_outcome === 1 ? 'Positive (1)' : 'Negative (0)' }}</strong></p>
                @endif
                <p>Assessment date: {{ \App\Support\DisplayTime::format($latestAssessment->assessment_date, 'j M Y') }}</p>
                <a href="{{ route('prediction.show', $latestAssessment->id) }}">View Assessment Details</a>
            @else
                <p>No assessment result was recorded during this period.</p>
                <a href="{{ route('dashboard') }}#latest-assessment-result">View Assessment Details</a>
            @endif
        </section>

        <section class="health-trends-panel" aria-labelledby="follow-up-heading">
            <h2 id="follow-up-heading">Follow-Up Links</h2>
            <ul>
                <li><a href="{{ route('health-records.create') }}">Add Health Update</a></li>
                <li><a href="{{ route('health-trends') }}">View Health Indicator Trends</a></li>
                <li><a href="{{ $latestAssessment ? route('prediction.show', $latestAssessment->id) : route('dashboard').'#latest-assessment-result' }}">View Assessment Details</a></li>
                <li><a href="{{ route('recommendations.index') }}">View Personalised Guidance</a></li>
            </ul>
        </section>

        <x-alert type="info">CarePulse is a preventive healthcare decision-support prototype. This report is not a diagnosis or medical advice and does not replace a healthcare professional.</x-alert>
    @endif
@endsection
