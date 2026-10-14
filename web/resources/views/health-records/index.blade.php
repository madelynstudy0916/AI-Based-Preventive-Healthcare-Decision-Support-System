<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My health records | {{ config('app.name', 'Laravel') }}</title>
    <style>
        body { margin: 0; background: #f2f7f4; color: #18332d; font-family: system-ui, sans-serif; }
        main { width: min(100% - 32px, 900px); margin: 40px auto; }
        header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; }
        h1 { margin: 0; } a { color: #18704f; font-weight: 700; }
        .record { margin-top: 20px; padding: 20px; border: 1px solid #dce9e2; border-radius: 14px; background: #fff; }
        .record h2 { margin: 0 0 10px; font-size: 1.1rem; }
        .measurements { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 8px 16px; color: #52685f; }
        .result { margin-top: 16px; padding-top: 12px; border-top: 1px solid #e5eee9; }
        .result p { margin: 5px 0; }
        .note { color: #71827b; line-height: 1.5; }
    </style>
</head>
<body>
<main>
    <header>
        <div>
            <h1>My health records</h1>
            <p class="note">Only records associated with your signed-in account are shown here. Each assessment displays at most one selected prototype result; these estimates are not diagnoses.</p>
        </div>
        <div>
            <a href="{{ route('dashboard') }}">Dashboard</a>
            <span aria-hidden="true"> · </span>
            <a href="{{ route('prediction.create') }}">New estimate</a>
            <span aria-hidden="true"> · </span>
            <a href="{{ route('health-reports.index') }}">Printable report</a>
            <span aria-hidden="true"> · </span>
            <a href="{{ route('education.index') }}">Health education</a>
        </div>
    </header>

    @forelse ($records as $record)
        <article class="record">
            <h2>Assessment · {{ $record->assessment_date->format('M j, Y g:i A') }}</h2>
            <div class="measurements">
                @foreach ([
                    'Pregnancies' => 'pregnancies',
                    'Glucose' => 'glucose',
                    'Blood pressure' => 'blood_pressure',
                    'Skin thickness' => 'skin_thickness',
                    'Insulin' => 'insulin',
                    'BMI' => 'bmi',
                    'Diabetes pedigree function' => 'diabetes_pedigree_function',
                    'Age' => 'age',
                ] as $label => $field)
                    <div><strong>{{ $label }}:</strong> {{ $record->{$field} }}</div>
                @endforeach
            </div>
            @forelse ($record->predictionResults->take(1) as $result)
                <div class="result">
                    <p><strong>Selected prototype estimate</strong></p>
                    <p>Pima dataset outcome classification: {{ $result->predicted_outcome === 1 ? 'Positive (1)' : 'Negative (0)' }} · estimated probability of dataset outcome class 1: {{ number_format($result->probability_of_outcome_1 * 100, 1) }}%</p>
                </div>
            @empty
                <p class="note">No selected-model result is available for this historical assessment.</p>
            @endforelse
            <p class="note">Pima Indians Diabetes dataset prototype output; not medically validated for every person and not a diagnosis.</p>
        </article>
    @empty
        <p class="record">You do not have any saved health assessments yet.</p>
    @endforelse

    {{ $records->links() }}
</main>
</body>
</html>
