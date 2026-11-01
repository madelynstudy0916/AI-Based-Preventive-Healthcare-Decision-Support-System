<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Health Estimate | {{ config('app.name', 'Laravel') }}</title>
    <style>
        :root {
            color-scheme: light;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            color: #18332d;
            background: #f2f7f4;
        }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; }
        .page { width: min(100% - 32px, 960px); margin: 0 auto; padding: 48px 0 64px; }
        .topbar { display: flex; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 32px; }
        .topbar a { color: #28745d; font-size: .9rem; font-weight: 700; text-decoration: none; }
        .topbar form { margin: 0; }
        .topbar button { width: auto; min-height: auto; margin: 0; padding: 8px 12px; background: transparent; color: #28745d; }
        .eyebrow { color: #28745d; font-size: .76rem; font-weight: 800; letter-spacing: .13em; text-transform: uppercase; }
        h1 { margin: 10px 0 12px; font-size: clamp(2rem, 5vw, 3.1rem); letter-spacing: -.045em; line-height: 1.05; }
        .intro { max-width: 660px; margin: 0; color: #5b7069; line-height: 1.65; }
        .layout { display: grid; grid-template-columns: minmax(0, 1fr) 290px; gap: 22px; margin-top: 30px; align-items: start; }
        .card, .notice { border: 1px solid #dce9e2; border-radius: 18px; background: #fff; box-shadow: 0 12px 34px #194a3510; }
        .card { padding: 26px; }
        h2 { margin: 0 0 6px; font-size: 1.12rem; letter-spacing: -.02em; }
        .helper { margin: 0 0 22px; color: #73847e; font-size: .9rem; line-height: 1.5; }
        .fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 17px 16px; }
        label { display: block; margin-bottom: 7px; color: #40564f; font-size: .83rem; font-weight: 700; }
        input { width: 100%; height: 46px; border: 1px solid #d6e2dc; border-radius: 10px; padding: 0 12px; color: #18332d; font: inherit; background: #fcfefd; }
        input:focus { outline: 3px solid #cce9dc; border-color: #358365; }
        .error-text { margin: 6px 0 0; color: #a33f3f; font-size: .8rem; }
        button { width: 100%; min-height: 48px; margin-top: 23px; border: 0; border-radius: 10px; background: #18704f; color: white; font: inherit; font-weight: 750; cursor: pointer; }
        button:hover { background: #115b40; }
        .notice { padding: 19px; }
        .notice h2 { margin-bottom: 8px; }
        .notice p { margin: 0; color: #677a73; font-size: .88rem; line-height: 1.55; }
        .alert { margin-top: 22px; padding: 14px 16px; border: 1px solid #f0c8c5; border-radius: 12px; background: #fff5f4; color: #853b37; line-height: 1.5; }
        .results { margin-top: 22px; }
        .results-heading { margin-bottom: 12px; }
        .result-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .result { padding: 19px; border: 1px solid #dce9e2; border-radius: 14px; background: #fff; }
        .result-name { color: #62766e; font-size: .82rem; font-weight: 700; }
        .outcome { margin: 12px 0 5px; font-size: 1.2rem; font-weight: 800; }
        .probability { color: #28745d; font-size: .91rem; }
        .disclaimer { margin: 14px 0 0; color: #73847e; font-size: .83rem; line-height: 1.5; }
        @media (max-width: 720px) {
            .page { padding-top: 32px; }
            .layout { grid-template-columns: 1fr; }
            .fields { gap: 14px 12px; }
        }
        @media (max-width: 480px) {
            .fields, .result-grid { grid-template-columns: 1fr; }
            .card { padding: 20px; }
        }
    </style>
    @include('layouts.partials.assets')
</head>
<body>
<main class="page">
    <nav class="topbar" aria-label="Account navigation">
        <x-brand-link />
        <a href="{{ route('home') }}">Home</a>
        <a href="{{ route('dashboard') }}">Dashboard</a>
        <a href="{{ route('health-records.index') }}">My health records</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">Sign out</button>
        </form>
    </nav>
    <header>
        <div class="eyebrow">Preventive health · prototype</div>
        <h1>Health estimate</h1>
        <p class="intro">Enter the measurements below to view estimates from two machine-learning models. A successful assessment is saved to your account's health record history.</p>
        <p class="disclaimer">The Pima Indians Diabetes dataset represents Pima Indian women aged 21 and older. The model has not been established as applicable to other populations; its output is an experimental estimate, not a diagnosis.</p>
    </header>

    @if (isset($apiError))
        <div class="alert" role="alert">{{ $apiError }}</div>
    @endif

    <div class="layout">
        <section class="card" aria-labelledby="measurements-heading">
            <h2 id="measurements-heading">Measurements</h2>
            <p class="helper">Enter the actual measurement date and time in Malaysia time (UTC+08:00), then values within the observed training-data ranges shown below. Pregnancies can be zero. A zero for glucose, blood pressure, skin thickness, insulin, or BMI is treated as a missing measurement, just as it is during model training.</p>

            <form method="POST" action="{{ route('prediction.store') }}">
                @csrf
                <div style="margin-bottom: 18px">
                    <label for="measured_at">Measurement date and time</label>
                    <input
                        id="measured_at"
                        name="measured_at"
                        type="datetime-local"
                        value="{{ old('measured_at', \App\Support\DisplayTime::localInput(now())) }}"
                        required
                        aria-describedby="measured_at-error"
                    >
                    @error('measured_at')
                        <p class="error-text" id="measured_at-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="fields">
                    @foreach ([
                        'pregnancies' => ['Pregnancies', 'Whole number · observed 0–17'],
                        'glucose' => ['Glucose', 'mg/dL · observed 44–199 or 0 = missing'],
                        'blood_pressure' => ['Blood pressure', 'mm Hg · observed 24–122 or 0 = missing'],
                        'skin_thickness' => ['Skin thickness', 'mm · observed 7–99 or 0 = missing'],
                        'insulin' => ['Insulin', 'mu U/mL · observed 14–846 or 0 = missing'],
                        'bmi' => ['BMI', 'Observed 18.2–67.1 or 0 = missing'],
                        'diabetes_pedigree_function' => ['Diabetes pedigree function', 'Observed 0.078–2.42'],
                        'age' => ['Age', 'Whole number · observed 21–81 years'],
                    ] as $field => [$label, $hint])
                        <div>
                            <label for="{{ $field }}">{{ $label }} <span aria-hidden="true">·</span> <span style="font-weight: 400">{{ $hint }}</span></label>
                            <input
                                id="{{ $field }}"
                                name="{{ $field }}"
                                type="number"
                                step="{{ in_array($field, ['pregnancies', 'age'], true) ? '1' : 'any' }}"
                                min="{{ $field === 'pregnancies' || in_array($field, ['glucose', 'blood_pressure', 'skin_thickness', 'insulin', 'bmi'], true) ? '0' : match ($field) {
                                    'diabetes_pedigree_function' => '0.078',
                                    'age' => '21',
                                    default => '0',
                                } }}"
                                max="{{ match ($field) {
                                    'pregnancies' => '17',
                                    'glucose' => '199',
                                    'blood_pressure' => '122',
                                    'skin_thickness' => '99',
                                    'insulin' => '846',
                                    'bmi' => '67.1',
                                    'diabetes_pedigree_function' => '2.42',
                                    'age' => '81',
                                } }}"
                                value="{{ old($field) }}"
                                required
                                aria-describedby="{{ $field }}-error"
                            >
                            @error($field)
                                <p class="error-text" id="{{ $field }}-error">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>
                <button type="submit">Get prototype estimate</button>
            </form>
        </section>

        <aside class="notice">
            <h2>Important note</h2>
            <p>This prototype outcome estimate is for demonstration and research purposes only. It is not a diagnosis, medical advice, or a substitute for care from a qualified health professional.</p>
        </aside>
    </div>

    @if (isset($result))
        <section class="results" aria-labelledby="results-heading">
            <h2 class="results-heading" id="results-heading">Prototype outcome estimate</h2>
            <div class="result-grid">
                <article class="result">
                    <div class="result-name">Selected prototype model</div>
                    <div class="outcome">Pima dataset outcome classification: {{ $result['outcome'] === 1 ? 'Positive (1)' : 'Negative (0)' }}</div>
                    <div class="probability">Estimated probability of dataset outcome class 1: {{ number_format($result['probability'], 1) }}%</div>
                </article>
            </div>
            @if ($result['higher_estimated_likelihood'])
                <p class="notice" role="status">Higher estimated likelihood of the dataset’s positive outcome: this prototype model score met its training-selected threshold. This is not a diagnosis or a clinically validated risk category. Consider discussing the result with a qualified healthcare professional.</p>
            @endif
            <p class="disclaimer">Assessment saved {{ \App\Support\DisplayTime::format($record->assessment_date) }} Malaysia time (UTC+08:00). The Pima dataset represents Pima Indian women aged 21 and older; applicability to other populations has not been established. This is an experimental estimate, not a diagnosis.</p>
        </section>
    @endif
</main>
</body>
</html>
