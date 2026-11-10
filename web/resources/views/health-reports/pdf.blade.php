<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <x-page-title title="CarePulse Report" />
    @include('layouts.partials.favicon')
    <style>
        body { color: #20302E; font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        h1 { margin-bottom: 4px; font-size: 22px; }
        h2 { margin: 0 0 8px; font-size: 15px; }
        h3 { margin: 0 0 5px; font-size: 12px; }
        p, li { line-height: 1.5; }
        .muted { color: #596763; }
        .section { margin: 14px 0; padding: 12px; border: 1px solid #DCE5E1; page-break-inside: avoid; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 7px; border: 1px solid #DCE5E1; text-align: left; }
        .disclaimer { margin-top: 18px; padding: 10px; border: 1px solid #819b8c; }
    </style>
</head>
<body>
    <h1>CarePulse Report</h1>
    <section class="section">
        <h2>Report Overview</h2>
        <p><strong>Generated date:</strong> {{ \App\Support\DisplayTime::format($generatedAt, 'j M Y') }} MYT</p>
        <p><strong>Reporting period:</strong> {{ $startDate }} to {{ $endDate }}</p>
    </section>

    <section class="section">
        <h2>Health Summary</h2>
        <p class="muted">Latest recorded measurements in this period.</p>
        <table><thead><tr><th>Measurement</th><th>Latest reading</th><th>Recorded</th></tr></thead><tbody>
            @foreach (\App\Models\HealthMeasurement::TYPES as $type)
                @php($measurement = $latestMeasurements[$type])
                <tr><td>{{ \App\Models\HealthMeasurement::LABELS[$type] }}</td>
                    @if ($measurement)
                        <td>{{ $latestValues[$type] }} {{ $measurement->unit }}</td>
                        <td>{{ \App\Support\DisplayTime::format($measurement->measured_at, 'j M Y, g:i A') }} MYT</td>
                    @else
                        <td colspan="2">No reading recorded in this period</td>
                    @endif
                </tr>
            @endforeach
        </tbody></table>
    </section>

    <section class="section">
        <h2>Changes During This Period</h2>
        @if ($changes)<ul>@foreach ($changes as $change)<li>{{ $change }}</li>@endforeach</ul>
        @else<p>No comparison is available because fewer than two measurements were recorded for each indicator.</p>@endif
        <p class="muted">Changes compare the earliest and latest recorded measurement of each type in this period.</p>
    </section>

    <section class="section">
        <h2>Latest Assessment Snapshot</h2>
        @if ($latestAssessment)
            @if ($latestAssessment->isCdc())<p>Estimated risk level: <strong>{{ $latestAssessment->predicted_outcome === 1 ? 'Higher' : 'Lower' }}</strong></p>
            @else<p>Recorded assessment result: <strong>{{ $latestAssessment->predicted_outcome === 1 ? 'Positive (1)' : 'Negative (0)' }}</strong></p>@endif
            <p>Assessment date: {{ \App\Support\DisplayTime::format($latestAssessment->assessment_date, 'j M Y') }}</p>
        @else
            <p>No assessment result was recorded during this period.</p>
        @endif
    </section>

    <section class="section">
        <h2>Follow-Up Links</h2>
        <ul>
            <li><a href="{{ route('health-records.create') }}">Add Health Update</a></li>
            <li><a href="{{ route('health-trends') }}">View Health Indicator Trends</a></li>
            <li><a href="{{ $latestAssessment ? route('prediction.show', $latestAssessment->id) : route('dashboard').'#latest-assessment-result' }}">View Assessment Details</a></li>
            <li><a href="{{ route('recommendations.index') }}">View Personalised Guidance</a></li>
        </ul>
    </section>

    <aside class="disclaimer"><strong>Disclaimer:</strong> CarePulse is a preventive healthcare decision-support prototype. This report is not a diagnosis or medical advice and does not replace a healthcare professional.</aside>
</body>
</html>
