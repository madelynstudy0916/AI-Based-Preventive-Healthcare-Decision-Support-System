<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="My Health" />
    <style>
        :root { --page: var(--cp-page, #f6f7ed); --surface: var(--cp-surface, #fff); --text: var(--cp-text, #001f3f); --muted: var(--cp-muted, #52636f); --border: var(--cp-border, #d9e2df); --primary: var(--cp-primary, #00804c); --selected: var(--cp-selected, #f0f4c4); --danger: var(--cp-danger, #852f31); }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--page); color: var(--text); font-family: ui-sans-serif, system-ui, sans-serif; }
        main { width: min(calc(100% - 2rem), 70rem); margin: 0 auto; padding: 2rem 0 3rem; }
        h1, h2, h3 { color: var(--text); }
        h1 { margin: .5rem 0; font-size: 2rem; }
        h2 { margin: 0; font-size: 1.35rem; }
        h3 { margin: 0; font-size: 1.05rem; }
        p { line-height: 1.55; }
        .muted { color: var(--muted); }
        .header, .section-heading, .actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
        .panel, .measurement-card, .legacy-record, .empty { margin-top: 1rem; border: 1px solid var(--border); border-radius: .75rem; background: var(--surface); padding: 1.25rem; }
        .header { align-items: end; }
        .button { display: inline-flex; align-items: center; justify-content: center; min-height: 2.75rem; border-radius: .5rem; padding: .625rem 1rem; background: var(--primary); color: var(--cp-on-primary, #fff) !important; font-weight: 650; text-decoration: none; }
        .button.secondary { border: 1px solid var(--border); background: transparent; color: var(--text) !important; }
        .filters { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: 1rem; }
        .filter { border: 1px solid var(--border); border-radius: 999px; padding: .5rem .85rem; text-decoration: none; }
        .filter[aria-current="true"] { border-color: var(--primary); background: var(--selected); }
        .measurement-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr)); gap: 1rem; margin-top: 1rem; }
        .measurement-card { margin-top: 0; }
        .measurement-card p { margin: .35rem 0; }
        .value { font-size: 1.45rem; font-weight: 750; }
        .actions { justify-content: flex-start; margin-top: 1rem; }
        .actions form { margin: 0; }
        .delete { border: 0; background: transparent; color: var(--danger); font: inherit; cursor: pointer; text-decoration: underline; text-underline-offset: .18em; }
        .flash { color: var(--cp-success, #21613c); }
        .legacy-record { margin-top: 1rem; }
        .legacy-record h3 { margin-bottom: .75rem; }
        .legacy-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: .5rem 1rem; color: var(--muted); }
        .result { margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border); }
        @media (max-width: 640px) { .header { align-items: start; } }
    </style>
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated">
    <x-app-navigation />
    <main>
        <header class="header">
            <div>
                <p class="muted">My Health</p>
                <h1>Health records</h1>
                <p class="muted">Record measurements that you already have and review changes over time. Times are Malaysia time (UTC+08:00).</p>
            </div>
            <a class="button" href="{{ route('health-records.create') }}">Add health update</a>
        </header>

        @if (session('status'))
            <p class="flash" role="status">{{ session('status') }}</p>
        @endif
        @if (session('highBloodPressureReading'))
            <x-blood-pressure-high-guidance />
        @endif
        @if (session('treeGrowth'))
            <p class="flash" role="status">Your Health Tree grew today. This is one check-in day, even if you record more measurements today.</p>
        @endif

        <section class="panel" aria-labelledby="recent-measurements-heading">
            <div class="section-heading">
                <h2 id="recent-measurements-heading">Recent measurements</h2>
                <span class="muted">Private to your account</span>
            </div>
            <nav class="filters" aria-label="Filter measurements">
                @foreach (['' => 'All'] + \App\Models\HealthMeasurement::LABELS as $type => $label)
                    <a class="filter" href="{{ route('health-records.index', $type ? ['measurement_type' => $type] : []) }}" @if (($measurementType === null && $type === '') || $measurementType === $type) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>

            @if ($measurements->isEmpty())
                <div class="empty">
                    <h3>No {{ $measurementType ? strtolower(\App\Models\HealthMeasurement::LABELS[$measurementType]) . ' ' : '' }}measurements yet</h3>
                    <p class="muted">Record a measurement you already have to begin tracking changes over time.</p>
                    <a class="button secondary" href="{{ route('health-records.create') }}">Choose a measurement</a>
                </div>
            @else
                <div class="measurement-list">
                    @foreach ($measurements as $measurement)
                        <article class="measurement-card">
                            <h3>{{ $measurement->label() }}</h3>
                            <p class="value">{{ $measurement->displayValue() }} <span class="muted">{{ $measurement->unit }}</span></p>
                            @if ($measurement->measurement_context)
                                <p class="muted">{{ $measurement->measurement_type === 'blood_glucose' ? (\App\Models\HealthMeasurement::GLUCOSE_CONTEXTS[$measurement->measurement_context] ?? $measurement->measurement_context) : (\App\Models\HealthMeasurement::ACTIVITY_CONTEXTS[$measurement->measurement_context] ?? $measurement->measurement_context) }}</p>
                            @endif
                            @if ($measurement->meal_context)
                                <p class="muted">Meal: {{ \App\Models\HealthMeasurement::MEAL_CONTEXTS[$measurement->meal_context] ?? $measurement->meal_context }}</p>
                            @endif
                            <p class="muted">{{ \App\Support\DisplayTime::format($measurement->measured_at, 'j M Y, g:i A') }} MYT</p>
                            @if ($measurement->notes)
                                <p>{{ $measurement->notes }}</p>
                            @endif
                            <div class="actions">
                                <a href="{{ route('health-measurements.edit', $measurement) }}">Edit</a>
                                <form method="POST" action="{{ route('health-measurements.destroy', $measurement) }}" onsubmit="return confirm('Delete this measurement?');">
                                    @csrf
                                    @method('DELETE')
                                    <button class="delete" type="submit">Delete</button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </div>
                {{ $measurements->links() }}
            @endif
        </section>

        <section class="panel" aria-labelledby="legacy-records-heading">
            <div class="section-heading">
                <h2 id="legacy-records-heading">Legacy health records</h2>
                <span class="muted">Previous assessment-compatible records</span>
            </div>
            <p class="muted">These older Pima records were used by the previous assessment flow. They are retained for historical compatibility and are separate from current My Health measurements and Assessment inputs.</p>
            @forelse ($records as $record)
                <article class="legacy-record">
                    <h3>{{ $record->predictionResults->isNotEmpty() ? 'Assessment' : 'Legacy health information update' }} · {{ \App\Support\DisplayTime::format($record->assessment_date) }}</h3>
                    <div class="legacy-fields">
                        @foreach ($record->isCdc() ? ['BMI (kg/m²)' => 'bmi', 'Age (years)' => 'age'] : ['Pregnancies' => 'pregnancies', 'Glucose' => 'glucose', 'Blood pressure' => 'blood_pressure', 'Skin thickness' => 'skin_thickness', 'Insulin' => 'insulin', 'BMI' => 'bmi', 'Diabetes pedigree function' => 'diabetes_pedigree_function', 'Age' => 'age'] as $label => $field)
                            <div><strong>{{ $label }}:</strong> {{ $record->{$field} ?? 'Not provided' }}</div>
                        @endforeach
                    </div>
                    @forelse ($record->predictionResults as $result)
                        <div class="result"><x-assessment-summary :result="$result" /></div>
                    @empty
                        <p class="muted">No selected-model result is available for this historical record.</p>
                    @endforelse
                </article>
            @empty
                <p class="empty">No legacy health records are associated with your account.</p>
            @endforelse
            {{ $records->links() }}
        </section>
    </main>
    <x-footer />
</body>
</html>
