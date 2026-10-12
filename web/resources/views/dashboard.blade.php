<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard | {{ config('app.name', 'Laravel') }}</title>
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
        .error { color: #a33f3f; font-size: .82rem; }
        @media (max-width: 600px) { main { padding-top: 24px; } .panel { padding: 16px; } }
    </style>
</head>
<body>
<main>
    <nav aria-label="Account navigation">
        <div>
            <a href="{{ route('dashboard') }}" aria-current="page">Dashboard</a>
            <span aria-hidden="true"> · </span>
            <a href="{{ route('prediction.create') }}">New estimate</a>
            <span aria-hidden="true"> · </span>
            <a href="{{ route('health-records.index') }}">Health records</a>
            <span aria-hidden="true"> · </span>
            <a href="{{ route('health-reports.index') }}">Printable report</a>
            <span aria-hidden="true"> · </span>
            <a href="{{ route('education.index') }}">Health education</a>
            <span aria-hidden="true"> · </span>
            <a href="{{ route('profile.preferences.edit') }}">My preferences</a>
            @if ($user->role === 'admin')
                <span aria-hidden="true"> · </span>
                <a href="{{ route('admin.dashboard') }}">Admin</a>
            @endif
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">Sign out</button>
        </form>
    </nav>

    <header class="heading">
        <div>
            <div class="eyebrow">Personal health overview</div>
            <h1>Hello, {{ $user->name }}</h1>
            <p class="muted">Measurements and prototype estimates saved to your account.</p>
        </div>
        <a class="button-link" href="{{ route('prediction.create') }}">Enter a new assessment</a>
    </header>

    @if (! $latestRecord)
        <section class="empty" aria-labelledby="empty-heading">
            <h2 id="empty-heading">No saved assessments yet</h2>
            <p class="muted">Submit a health assessment to see your latest measurements and saved model estimates here.</p>
            <a class="button-link" href="{{ route('prediction.create') }}">Start an assessment</a>
        </section>
    @else
        <section aria-labelledby="latest-heading">
            <div class="section-heading">
                <h2 id="latest-heading">Latest measurements</h2>
                <span class="muted">Measured {{ $latestRecord->measured_at?->format('M j, Y g:i A') ?? $latestRecord->assessment_date->format('M j, Y g:i A') }}</span>
            </div>
            <div class="cards">
                @foreach ([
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
            <p class="panel-intro">The models provide separate estimates. No combined score or clinical risk category is calculated.</p>
            @if ($latestRecord->predictionResults->isEmpty())
                <p class="muted">No prediction results are attached to the latest health record.</p>
            @else
                <div class="results">
                    @foreach ($latestRecord->predictionResults as $result)
                        <article class="result">
                            <h3>{{ str($result->model_name)->replace('_', ' ')->title() }}</h3>
                            <p><strong>Prototype outcome:</strong> {{ $result->predicted_outcome === 1 ? 'Positive (1)' : 'Negative (0)' }}</p>
                            <p><strong>Probability of outcome 1:</strong> {{ number_format($result->probability_of_outcome_1 * 100, 1) }}%</p>
                            <p class="muted">Model version {{ $result->model_version }}</p>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        <div class="notice">
            The model uses the Pima Indians Diabetes dataset, representing Pima Indian women aged 21 and older. Its applicability to other populations has not been established. Estimates are experimental and are not diagnoses.
        </div>
    @endif

    <section class="panel" aria-labelledby="history-heading">
        <div class="section-heading">
            <h2 id="history-heading">Assessment history and trends</h2>
            <span class="muted">{{ $history->count() }} assessment(s) in selected range</span>
        </div>
        <p class="panel-intro">Rows are shown in date order so you can compare your measurements and each model’s estimate over time. Values are not grouped into risk categories.</p>
        <form class="filter" method="GET" action="{{ route('dashboard') }}">
            <label>
                From date
                <input type="date" name="start_date" value="{{ $filters['start_date'] ?? '' }}">
                @error('start_date')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label>
                To date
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
            <p class="notice">At least two different measurement times in the selected range are needed to draw visual trends. Add another real assessment at a different time, or broaden the date filter. No sample data is added.</p>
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
                <article class="chart-card">
                    <h3>{{ $predictionChart['title'] }}</h3>
                    <p class="chart-description">{{ $predictionChart['description'] }} The Pima dataset represents Pima Indian women aged 21 and older; applicability to other populations has not been established.</p>
                    @include('components.line-chart-plot', ['chart' => $predictionChart])
                </article>
            </section>
        @endif

        @if ($history->isNotEmpty())
            <div class="table-wrap">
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
                        <th scope="col">Logistic regression</th>
                        <th scope="col">Random forest</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($history as $record)
                        @php
                            $resultsByModel = $record->predictionResults->keyBy('model_name');
                        @endphp
                        <tr>
                            <th scope="row">{{ $record->measured_at?->format('Y-m-d H:i:s') ?? $record->assessment_date->format('Y-m-d H:i:s') }}</th>
                            <td>{{ $record->pregnancies }}</td>
                            <td>{{ $record->glucose }}</td>
                            <td>{{ $record->blood_pressure }}</td>
                            <td>{{ $record->skin_thickness }}</td>
                            <td>{{ $record->insulin }}</td>
                            <td>{{ $record->bmi }}</td>
                            <td>{{ $record->diabetes_pedigree_function }}</td>
                            <td>{{ $record->age }}</td>
                            @foreach (['logistic_regression', 'random_forest'] as $model)
                                <td>
                                    @if ($result = $resultsByModel->get($model))
                                        Outcome {{ $result->predicted_outcome }} · {{ number_format($result->probability_of_outcome_1 * 100, 1) }}%
                                    @else
                                        Not available
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</main>
</body>
</html>
