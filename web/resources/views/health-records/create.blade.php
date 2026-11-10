<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title :title="$measurement ? 'Edit health measurement' : 'Add health update'" />
    <style>
        :root { --page: var(--cp-page, #f6f7ed); --surface: var(--cp-surface, #fff); --text: var(--cp-text, #001f3f); --muted: var(--cp-muted, #52636f); --border: var(--cp-border, #d9e2df); --input: var(--cp-input-border, #6d827c); --primary: var(--cp-primary, #00804c); --selected: var(--cp-selected, #f0f4c4); --danger: var(--cp-danger, #852f31); }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--page); color: var(--text); font-family: ui-sans-serif, system-ui, sans-serif; }
        main { width: min(calc(100% - 2rem), 62rem); margin: 0 auto; padding: 2rem 0 3rem; }
        h1, h2, h3 { color: var(--text); }
        h1 { margin: .5rem 0; font-size: 2rem; }
        h2 { margin: 0; font-size: 1.35rem; }
        p { line-height: 1.55; }
        .muted { color: var(--muted); }
        .intro { max-width: 68ch; }
        .notice, .panel, .measurement-option { border: 1px solid var(--border); border-radius: .75rem; background: var(--surface); }
        .notice { margin: 1.5rem 0; border-left: .25rem solid var(--primary); padding: 1rem 1.25rem; color: var(--muted); }
        .options { display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: 1rem; margin-top: 1.25rem; }
        .measurement-option { display: flex; flex-direction: column; gap: .35rem; min-height: 7rem; padding: 1.25rem; color: var(--text); text-decoration: none; }
        .measurement-option:hover, .measurement-option:focus-visible { border-color: var(--primary); background: var(--selected); }
        .measurement-option strong { font-size: 1.05rem; }
        .panel { margin-top: 2rem; padding: 1.5rem; }
        .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; margin-top: 1.25rem; }
        .field { display: grid; gap: .4rem; }
        .field-wide { grid-column: 1 / -1; }
        label { font-weight: 650; }
        input, select, textarea { width: 100%; min-height: 2.75rem; border: 1px solid var(--input); border-radius: .5rem; padding: .6rem .75rem; background: var(--surface); color: var(--text); font: inherit; }
        textarea { min-height: 6rem; resize: vertical; }
        .help { margin: 0; color: var(--muted); font-size: .875rem; }
        .error { margin: 0; color: var(--danger); font-size: .875rem; }
        .actions { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-top: 1.5rem; }
        .button { display: inline-flex; align-items: center; justify-content: center; min-height: 2.75rem; border: 0; border-radius: .5rem; padding: .625rem 1rem; background: var(--primary); color: var(--cp-on-primary, #fff) !important; font: inherit; font-weight: 650; text-decoration: none; cursor: pointer; }
        .button.secondary { border: 1px solid var(--border); background: transparent; color: var(--text) !important; }
        .flash { color: var(--cp-success, #21613c); }
        @media (max-width: 640px) { .form-grid { grid-template-columns: 1fr; } .field-wide { grid-column: auto; } }
    </style>
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated">
    <x-app-navigation />
    <main>
        <p class="muted">My Health</p>
        <h1>{{ $measurement ? 'Edit health measurement' : 'Add health update' }}</h1>
        <p class="intro">My Health keeps measurements you record over time for personal history and trend monitoring. It is separate from Assessment and does not automatically run a prediction. Record only measurements you already have; you do not need to perform new tests for CarePulse.</p>

        @if (session('status'))
            <p class="flash" role="status">{{ session('status') }}</p>
        @endif

        @if (! $measurement)
            <section aria-labelledby="measurement-choice-heading">
                <h2 id="measurement-choice-heading">What would you like to record?</h2>
                <div class="options">
                    @foreach (\App\Models\HealthMeasurement::LABELS as $type => $label)
                        <a class="measurement-option" href="{{ route('health-records.create', ['type' => $type]) }}">
                            <strong>{{ $label }}</strong>
                            <span class="muted">{{ \App\Models\HealthMeasurement::UNITS[$type] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($measurementType)
            @php
                $isGlucose = $measurementType === 'blood_glucose';
                $isPressure = $measurementType === 'blood_pressure';
                $isActivityContext = in_array($measurementType, ['blood_pressure', 'heart_rate'], true);
                $valuePrimary = old('value_primary', $measurement?->value_primary);
                $valueSecondary = old('value_secondary', $measurement?->value_secondary);
                $measuredAt = old('measured_at', \App\Support\DisplayTime::localInput($measurement?->measured_at));
            @endphp
            <section class="panel" aria-labelledby="measurement-form-heading">
                <h2 id="measurement-form-heading">{{ \App\Models\HealthMeasurement::LABELS[$measurementType] }}</h2>
                <p class="muted">Your saved health measurements are private to your account and are used for your personal health history and trend views.</p>
                <form method="POST" action="{{ $measurement ? route('health-measurements.update', $measurement) : route('health-records.store') }}">
                    @csrf
                    @if ($measurement)
                        @method('PUT')
                    @endif
                    <input type="hidden" name="measurement_type" value="{{ $measurementType }}">

                    <div class="form-grid">
                        <div class="field">
                            <label for="value_primary">{{ $isPressure ? 'Systolic' : \App\Models\HealthMeasurement::LABELS[$measurementType] }} <span class="muted">({{ \App\Models\HealthMeasurement::UNITS[$measurementType] }})</span></label>
                            <input id="value_primary" name="value_primary" type="number" inputmode="decimal" step="0.01" min="0" value="{{ $valuePrimary }}" required>
                            @error('value_primary') <p class="error" role="alert">{{ $message }}</p> @enderror
                        </div>

                        @if ($isPressure)
                            <div class="field">
                                <label for="value_secondary">Diastolic <span class="muted">(mmHg)</span></label>
                                <input id="value_secondary" name="value_secondary" type="number" inputmode="decimal" step="0.01" min="0" value="{{ $valueSecondary }}" required>
                                @error('value_secondary') <p class="error" role="alert">{{ $message }}</p> @enderror
                            </div>
                        @endif

                        <div class="field">
                            <label for="measured_at">When was this measured? <span class="muted">(Malaysia time)</span></label>
                            <input id="measured_at" name="measured_at" type="datetime-local" value="{{ $measuredAt }}" required>
                            @error('measured_at') <p class="error" role="alert">{{ $message }}</p> @enderror
                        </div>

                        @if ($isGlucose || $isActivityContext)
                            <div class="field">
                                <label for="measurement_context">{{ $isGlucose ? 'Measurement context' : 'Context' }} <span class="muted">(optional)</span></label>
                                <select id="measurement_context" name="measurement_context">
                                    <option value="">Not specified</option>
                                    @foreach ($isGlucose ? \App\Models\HealthMeasurement::GLUCOSE_CONTEXTS : \App\Models\HealthMeasurement::ACTIVITY_CONTEXTS as $value => $label)
                                        <option value="{{ $value }}" @selected(old('measurement_context', $measurement?->measurement_context) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('measurement_context') <p class="error" role="alert">{{ $message }}</p> @enderror
                            </div>
                        @endif

                        @if ($isGlucose)
                            <div class="field">
                                <label for="meal_context">Meal context <span class="muted">(optional)</span></label>
                                <select id="meal_context" name="meal_context">
                                    <option value="">Not specified</option>
                                    @foreach (\App\Models\HealthMeasurement::MEAL_CONTEXTS as $value => $label)
                                        <option value="{{ $value }}" @selected(old('meal_context', $measurement?->meal_context) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('meal_context') <p class="error" role="alert">{{ $message }}</p> @enderror
                            </div>
                        @endif

                        <div class="field field-wide">
                            <label for="notes">Notes <span class="muted">(optional)</span></label>
                            <textarea id="notes" name="notes" maxlength="2000">{{ old('notes', $measurement?->notes) }}</textarea>
                            @error('notes') <p class="error" role="alert">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <p class="help">CarePulse stores the value you provide for your personal history. It does not interpret this measurement or run a diabetes prediction.</p>
                    <div class="actions">
                        <button class="button" type="submit">{{ $measurement ? 'Save changes' : 'Save measurement' }}</button>
                        <a class="button secondary" href="{{ route('health-records.index') }}">Cancel</a>
                    </div>
                </form>
            </section>
        @endif
    </main>
    <x-footer />
</body>
</html>
