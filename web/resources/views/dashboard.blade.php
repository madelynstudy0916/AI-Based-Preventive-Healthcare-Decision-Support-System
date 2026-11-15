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
        table { width: 100%; min-width: 720px; border-collapse: collapse; text-align: left; }
        th, td { border-bottom: 1px solid #e6eee9; padding: 11px 10px; vertical-align: top; white-space: nowrap; }
        th { color: #52685f; font-size: .78rem; }
        td { font-size: .87rem; }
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
    @php
        $cdcHistory = $history->filter(fn ($record) => $record->isCdc());
        $latestCdcAssessmentIsVisible = $latestCdcAssessment
            && $latestCdcAssessment->isCdc()
            && $latestCdcAssessment->healthRecord
            && $latestCdcAssessment->healthRecord->isCdc();
    @endphp

    <header class="heading">
        <div>
            <div class="eyebrow">Personal health overview</div>
            <h1>Hello, {{ $user->name }}</h1>
            <p class="muted">Your independent health measurements and CDC assessment history, saved to your account.</p>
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
    @if ($latestCdcAssessmentIsVisible)
        <section class="panel" aria-labelledby="latest-cdc-heading"><h2 id="latest-cdc-heading">Latest CDC assessment</h2><x-assessment-summary :result="$latestCdcAssessment" /></section>
    @endif
    @if ($latestRecord && $latestRecord->isCdc())
        <section aria-labelledby="latest-heading">
            <div class="section-heading">
                <h2 id="latest-heading">Latest CDC assessment measurements</h2>
                <span class="muted">Measured {{ \App\Support\DisplayTime::format($latestRecord->measured_at ?? $latestRecord->assessment_date) }} Malaysia time (UTC+08:00)</span>
            </div>
            <div class="cards">
                <article class="card">
                    <h2>Body mass index</h2>
                    <div class="metric">{{ $latestRecord->bmi ?? 'Not recorded' }}</div>
                    <div class="unit">kg/m²</div>
                </article>
            </div>
        </section>

        @php
            $latestCdcResults = $latestRecord->predictionResults->filter(fn ($result) => $result->isCdc());
        @endphp
        <section class="panel" aria-labelledby="latest-results-heading">
            <div class="section-heading">
                <h2 id="latest-results-heading">Latest saved CDC prediction results</h2>
                <span class="tag">Prototype estimates · not diagnoses</span>
            </div>
            <p class="panel-intro">Saved CDC classifications are experimental and are not comparable clinical measurements.</p>
            @if ($latestCdcResults->isEmpty())
                <p class="muted">No CDC result is available for the latest assessment.</p>
            @else
                <div class="results">
                    @foreach ($latestCdcResults as $result)
                        <article class="result">
                            <x-assessment-summary :result="$result" />
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        <div class="notice">
            CDC assessments use versioned indicators from a US health survey and are not validated for Malaysia. Each result records its feature configuration. All outputs are experimental, not diagnoses or predictions of future disease onset.
        </div>
    @elseif (! $latestCdcAssessmentIsVisible)
        <x-empty-state id="empty-heading" :title="$latestRecord ? 'No current CDC assessment' : 'No saved assessments yet'" description="Submit a health assessment to see your latest CDC result here.">
            <a class="button-link" href="{{ route('prediction.create') }}">Start an assessment</a>
        </x-empty-state>
    @endif

    <section class="panel" id="assessment-history" aria-labelledby="history-heading">
        <div class="section-heading">
            <h2 id="history-heading">Assessment history and trends</h2>
            <span class="muted">{{ $cdcHistory->count() }} CDC assessment(s) in selected range</span>
        </div>
        <p class="panel-intro">Saved CDC classifications are experimental and are not medical diagnoses.</p>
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

        @if ($cdcHistory->isEmpty())
            <p class="empty">No assessments were found in this date range.</p>
        @else
            <div class="table-wrap" role="region" tabindex="0" aria-label="Scrollable assessment history table">
                <table>
                    <caption class="muted" style="text-align:left;padding:0 10px 10px">Chronological CDC assessment classifications and saved results</caption>
                    <thead>
                    <tr>
                        <th scope="col">Assessment date and time</th>
                        <th scope="col">Classification</th>
                        <th scope="col">Experimental score</th>
                        <th scope="col">Saved result</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($cdcHistory as $record)
                        @php
                            $cdcResults = $record->predictionResults->filter(fn ($result) => $result->isCdc());
                        @endphp
                        @forelse ($cdcResults as $savedResult)
                            <tr>
                                <th scope="row"><time datetime="{{ ($record->measured_at ?? $record->assessment_date)->format('c') }}">{{ \App\Support\DisplayTime::format($record->measured_at ?? $record->assessment_date, 'j M Y, g:i:s A') }} MYT</time></th>
                                <td>{{ $savedResult->classificationLabel() }}</td>
                                <td>{{ $savedResult->model_score !== null ? number_format($savedResult->model_score, 4) : 'Unavailable' }}</td>
                                <td><a href="{{ route('prediction.show', $savedResult->id) }}">{{ $savedResult->modelLabel() }} · {{ $savedResult->model_version }}</a></td>
                            </tr>
                        @empty
                            <tr>
                                <th scope="row"><time datetime="{{ ($record->measured_at ?? $record->assessment_date)->format('c') }}">{{ \App\Support\DisplayTime::format($record->measured_at ?? $record->assessment_date, 'j M Y, g:i:s A') }} MYT</time></th>
                                <td>Unavailable</td>
                                <td>Unavailable</td>
                                <td>No saved CDC result</td>
                            </tr>
                        @endforelse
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
