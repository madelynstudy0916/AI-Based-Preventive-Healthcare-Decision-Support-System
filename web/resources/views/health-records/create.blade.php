<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Add health information | {{ config('app.name', 'CarePulse') }}</title>
    <style>
        body { margin: 0; background: #f2f7f4; color: #18332d; font-family: system-ui, sans-serif; }
        main { width: min(100% - 32px, 760px); margin: 40px auto; }
        h1 { margin: 0; }
        p { line-height: 1.55; }
        .notice, form { margin-top: 20px; padding: 22px; border: 1px solid #dce9e2; border-radius: 14px; background: #fff; }
        .notice { border-left: 4px solid #52846d; color: #40564f; }
        .fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
        label { display: block; margin-bottom: 6px; color: #40564f; font-weight: 700; }
        input { width: 100%; min-height: 44px; border: 1px solid #cbdad2; border-radius: 8px; padding: 8px 10px; color: #18332d; font: inherit; }
        button { margin-top: 20px; border: 0; border-radius: 8px; padding: 11px 16px; background: #18704f; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .muted { color: #62766e; }
        .error { color: #a33f3f; font-size: .9rem; }
        .flash { color: #285d49; }
    </style>
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated">
    <x-app-navigation />
<main>

    <h1>Add health information</h1>
    <p class="muted">Enter only information already available to you. You can leave any field blank; no new laboratory tests or prediction assessment are required. Dates and times are in Malaysia time (UTC+08:00).</p>

    @if (session('status'))
        <p class="flash" role="status">{{ session('status') }}</p>
    @endif

    <aside class="notice">
        This saves a health-record update only. It does not run a prediction or create a classification.
        Provide one or more values you already know; an optional measurement date can be left blank.
    </aside>

    <form method="POST" action="{{ route('health-records.store') }}">
        @csrf

        @error('health_information')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror

        <div class="fields">
            @foreach ([
                'pregnancies' => ['Pregnancies', '1'],
                'glucose' => ['Glucose (mg/dL)', 'any'],
                'blood_pressure' => ['Blood pressure', 'any'],
                'skin_thickness' => ['Skin thickness', 'any'],
                'insulin' => ['Insulin', 'any'],
                'bmi' => ['BMI', 'any'],
                'diabetes_pedigree_function' => ['Diabetes pedigree function', 'any'],
                'age' => ['Age', '1'],
            ] as $field => [$label, $step])
                <div>
                    <label for="{{ $field }}">{{ $label }} <span class="muted">(optional)</span></label>
                    <input
                        id="{{ $field }}"
                        name="{{ $field }}"
                        type="number"
                        step="{{ $step }}"
                        value="{{ old($field) }}"
                    >
                    @error($field)
                        <p class="error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach

            <div>
                <label for="measured_at">When was this information measured? <span class="muted">(optional; Malaysia time, UTC+08:00)</span></label>
                <input
                    id="measured_at"
                    name="measured_at"
                    type="datetime-local"
                    value="{{ old('measured_at') }}"
                >
                @error('measured_at')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <button type="submit">Save health information</button>
    </form>
</main>
</body>
</html>
