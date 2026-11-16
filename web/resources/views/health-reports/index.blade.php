@extends('layouts.experience')
@section('title', 'Reports')
@section('authenticated-navigation', 'true')
@section('navigation')<x-app-navigation />@endsection
@section('content')
    <x-page-header eyebrow="Reports" title="Generate Report" description="Choose a report type and reporting period." />

    <section id="date-range-heading" class="health-trends-panel" aria-labelledby="report-selection-heading">
        <div class="health-trends-section-heading">
            <div><h2 id="report-selection-heading">Report type and period</h2><p class="muted">Dates use Malaysia time (UTC+08:00).</p></div>
            <a href="{{ route('health-reports.history') }}">Report History</a>
        </div>
        <form class="health-trends-filter health-report-form" method="GET" action="{{ route('health-reports.index') }}">
            <fieldset class="health-report-type-fieldset">
                <legend>Choose a report type</legend>
                <div class="health-report-type-cards">
                    @foreach ($reportTypes as $type => $details)
                        @php
                            $card = match ($type) {
                                'progress_monitoring' => ['category' => 'HEALTH TRENDS', 'icon' => 'chart', 'purpose' => 'Review recorded measurements, changes and assessments across a selected period.', 'best' => 'Tracking how your recorded health information changes over time.'],
                                'consultation_summary' => ['category' => 'CONSULTATION PREP', 'icon' => 'book', 'purpose' => 'Organise dated health information for discussion with a qualified healthcare professional.', 'best' => 'Preparing for a healthcare consultation.'],
                                default => ['category' => 'HEALTH SNAPSHOT', 'icon' => 'heart', 'purpose' => 'A concise overview of your latest available recorded health information and estimated risk.', 'best' => 'Quickly reviewing your current health snapshot.'],
                            };
                        @endphp
                        <label class="health-report-type-card report-type-{{ $type }}">
                            <input type="radio" name="report_type" value="{{ $type }}" @checked(old('report_type', $reportType ?? 'personal_summary') === $type)>
                            <span class="health-report-card-content">
                                <span class="health-report-card-topline"><span class="health-report-category">{{ $card['category'] }}</span><x-icon :name="$card['icon']" size="20" /></span>
                                <strong>{{ $details['title'] }}</strong>
                                <small>{{ $card['purpose'] }}</small>
                                <small class="health-report-best"><b>Best for:</b> {{ $card['best'] }}</small>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('report_type')<span class="health-filter-error" role="alert">{{ $message }}</span>@enderror
            </fieldset>
            <fieldset class="health-report-date-fieldset">
                <legend>Reporting period</legend>
                <label for="start_date">From <input id="start_date" name="start_date" type="date" value="{{ old('start_date', $startDate) }}" required></label>
                @error('start_date')<span class="health-filter-error" role="alert">{{ $message }}</span>@enderror
                <label for="end_date">To <input id="end_date" name="end_date" type="date" value="{{ old('end_date', $endDate) }}" required></label>
                @error('end_date')<span class="health-filter-error" role="alert">{{ $message }}</span>@enderror
            </fieldset>
            <div class="health-filter-actions"><button type="submit">Generate Report</button></div>
        </form>
    </section>

    @if ($hasDateRange)
        <div class="experience-actions health-report-actions" role="group" aria-label="Report actions">
            <a class="button" href="{{ route('health-reports.pdf', $healthReport->id) }}">Download PDF</a>
            <button class="button secondary" type="button" onclick="window.print()">Print Report</button>
        </div>
        @if ($isLegacy)
            <section class="health-trends-panel" aria-labelledby="report-overview-heading">
                <h3 id="report-overview-heading">Report Overview</h3>
                <dl class="assessment-answer-list"><div><dt>Generated date</dt><dd>{{ \App\Support\DisplayTime::format($generatedAt, 'j M Y') }} MYT</dd></div><div><dt>Reporting period</dt><dd>{{ $startDate }} to {{ $endDate }}</dd></div><div><dt>Report type</dt><dd>Legacy Report</dd></div></dl>
            </section>
            <section class="health-trends-panel"><h3>Health Summary</h3><p class="muted">Latest recorded measurements in this period.</p><div class="health-latest-grid">
                @foreach (\App\Models\HealthMeasurement::TYPES as $type)
                    @php($measurement = $latestMeasurements[$type] ?? null)
                    <article class="health-latest-card"><h4>{{ \App\Models\HealthMeasurement::LABELS[$type] }}</h4>@if ($measurement)<p class="health-latest-value">{{ $measurement['value'] }} <span>{{ $measurement['unit'] }}</span></p><p class="health-latest-date">{{ \App\Support\DisplayTime::format(\Illuminate\Support\Carbon::parse($measurement['measured_at']), 'j M Y, g:i A') }} MYT</p>@else<p class="health-latest-missing">No reading recorded in this period</p>@endif</article>
                @endforeach
            </div><p><a href="{{ route('my-health') }}">View My Health</a></p></section>
            <section class="health-trends-panel"><h3>Changes During This Period</h3>@if ($changes)<ul class="health-report-change-list">@foreach ($changes as $change)<li>{{ $change }}</li>@endforeach</ul>@else<p>No comparison is available because fewer than two measurements were recorded for an indicator.</p>@endif</section>
            <section class="health-trends-panel"><h3>Latest Assessment Snapshot</h3>@include('health-reports.partials.latest-assessment')</section>
        @elseif ($reportType === 'consultation_summary')
            <header class="health-report-lead health-report-lead--consultation">
                <div class="health-report-lead-top"><span class="health-report-category">CONSULTATION PREP</span><span class="health-report-qualifier">Not a certified medical report</span></div>
                <h2>{{ $reportTitle }}</h2><p class="health-report-document-label">CarePulse-generated health information summary</p>
                <dl class="health-report-meta"><div><dt>Generated</dt><dd>{{ \App\Support\DisplayTime::format($generatedAt, 'j M Y') }} MYT</dd></div><div><dt>Reporting period</dt><dd>{{ $startDate }} to {{ $endDate }}</dd></div></dl>
            </header>
            <section class="health-trends-panel health-report-document-section" aria-labelledby="consultation-measurements-heading">
                <h3 id="consultation-measurements-heading">Available health information</h3>
                @if ($measurements) @include('health-reports.partials.measurements')
                @else <x-empty-state id="consultation-measurements-empty" title="No measurements available" description="No recorded measurements are available for this selected period."><a class="button secondary" href="{{ route('health-records.create') }}">Add Health Update</a></x-empty-state> @endif
            </section>
            <section class="health-trends-panel health-report-document-section" aria-labelledby="consultation-latest-assessment-heading"><h3 id="consultation-latest-assessment-heading">Latest estimated risk assessment</h3><div class="health-report-assessment health-report-assessment--consultation">@include('health-reports.partials.latest-assessment')</div></section>
            <section class="health-trends-panel health-report-document-section" aria-labelledby="consultation-history-heading"><h3 id="consultation-history-heading">Recent assessment history</h3>@include('health-reports.partials.assessment-history')</section>
            <section class="health-trends-panel health-report-document-section" aria-labelledby="discussion-topics-heading"><h3 id="discussion-topics-heading">Topics you may wish to discuss</h3><ul class="health-report-prompts"><li>Changes in your recorded measurements</li><li>Questions about your estimated risk result</li><li>Whether additional professional assessment may be appropriate</li><li>Missing or incomplete health records</li></ul></section>
        @elseif ($reportType === 'progress_monitoring')
            <header class="health-report-lead health-report-lead--progress">
                <div class="health-report-lead-top"><span class="health-report-category">HEALTH TRENDS</span><span class="health-report-generated">Generated {{ \App\Support\DisplayTime::format($generatedAt, 'j M Y') }} MYT</span></div>
                <h2>{{ $reportTitle }}</h2><p>Review recorded measurements, changes and assessments across the selected period.</p>
                <dl class="health-report-meta"><div><dt>Reporting period</dt><dd>{{ $startDate }} to {{ $endDate }}</dd></div></dl>
            </header>
            <section class="health-trends-panel" aria-labelledby="report-overview-heading">
                <h3 id="report-overview-heading">Report Overview</h3>
                <dl class="health-report-metrics"><div><dt>Available health records</dt><dd>{{ $healthRecordCount }}</dd></div><div><dt>Completed risk assessments</dt><dd>{{ $assessmentCount }}</dd></div></dl>
            </section>
            <section class="health-trends-panel" aria-labelledby="changes-heading"><h3 id="changes-heading">Health indicator changes</h3>
                @if ($changes)<ul class="health-report-change-list">@foreach ($changes as $change)<li>{{ $change }}</li>@endforeach</ul>
                @else<x-empty-state id="comparison-empty" title="No comparisons available" description="There are not enough recorded measurements in this period to compare earliest and latest values." />@endif
                <p class="muted">Changes describe recorded values and do not establish health improvement or deterioration.</p>
            </section>
            <section class="health-trends-panel" aria-labelledby="trends-heading"><h3 id="trends-heading">Health indicator trends</h3>
                @if (empty($measurements))<x-empty-state id="trend-no-measurements" title="No measurements in this period" description="No health measurements were recorded during the selected reporting period."><a class="button secondary" href="{{ route('health-records.create') }}">Add Health Update</a></x-empty-state>
                @elseif (empty($charts))<x-empty-state id="trend-insufficient-data" title="Not enough data to show a trend" description="At least two recorded measurements of the same indicator are needed to display a trend." />
                @else @foreach ($charts as $chart)<div class="health-report-chart">@include('components.line-chart', ['chart' => $chart])</div>@endforeach @endif
            </section>
            @if ($measurements)
                <section class="health-trends-panel" aria-labelledby="period-measurements-heading"><h3 id="period-measurements-heading">Detailed recorded measurements</h3><details class="health-report-details"><summary>View detailed recorded measurements</summary>@include('health-reports.partials.measurements')</details></section>
            @endif
            <section class="health-trends-panel" aria-labelledby="assessment-history-heading"><h3 id="assessment-history-heading">Risk assessment history</h3>@include('health-reports.partials.assessment-history')</section>
        @else
            <header class="health-report-lead health-report-lead--personal">
                <div class="health-report-lead-top"><span class="health-report-category">HEALTH SNAPSHOT</span><span class="health-report-generated">Generated {{ \App\Support\DisplayTime::format($generatedAt, 'j M Y') }} MYT</span></div>
                <h2>{{ $reportTitle }}</h2><p>Latest available measurements are shown below. Each measurement keeps its original recorded date.</p>
            </header>
            <section class="health-trends-panel health-report-personal-panel" aria-labelledby="personal-measurements-heading"><h3 id="personal-measurements-heading">Latest available health information</h3>@include('health-reports.partials.latest-measurements')</section>
            <section class="health-trends-panel health-report-personal-panel" aria-labelledby="personal-assessment-heading"><h3 id="personal-assessment-heading">Latest Assessment Snapshot</h3><div class="health-report-assessment">@include('health-reports.partials.latest-assessment')</div></section>
            <section class="health-trends-panel health-report-personal-panel"><h3>Preventive guidance</h3><p>Keep health records up to date and discuss questions about your measurements or estimated results with a qualified healthcare professional.</p><p><a href="{{ route('recommendations.index') }}">View your personalised guidance</a></p></section>
        @endif

        @if ($reportType === 'consultation_summary')
            <x-alert type="info" class="health-report-disclaimer">This document summarises user-recorded health information and model-estimated risk results for discussion with a qualified healthcare professional. Data may be user-entered, measurements may not be clinically verified, and model results are estimates. CarePulse does not provide a diagnosis. This is not a medical diagnosis or a substitute for professional clinical assessment. Missing records may make it incomplete.</x-alert>
        @else
            <x-alert type="info" class="health-report-disclaimer">CarePulse is a preventive healthcare decision-support prototype that summarises available stored records. Measurements may be user-entered and may not be clinically verified. Estimated results depend on model limitations. Missing records may make this report incomplete. This report is not a diagnosis or medical advice and does not replace professional clinical assessment.</x-alert>
        @endif
        <nav class="health-report-next-actions" aria-label="Report next actions"><strong>Next actions</strong><a href="{{ route('health-records.create') }}">Add Health Update</a><a href="{{ route('health-trends') }}">View Health Indicator Trends</a><a href="{{ $latestAssessment && ! empty($latestAssessment['id']) ? route('prediction.show', $latestAssessment['id']) : route('dashboard').'#latest-assessment-result' }}">View Assessment Details</a><a href="{{ route('recommendations.index') }}">View Personalised Guidance</a></nav>
    @endif
@endsection
