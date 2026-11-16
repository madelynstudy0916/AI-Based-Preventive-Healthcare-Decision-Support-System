<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>CarePulse - {{ $reportTitle }}</title>
    <style>
        @page { size: A4; margin: 16mm 15mm; }
        body { color: #20302E; font-family: DejaVu Sans, sans-serif; font-size: 10.5px; line-height: 1.45; }
        h1 { margin: 4px 0 5px; color: #20302E; font-size: 22px; line-height: 1.2; page-break-after: avoid; }
        h2 { margin: 0 0 7px; color: #20302E; font-size: 13px; line-height: 1.25; page-break-after: avoid; }
        p, li { line-height: 1.45; }
        .document-header { margin-bottom: 15px; page-break-inside: avoid; }
        .brand { color: #32756F; font-size: 12px; font-weight: bold; letter-spacing: .08em; text-transform: uppercase; }
        .identity { display: inline-block; margin: 11px 0 0; padding: 3px 7px; border-left: 3px solid #32756F; background: #F1F5F4; color: #20302E; font-size: 8.5px; font-weight: bold; letter-spacing: .09em; }
        .identity--personal { border-left-color: #1E488F; color: #1E488F; background: #EEF3FA; }
        .identity--progress { border-left-color: #00804C; color: #00663D; background: #EEF5F0; }
        .identity--consultation { border-left-color: #7046A0; color: #60358E; background: #F4F1F8; }
        .identity--legacy { border-left-color: #596763; color: #40504C; }
        .document-description { margin: 4px 0; color: #40504C; }
        .metadata { margin: 10px 0 0; padding-top: 7px; border-top: 1px solid #DCE5E1; }
        .metadata p { margin: 3px 0; }
        .section { margin: 13px 0; padding-bottom: 9px; border-bottom: 1px solid #DCE5E1; }
        .section p:first-child { margin-top: 0; }
        .section p:last-child { margin-bottom: 0; }
        .muted { color: #596763; }
        table { width: 100%; margin-top: 6px; border-collapse: collapse; table-layout: fixed; page-break-inside: auto; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; break-inside: avoid; }
        th, td { padding: 5px 6px; border-bottom: 1px solid #DCE5E1; text-align: left; vertical-align: top; overflow-wrap: break-word; }
        th { background: #F1F5F4; color: #20302E; font-size: 9px; }
        .measurement-table .indicator { width: 24%; }
        .measurement-table .value { width: 16%; }
        .measurement-table .unit { width: 13%; }
        .measurement-table .recorded { width: 47%; }
        .assessment-table .date { width: 18%; }
        .assessment-table .risk { width: 22%; }
        .assessment-table .score { width: 15%; }
        .assessment-table .model { width: 45%; }
        .model-warning { margin: 0 0 8px; padding: 7px 9px; border-left: 3px solid #596763; background: #F1F5F4; color: #33413D; }
        .disclaimer { margin-top: 16px; padding: 9px 10px; border: 1.5px solid #32756F; background: #F5FAF8; page-break-inside: avoid; break-inside: avoid; }
        .topics { margin: 0; padding-left: 18px; }
        .topics li { margin: 3px 0; }
        .keep-together { page-break-inside: avoid; break-inside: avoid; }
    </style>
</head>
<body>
    <header class="document-header">
        <div class="brand">CarePulse</div>
        @if ($isLegacy)
            <p class="identity identity--legacy">HISTORICAL REPORT</p>
        @elseif ($reportType === 'progress_monitoring')
            <p class="identity identity--progress">HEALTH TRENDS</p>
        @elseif ($reportType === 'consultation_summary')
            <p class="identity identity--consultation">CONSULTATION PREP</p>
        @else
            <p class="identity identity--personal">HEALTH SNAPSHOT</p>
        @endif
        <h1>{{ $reportTitle }}</h1>
        @if ($reportType === 'consultation_summary')
            <p class="document-description"><strong>CarePulse-generated health information summary</strong></p>
            <p class="document-description">Not a certified medical report</p>
        @elseif ($reportType === 'personal_summary')
            <p class="document-description">Latest available recorded health information and estimated risk.</p>
        @elseif ($reportType === 'progress_monitoring')
            <p class="document-description">Recorded measurements, changes and assessments for the selected period.</p>
        @endif
        <div class="metadata">
            <p><strong>Generated:</strong> {{ \App\Support\DisplayTime::format($generatedAt, 'j M Y') }} MYT</p>
            <p><strong>Reporting period:</strong> {{ $startDate }} to {{ $endDate }}</p>
        </div>
    </header>

    @if ($isLegacy)
        <section class="section"><h2>Historical report snapshot</h2>
            <table class="measurement-table"><thead><tr><th class="indicator">Indicator</th><th class="value">Value</th><th class="unit">Unit</th><th class="recorded">Recorded date</th></tr></thead><tbody>
                @foreach (\App\Models\HealthMeasurement::TYPES as $kind)
                    @php($measurement = $latestMeasurements[$kind] ?? null)
                    <tr><td>{{ \App\Models\HealthMeasurement::LABELS[$kind] }}</td>
                        @if ($measurement)<td>{{ $measurement['value'] }}</td><td>{{ $measurement['unit'] }}</td><td>{{ \App\Support\DisplayTime::format(\Illuminate\Support\Carbon::parse($measurement['measured_at']), 'j M Y, g:i A') }} MYT</td>
                        @else<td colspan="3">No reading recorded in this period</td>@endif
                    </tr>
                @endforeach
            </tbody></table>
            @if ($latestAssessment)
                <p>Estimated risk level: <strong>{{ $latestAssessment['risk_label'] }}</strong></p>
                <p>Assessment date: {{ \App\Support\DisplayTime::format(\Illuminate\Support\Carbon::parse($latestAssessment['assessment_date']), 'j M Y') }} MYT</p>
                <p>Model: {{ $latestAssessment['model_label'] ?? 'Not recorded' }} @if (! empty($latestAssessment['model_version']))({{ $latestAssessment['model_version'] }})@endif</p>
            @else<p>No assessment result was recorded in this historical report.</p>@endif
        </section>
    @elseif ($reportType === 'progress_monitoring')
        <section class="section"><h2>Monitoring overview</h2>
            <p>Available health records: {{ $healthRecordCount }}</p>
            <p>Completed risk assessments: {{ $assessmentCount }}</p>
        </section>
        <section class="section"><h2>Health indicator changes</h2>
            @if ($changes)<ul>@foreach ($changes as $change)<li>{{ $change }}</li>@endforeach</ul>
            @else<p>There are not enough recorded measurements in this period to compare earliest and latest values.</p>@endif
            <p class="muted">Changes describe recorded values; they do not establish improvement or deterioration.</p>
        </section>
        <section class="section"><h2>Detailed recorded measurements</h2>
            @include('health-reports.partials.pdf-measurements')
        </section>
        <section class="section"><h2>Risk assessment history</h2>
            @include('health-reports.partials.pdf-assessments')
        </section>
    @elseif ($reportType === 'consultation_summary')
        <section class="section"><h2>Available health information</h2>
            @include('health-reports.partials.pdf-measurements')
        </section>
        <section class="section"><h2>Latest estimated risk assessment</h2>
            @include('health-reports.partials.pdf-latest-assessment')
        </section>
        <section class="section"><h2>Recent assessment history</h2>
            @include('health-reports.partials.pdf-assessments')
        </section>
        <section class="section keep-together"><h2>Topics you may wish to discuss</h2>
            <ul class="topics">
                <li>Changes in your recorded measurements</li>
                <li>Questions about your estimated risk result</li>
                <li>Whether additional professional assessment may be appropriate</li>
                <li>Missing or incomplete health records</li>
            </ul>
        </section>
    @else
        <section class="section"><h2>Latest available health information</h2>
            <p class="muted">Latest available measurements are shown below. Each measurement keeps its original recorded date and may have been recorded outside the selected reporting period.</p>
            <table class="measurement-table"><thead><tr><th class="indicator">Indicator</th><th class="value">Value</th><th class="unit">Unit</th><th class="recorded">Recorded date</th></tr></thead><tbody>
                @foreach (\App\Models\HealthMeasurement::TYPES as $kind)
                    @php($measurement = $latestMeasurements[$kind] ?? null)
                    <tr><td>{{ \App\Models\HealthMeasurement::LABELS[$kind] }}</td>
                        @if ($measurement)<td>{{ $measurement['value'] }}</td><td>{{ $measurement['unit'] }}</td><td>{{ \App\Support\DisplayTime::format(\Illuminate\Support\Carbon::parse($measurement['measured_at']), 'j M Y, g:i A') }} MYT</td>
                        @else<td colspan="3">No reading available</td>@endif
                    </tr>
                @endforeach
            </tbody></table>
        </section>
        <section class="section"><h2>Latest estimated risk assessment</h2>
            @include('health-reports.partials.pdf-latest-assessment')
        </section>
        <section class="section keep-together"><h2>Preventive guidance</h2>
            <p>Keep health records up to date and discuss questions about your measurements or estimated results with a qualified healthcare professional.</p>
        </section>
    @endif

    <aside class="disclaimer"><strong>Important information:</strong> CarePulse is a preventive healthcare decision-support prototype. This report summarises available stored data. Measurements may be user-entered and may not be clinically verified. Prediction results are estimates and depend on available data and model limitations. Missing records may make this report incomplete. This document does not provide a diagnosis or medical advice and does not replace professional clinical assessment.</aside>
</body>
</html>
