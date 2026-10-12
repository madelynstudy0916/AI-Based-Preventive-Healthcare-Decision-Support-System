<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Health report | {{ config('app.name', 'Laravel') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2f7f4; color: #18332d; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
        main { width: min(100% - 32px, 1100px); margin: 0 auto; padding: 34px 0 64px; }
        nav, header, .section-heading { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; }
        nav { margin-bottom: 30px; }
        a { color: #18704f; font-weight: 700; text-decoration: none; }
        h1 { margin: 8px 0; font-size: clamp(2rem, 5vw, 2.7rem); letter-spacing: -.04em; }
        h2 { margin: 0; font-size: 1.15rem; }
        p { line-height: 1.55; }
        .muted { color: #62766e; }
        .panel, .record, .notice, .empty { margin-top: 18px; padding: 22px; border: 1px solid #dce9e2; border-radius: 15px; background: #fff; }
        .filters { display: flex; flex-wrap: wrap; align-items: end; gap: 14px; }
        label { display: grid; gap: 6px; color: #52685f; font-size: .87rem; font-weight: 700; }
        input { min-height: 42px; border: 1px solid #cbdad2; border-radius: 8px; padding: 8px 10px; font: inherit; }
        button { min-height: 42px; border: 0; border-radius: 8px; padding: 0 16px; background: #18704f; color: white; font: inherit; font-weight: 700; cursor: pointer; }
        .print-button { background: #e9f3ed; color: #18704f; }
        .error { color: #a33f3f; font-size: .85rem; font-weight: 400; }
        .record h2 { margin-bottom: 4px; }
        .measurements { display: grid; grid-template-columns: repeat(auto-fit, minmax(155px, 1fr)); gap: 8px 14px; margin-top: 16px; }
        .measurement { color: #52685f; font-size: .9rem; }
        .results { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-top: 18px; }
        .result { border: 1px solid #dce9e2; border-radius: 11px; padding: 15px; }
        .result h3 { margin: 0 0 8px; font-size: .98rem; }
        .result p { margin: 5px 0; font-size: .9rem; }
        .notice { border-left: 4px solid #52846d; border-radius: 8px; background: #e9f3ed; color: #40564f; font-size: .9rem; }
        .empty { color: #62766e; }
        .validation { margin-top: 12px; }
        @media print {
            body { background: #fff; color: #111; font-size: 10pt; }
            main { width: 100%; margin: 0; padding: 0; }
            .no-print, .filters-panel { display: none !important; }
            .panel, .record, .notice, .empty, .result { box-shadow: none; break-inside: avoid; }
            .panel, .record, .notice, .empty { margin-top: 10px; padding: 12px; border-color: #aaa; }
            a { color: inherit; text-decoration: none; }
            .notice { background: #fff; }
        }
        @media (max-width: 600px) { main { padding-top: 24px; } .panel, .record { padding: 17px; } }
    </style>
</head>
<body>
<main>
    <nav class="no-print" aria-label="Account navigation">
        <div>
            <a href="{{ route('dashboard') }}">Dashboard</a>
            <span aria-hidden="true"> · </span>
            <a href="{{ route('health-records.index') }}">Health records</a>
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="print-button" type="submit">Sign out</button>
        </form>
    </nav>

    <header>
        <div>
            <h1>My health report</h1>
            <p class="muted">A summary of your saved health assessments and their separate model results.</p>
            <p class="muted">Report generated: {{ $generatedAt->format('j M Y, g:i A') }} MYT</p>
        </div>
        @if ($hasDateRange)
            <div class="no-print">
                <a class="print-button" href="{{ route('health-reports.pdf', ['start_date' => $startDate, 'end_date' => $endDate]) }}">Download PDF</a>
                <button class="print-button" type="button" onclick="window.print()">Print report</button>
            </div>
        @endif
    </header>

    <section class="panel filters-panel no-print" aria-labelledby="date-range-heading">
        <h2 id="date-range-heading">Choose assessment date range</h2>
        <form class="filters" method="GET" action="{{ route('health-reports.index') }}">
            <label for="start_date">
                From date
                <input id="start_date" name="start_date" type="date" value="{{ old('start_date', $startDate) }}" required>
                @error('start_date') <span class="error">{{ $message }}</span> @enderror
            </label>
            <label for="end_date">
                To date
                <input id="end_date" name="end_date" type="date" value="{{ old('end_date', $endDate) }}" required>
                @error('end_date') <span class="error">{{ $message }}</span> @enderror
            </label>
            <button type="submit">View report</button>
            <a href="{{ route('health-reports.index') }}">Clear</a>
        </form>
        @if ($errors->has('start_date') || $errors->has('end_date'))
            <div class="validation" role="alert">Enter a valid date range with the start date on or before the end date.</div>
        @endif
    </section>

    @if ($hasDateRange)
        <section class="panel" aria-labelledby="report-summary-heading">
            <div class="section-heading">
                <h2 id="report-summary-heading">Assessment summary</h2>
                <span>{{ $startDate }} to {{ $endDate }} · {{ $records->count() }} assessment(s)</span>
            </div>
            <p class="muted">The model outputs are experimental estimates of the dataset's outcome class 1. Each model is shown separately; these percentages are not medically validated personal risk percentages.</p>
        </section>

        @forelse ($records as $record)
            <article class="record">
                <h2>Assessment {{ $record->assessment_date->format('M j, Y g:i A') }}</h2>
                <p class="muted">Measured {{ $record->measured_at?->format('M j, Y g:i A') ?? $record->assessment_date->format('M j, Y g:i A') }}</p>
                @if ($isDemoAccount)
                    <p class="notice"><strong>Test/demo record:</strong> This assessment belongs to the seeded demo account.</p>
                @endif

                <div class="measurements">
                    @foreach ([
                        'Pregnancies (count)' => 'pregnancies',
                        'Glucose (mg/dL)' => 'glucose',
                        'Blood pressure (mm Hg; type not specified)' => 'blood_pressure',
                        'Skin thickness (mm; site not specified)' => 'skin_thickness',
                        'Insulin (mu U/mL)' => 'insulin',
                        'BMI (unit not specified by input form)' => 'bmi',
                        'Diabetes pedigree function (unit not specified)' => 'diabetes_pedigree_function',
                        'Age (years)' => 'age',
                    ] as $label => $field)
                        <div class="measurement"><strong>{{ $label }}:</strong> {{ $record->{$field} }}</div>
                    @endforeach
                </div>

                @if ($record->predictionResults->isEmpty())
                    <p class="muted">No prediction results are attached to this assessment.</p>
                @else
                    <div class="results">
                        @foreach (['logistic_regression' => 'Logistic Regression', 'random_forest' => 'Random Forest'] as $model => $label)
                            @foreach ($record->predictionResults->where('model_name', $model) as $result)
                                <section class="result" aria-label="{{ $label }} result">
                                    <h3>{{ $label }}</h3>
                                    <p><strong>Prediction assessment date:</strong> {{ $result->assessment_date->format('M j, Y g:i A') }}</p>
                                    <p><strong>Prototype outcome:</strong> {{ $result->predicted_outcome === 1 ? 'Positive (1)' : 'Negative (0)' }}</p>
                                    <p><strong>Estimated probability of dataset outcome class 1:</strong> {{ number_format($result->probability_of_outcome_1 * 100, 1) }}%</p>
                                    <p class="muted">Model version {{ $result->model_version }}</p>
                                    @if ($result->hasTestOrDemoVersion())
                                        <p class="notice"><strong>Test/demo result:</strong> the stored model version is marked {{ $result->model_version }}.</p>
                                    @endif
                                </section>
                            @endforeach
                        @endforeach
                    </div>
                @endif
            </article>
        @empty
            <p class="empty">No assessments were found in this date range.</p>
        @endforelse

        <aside class="notice">
            Prototype disclaimer: these are experimental estimates from models trained on the Pima Indians Diabetes dataset, which represents Pima Indian women aged 21 and older. Applicability to other populations has not been established. Results are not medically validated, are not a diagnosis, and are not personal medical advice.             The displayed model percentages are experimental estimates for dataset outcome class 1, not medically validated personal risk percentages. Logistic Regression and Random Forest results are shown separately and are not combined.
        </aside>
    @endif
</main>
</body>
</html>
