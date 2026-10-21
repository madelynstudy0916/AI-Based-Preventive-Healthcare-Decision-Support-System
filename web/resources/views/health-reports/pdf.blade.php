<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Health report</title>
    <style>
        body { color: #18332d; font-family: DejaVu Sans, sans-serif; font-size: 10px; }
        h1 { margin-bottom: 4px; font-size: 22px; }
        h2 { margin: 0 0 5px; font-size: 14px; }
        h3 { margin: 0 0 6px; font-size: 11px; }
        p { line-height: 1.45; }
        .muted { color: #52685f; }
        .summary { margin: 16px 0; padding: 10px; border: 1px solid #aabbb2; }
        .record { margin: 14px 0; padding: 12px; border: 1px solid #aabbb2; page-break-inside: avoid; }
        .measurements { width: 100%; margin: 10px 0; border-collapse: collapse; }
        .measurements td { width: 25%; padding: 4px; border: 1px solid #dce9e2; }
        .results { width: 100%; border-collapse: collapse; }
        .results td { width: 50%; padding: 8px; border: 1px solid #dce9e2; vertical-align: top; }
        .marker { margin: 6px 0; padding: 5px; border: 1px solid #9a7652; color: #62451f; }
        .disclaimer { margin-top: 18px; padding: 10px; border: 1px solid #819b8c; }
    </style>
</head>
<body>
    <h1>My health report</h1>
    <p class="muted">Assessment date range: {{ $startDate }} to {{ $endDate }}</p>
    <p class="muted">Report generated: {{ \App\Support\DisplayTime::format($generatedAt) }} Malaysia time (UTC+08:00)</p>
    <p class="muted">One selected prototype-model result is shown per assessment. It is an experimental estimate for the Pima dataset outcome class 1, not a medically validated personal risk percentage.</p>

    <div class="summary">
        <strong>{{ $records->count() }} assessment(s)</strong> in the selected date range.
        Measurements and results shown here are from the signed-in user's account.
    </div>

    @forelse ($records as $record)
        <article class="record">
            <h2>{{ $record->predictionResults->isEmpty() ? 'Health information update' : 'Assessment' }} {{ \App\Support\DisplayTime::format($record->assessment_date) }} MYT</h2>
            <p class="muted">Measured {{ \App\Support\DisplayTime::format($record->measured_at ?? $record->assessment_date) }} MYT</p>
            @if ($isDemoAccount)
                <p class="marker"><strong>Test/demo record:</strong> This assessment belongs to the seeded demo account.</p>
            @endif

            <table class="measurements">
                <tbody>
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
                    @if ($loop->iteration % 4 === 1)<tr>@endif
                    <td><strong>{{ $label }}:</strong> {{ $record->{$field} ?? 'Not provided' }}</td>
                    @if ($loop->iteration % 4 === 0 || $loop->last)</tr>@endif
                @endforeach
                </tbody>
            </table>

            @if ($record->predictionResults->isEmpty())
                <p class="muted">No selected-model result is available for this historical assessment.</p>
            @else
                @php($result = $record->predictionResults->first())
                @if ($result)
                    <table class="results">
                        <tbody><tr><td>
                            <h3>Selected prototype estimate</h3>
                            <p><strong>Prediction assessment date:</strong> {{ \App\Support\DisplayTime::format($result->assessment_date) }} MYT</p>
                            <p><strong>Pima dataset outcome classification:</strong> {{ $result->predicted_outcome === 1 ? 'Positive (1)' : 'Negative (0)' }}</p>
                            <p><strong>Estimated probability of dataset outcome class 1:</strong> {{ number_format($result->probability_of_outcome_1 * 100, 1) }}%</p>
                            @if ($result->hasTestOrDemoVersion())
                                <p class="marker"><strong>Test/demo result:</strong> this result is marked {{ $result->model_version }}.</p>
                            @endif
                        </td></tr></tbody>
                    </table>
                @endif
            @endif
        </article>
    @empty
        <p>No assessments were found in this date range.</p>
    @endforelse

    <aside class="disclaimer">
        <strong>Prototype disclaimer:</strong> These experimental results classify the Pima Indians Diabetes dataset outcome. The dataset represents Pima Indian women aged 21 and older. Applicability to other populations has not been established. Results are not medically validated, are not a diagnosis, and are not personal medical advice.
    </aside>
</body>
</html>
