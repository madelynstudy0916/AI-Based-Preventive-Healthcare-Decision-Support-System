<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Dashboard" />
    <style>
        :root {
            color-scheme: light;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            color: #18332d;
            background: #f2f7f4;
        }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; }
        main { width: min(100% - 32px, 1120px); margin: 0 auto; padding: 34px 0 64px; }
        nav, .heading, .section-heading { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 14px; }
        nav { margin-bottom: 36px; }
        nav a, .button-link { color: #18704f; font-weight: 700; text-decoration: none; }
        nav form { margin: 0; }
        nav button { border: 0; padding: 8px 12px; background: transparent; color: #18704f; font: inherit; font-weight: 700; cursor: pointer; }
        .eyebrow { color: #28745d; font-size: .76rem; font-weight: 800; letter-spacing: .13em; text-transform: uppercase; }
        h1 { margin: 8px 0; font-size: clamp(2rem, 5vw, 2.8rem); letter-spacing: -.04em; }
        h2 { margin: 0; font-size: 1.18rem; letter-spacing: -.02em; }
        p { line-height: 1.55; }
        .muted { color: #62766e; }
        .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; margin-top: 24px; }
        .card, .panel, .empty { border: 1px solid #dce9e2; border-radius: 15px; background: #fff; box-shadow: 0 10px 30px #194a350a; }
        .card { padding: 18px; }
        .card h2 { margin-bottom: 12px; color: #52685f; font-size: .9rem; letter-spacing: 0; }
        .metric { font-size: 1.5rem; font-weight: 800; }
        .unit { color: #71827b; font-size: .85rem; }
        .panel { margin-top: 22px; padding: 22px; }
        .panel-intro { margin: 7px 0 18px; color: #71827b; font-size: .9rem; }
        .results { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
        .result { border: 1px solid #dce9e2; border-radius: 12px; padding: 15px; }
        .result h3 { margin: 0 0 9px; font-size: .95rem; }
        .result p { margin: 5px 0; }
        .tag { display: inline-block; border: 1px solid #b8d8c9; border-radius: 999px; padding: 3px 9px; color: #285d49; font-size: .78rem; font-weight: 700; }
        .filter { display: flex; flex-wrap: wrap; align-items: end; gap: 12px; margin: 16px 0 18px; }
        .filter label { display: grid; gap: 5px; color: #52685f; font-size: .82rem; font-weight: 700; }
        .filter input { min-height: 39px; border: 1px solid #cbdad2; border-radius: 8px; padding: 0 9px; font: inherit; }
        .filter button { min-height: 39px; border: 0; border-radius: 8px; padding: 0 15px; background: #18704f; color: white; font: inherit; font-weight: 700; cursor: pointer; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; min-width: 1000px; border-collapse: collapse; text-align: left; }
        th, td { border-bottom: 1px solid #e6eee9; padding: 11px 10px; vertical-align: top; white-space: nowrap; }
        th { color: #52685f; font-size: .78rem; }
        td { font-size: .87rem; }
        .charts { display: grid; gap: 16px; margin: 18px 0 24px; }
        .chart-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 460px), 1fr)); gap: 16px; }
        .chart-card { min-width: 0; border: 1px solid #dce9e2; border-radius: 13px; padding: 16px; background: #fff; }
        .chart-card h3 { margin: 0 0 5px; font-size: 1rem; }
        .chart-description { margin: 0 0 12px; color: #62766e; font-size: .85rem; line-height: 1.5; }
        .chart-scroll { overflow-x: auto; }
        .line-chart { display: block; width: 100%; min-width: 500px; height: auto; }
        .line-chart text { fill: #344a42; font: 12px system-ui, sans-serif; }
        .line-chart .grid-line { stroke: #dfe9e3; stroke-width: 1; }
        .line-chart .axis-line { stroke: #52685f; stroke-width: 1.2; }
        .chart-data { margin-top: 10px; }
        .chart-data summary { color: #176b50; font-size: .86rem; font-weight: 700; cursor: pointer; }
        .chart-data table { min-width: 0; margin-top: 8px; }
        .chart-data th, .chart-data td { white-space: normal; }
        .legend { display: flex; flex-wrap: wrap; gap: 12px; margin: 10px 0 0; font-size: .84rem; }
        .legend-item { display: inline-flex; align-items: center; gap: 6px; }
        .legend-mark { width: 24px; border-top: 3px solid currentColor; }
        .legend-mark.dashed { border-top-style: dashed; }
        .empty { margin-top: 22px; padding: 26px; }
        .notice { margin-top: 18px; border-left: 4px solid #52846d; padding: 12px 15px; background: #e9f3ed; color: #40564f; font-size: .88rem; }
        .health-measurements-overview { margin-top: 22px; padding: 18px; border: 1px solid var(--cp-border); border-radius: 15px; background: var(--cp-surface); color: var(--cp-text); }
        .health-measurements-overview .cards { margin-top: 14px; }
        .health-measurements-overview .card { border-color: var(--cp-border); background: var(--cp-surface); color: var(--cp-text); }
        .health-measurements-overview .card h2, .health-measurements-overview .unit { color: var(--cp-muted); }
        .error { color: #a33f3f; font-size: .82rem; }
        @media (max-width: 600px) { main { padding-top: 24px; } .panel { padding: 16px; } }
    </style>
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated">
    <x-app-navigation :unread-notification-count="$unreadNotificationCount" />
<main>

    <header class="heading">
        <div>
            <div class="eyebrow">Personal health overview</div>
            <h1>Hello, {{ $user->name }}</h1>
            <p class="muted">Your measurements and selected prototype estimate, saved to your account.</p>
        </div>
        <a class="button-link" href="{{ route('prediction.create') }}">Enter a new assessment</a>
    </header>

    <section class="health-measurements-overview" aria-labelledby="dashboard-health-heading">
        <div class="section-heading">
            <h2 id="dashboard-health-heading">Latest Health Measurements</h2>
            <a class="button-link" href="{{ route('health-trends') }}">View health trends</a>
        </div>
        <div class="cards">
            @foreach (\App\Models\HealthMeasurement::TYPES as $type)
                @php
                    $measurement = $latestHealthMeasurements[$type];
                @endphp
                <article class="card">
                    <h2>{{ \App\Models\HealthMeasurement::LABELS[$type] }}</h2>
                    @if ($measurement)
                        <div class="metric">{{ $measurement->displayValue() }}</div>
                        <div class="unit">{{ $measurement->unit }} · {{ \App\Support\DisplayTime::format($measurement->measured_at, 'j M Y, g:i A') }} MYT</div>
                    @else
                        <div class="unit">No measurement yet</div>
                    @endif
                </article>
            @endforeach
        </div>
    </section>

    <div id="latest-assessment-result"></div>
    @if ($latestCdcAssessment)
        <section class="panel" aria-labelledby="latest-cdc-heading"><h2 id="latest-cdc-heading">Latest CDC assessment</h2><x-assessment-summary :result="$latestCdcAssessment" /></section>
    @endif
    @if (! $latestRecord)
        <x-empty-state id="empty-heading" title="No saved assessments yet" description="Submit a health assessment to see your latest measurements and saved model estimates here.">
            <a class="button-link" href="{{ route('prediction.create') }}">Start an assessment</a>
        </x-empty-state>
    @else
        <section aria-labelledby="latest-heading">
            <div class="section-heading">
                <h2 id="latest-heading">Latest measurements</h2>
                <span class="muted">Measured {{ \App\Support\DisplayTime::format($latestRecord->measured_at ?? $latestRecord->assessment_date) }} Malaysia time (UTC+08:00)</span>
            </div>
            <div class="cards">
                @foreach ($latestRecord->isCdc() ? ['BMI' => ['bmi', 'kg/m²'], 'Age' => ['age', 'years']] : [
                    'Pregnancies' => ['pregnancies', ''],
                    'Glucose' => ['glucose', 'mg/dL'],
                    'Blood pressure' => ['blood_pressure', 'mm Hg'],
                    'Skin thickness' => ['skin_thickness', 'mm'],
                    'Insulin' => ['insulin', 'mu U/mL'],
                    'BMI' => ['bmi', 'kg/m²'],
                    'Diabetes pedigree function' => ['diabetes_pedigree_function', 'score'],
                    'Age' => ['age', 'years'],
                ] as $label => [$field, $unit])
                    <article class="card">
                        <h2>{{ $label }}</h2>
                        <div class="metric">{{ $latestRecord->{$field} }}</div>
                        @if ($unit)
                            <div class="unit">{{ $unit }}</div>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>

        <section class="panel" aria-labelledby="latest-results-heading">
            <div class="section-heading">
                <h2 id="latest-results-heading">Latest saved prediction results</h2>
                <span class="tag">Prototype estimates · not diagnoses</span>
            </div>
            <p class="panel-intro">Saved model classifications are experimental. CDC and legacy Pima results use different inputs and scores; they are not comparable clinical measurements.</p>
            @if ($latestRecord->predictionResults->isEmpty())
                <p class="muted">No selected-model result is available for the latest health record.</p>
            @else
                <div class="results">
                    @foreach ($latestRecord->predictionResults as $result)
                        <article class="result">
                            <x-assessment-summary :result="$result" />
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        <div class="notice">
            CDC assessments use versioned indicators from a US health survey and are not validated for Malaysia. Each result records its feature configuration. Legacy Pima records retain their original models and versions. All outputs are experimental, not diagnoses or predictions of future disease onset.
        </div>
    @endif

    <section class="panel" id="assessment-history" aria-labelledby="history-heading">
        <div class="section-heading">
            <h2 id="history-heading">Assessment history and trends</h2>
            <span class="muted">{{ $history->count() }} assessment(s) in selected range</span>
        </div>
        <p class="panel-intro">Rows are shown in date order so you can compare your measurements and the selected prototype estimate. Values are not grouped into medical risk categories.</p>
        <form class="filter" method="GET" action="{{ route('dashboard') }}">
            <label>
                From date (Malaysia time)
                <input type="date" name="start_date" value="{{ $filters['start_date'] ?? '' }}">
                @error('start_date')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label>
                To date (Malaysia time)
                <input type="date" name="end_date" value="{{ $filters['end_date'] ?? '' }}">
                @error('end_date')<span class="error">{{ $message }}</span>@enderror
            </label>
            <button type="submit">Filter history</button>
            <a class="button-link" href="{{ route('dashboard') }}">Clear</a>
        </form>

        @if ($history->isEmpty())
            <p class="empty">No assessments were found in this date range.</p>
        @endif

        @if (! $hasMultipleMeasurementTimes)
            <p class="notice" id="risk-trends">At least two different measurement times in the selected range are needed to draw visual trends. Add another real assessment at a different time, or broaden the date filter. No sample data is added.</p>
        @else
            <section class="charts" aria-labelledby="visual-trends-heading">
                <div>
                    <h3 id="visual-trends-heading">Visual trends by measurement date and time</h3>
                    <p class="panel-intro">Each measurement is charted separately with its own unit and scale. Zero values marked as missing during training are omitted from measurement lines.</p>
                </div>
                <div class="chart-grid">
                    @foreach ($measurementCharts as $chart)
                        @include('components.line-chart', ['chart' => $chart])
                    @endforeach
                </div>
                <article class="chart-card" id="risk-trends">
                    <h3>{{ $predictionChart['title'] }}</h3>
                    <p class="chart-description">{{ $predictionChart['description'] }} The Pima dataset represents Pima Indian women aged 21 and older; applicability to other populations has not been established.</p>
                    @include('components.line-chart-plot', ['chart' => $predictionChart])
                </article>
            </section>
        @endif

        @if ($history->isNotEmpty())
            <div class="table-wrap" role="region" tabindex="0" aria-label="Scrollable assessment history table">
                <table>
                    <caption class="muted" style="text-align:left;padding:0 10px 10px">Chronological health measurements and saved prototype model results</caption>
                    <thead>
                    <tr>
                        <th scope="col">Measurement date and time</th>
                        <th scope="col">Pregnancies</th>
                        <th scope="col">Glucose (mg/dL)</th>
                        <th scope="col">Blood pressure (mm Hg)</th>
                        <th scope="col">Skin thickness (mm)</th>
                        <th scope="col">Insulin (mu U/mL)</th>
                        <th scope="col">BMI (kg/m²)</th>
                        <th scope="col">Pedigree score</th>
                        <th scope="col">Age (years)</th>
                        <th scope="col">Prototype estimate</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($history as $record)
                        @php
                            $result = $record->predictionResults->first();
                        @endphp
                        <tr>
                            <th scope="row"><time datetime="{{ ($record->measured_at ?? $record->assessment_date)->format('c') }}">{{ \App\Support\DisplayTime::format($record->measured_at ?? $record->assessment_date, 'j M Y, g:i:s A') }} MYT</time></th>
                            <td>{{ $record->pregnancies ?? 'Not provided' }}</td>
                            <td>{{ $record->glucose ?? 'Not provided' }}</td>
                            <td>{{ $record->blood_pressure ?? 'Not provided' }}</td>
                            <td>{{ $record->skin_thickness ?? 'Not provided' }}</td>
                            <td>{{ $record->insulin ?? 'Not provided' }}</td>
                            <td>{{ $record->bmi ?? 'Not provided' }}</td>
                            <td>{{ $record->diabetes_pedigree_function ?? 'Not provided' }}</td>
                            <td>{{ $record->age ?? 'Not provided' }}</td>
                            <td>
                                @if ($result)
                                    @foreach ($record->predictionResults as $savedResult)
                                        <p><a href="{{ route('prediction.show', $savedResult->id) }}">{{ $savedResult->modelLabel() }} · {{ $savedResult->model_version }}</a><br>Class {{ $savedResult->predicted_outcome }} · {{ $savedResult->isCdc() ? number_format($savedResult->model_score, 4) : number_format($savedResult->probability_of_outcome_1 * 100, 1).'%' }}</p>
                                    @endforeach
                                @else
                                    Not available
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</main>
<x-footer />
</body>
</html>
