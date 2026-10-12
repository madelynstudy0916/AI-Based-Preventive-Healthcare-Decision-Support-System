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
    <p class="muted">Report generated: {{ $generatedAt->format('j M Y, g:i A') }} MYT</p>
    <p class="muted">The model outputs are experimental estimates of the dataset's outcome class 1. Each model is shown separately; these percentages are not medically validated personal risk percentages.</p>

    <div class="summary">
        <strong>{{ $records->count() }} assessment(s)</strong> in the selected date range.
        Measurements and results shown here are from the signed-in user's account.
    </div>

    @forelse ($records as $record)
        <article class="record">
            <h2>Assessment {{ $record->assessment_date->format('M j, Y g:i A') }}</h2>
            <p class="muted">Measured {{ $record->measured_at?->format('M j, Y g:i A') ?? $record->assessment_date->format('M j, Y g:i A') }}</p>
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
                    <td><strong>{{ $label }}:</strong> {{ $record->{$field} }}</td>
                    @if ($loop->iteration % 4 === 0 || $loop->last)</tr>@endif
                @endforeach
                </tbody>
            </table>

            @if ($record->predictionResults->isEmpty())
                <p class="muted">No prediction results are attached to this assessment.</p>
            @else
                <table class="results">
                    <tbody>
                    <tr>
                        @foreach (['logistic_regression' => 'Logistic Regression', 'random_forest' => 'Random Forest'] as $model => $label)
                            <td>
                                <h3>{{ $label }}</h3>
                                @forelse ($record->predictionResults->where('model_name', $model) as $result)
                                    <p><strong>Prediction assessment date:</strong> {{ $result->assessment_date->format('M j, Y g:i A') }}</p>
                                    <p><strong>Prototype outcome:</strong> {{ $result->predicted_outcome === 1 ? 'Positive (1)' : 'Negative (0)' }}</p>
                                    <p><strong>Estimated probability of dataset outcome class 1:</strong> {{ number_format($result->probability_of_outcome_1 * 100, 1) }}%</p>
                                    <p class="muted">Model version {{ $result->model_version }}</p>
                                    @if ($result->hasTestOrDemoVersion())
                                        <p class="marker"><strong>Test/demo result:</strong> the stored model version is marked {{ $result->model_version }}.</p>
                                    @endif
                                @empty
                                    <p class="muted">No result saved for this model.</p>
                                @endforelse
                            </td>
                        @endforeach
                    </tr>
                    </tbody>
                </table>
            @endif
        </article>
    @empty
        <p>No assessments were found in this date range.</p>
    @endforelse

    <aside class="disclaimer">
        <strong>Prototype disclaimer:</strong> These are experimental estimates from models trained on the Pima Indians Diabetes dataset, which represents Pima Indian women aged 21 and older. Applicability to other populations has not been established. Results are not medically validated, are not a diagnosis, and are not personal medical advice. The displayed percentages are estimates for dataset outcome class 1, not medically validated personal risk percentages. Logistic Regression and Random Forest results are shown separately and are not combined.
    </aside>
</body>
</html>
