<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Model evaluation | {{ config('app.name', 'Laravel') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2f7f4; color: #18332d; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
        main { width: min(100% - 32px, 1180px); margin: 0 auto; padding: 34px 0 64px; }
        nav, header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; }
        nav { margin-bottom: 32px; }
        a { color: #18704f; font-weight: 700; text-decoration: none; }
        h1 { margin: 8px 0; font-size: clamp(2rem, 5vw, 2.8rem); letter-spacing: -.04em; }
        h2 { margin: 0 0 12px; font-size: 1.2rem; }
        h3 { margin: 0 0 10px; font-size: 1rem; }
        p, li { line-height: 1.55; }
        .muted { color: #62766e; }
        section, .notice { margin-top: 18px; padding: 22px; border: 1px solid #dce9e2; border-radius: 14px; background: #fff; }
        .notice { border-color: #e8d8a8; background: #fffaf0; color: #604e21; }
        .selected { border-color: #b8d8c9; background: #f7fbf8; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th, td { padding: 11px 10px; border-bottom: 1px solid #e7eee9; white-space: nowrap; }
        th { color: #52685f; font-size: .84rem; }
        .candidate-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 400px), 1fr)); gap: 14px; }
        .candidate { min-width: 0; padding: 18px; border: 1px solid #e7eee9; border-radius: 11px; background: #fff; }
        .matrix { width: min(100%, 430px); margin-top: 10px; text-align: center; }
        .matrix th, .matrix td { padding: 8px; white-space: normal; }
        .badge { display: inline-block; padding: 4px 9px; border: 1px solid #b8d8c9; border-radius: 99px; color: #285d49; font-size: .8rem; font-weight: 800; }
        .status { padding: 12px 14px; border-left: 4px solid #52846d; background: #e9f3ed; }
        .status.disabled { border-color: #b42318; background: #fef3f2; color: #7a271a; }
        code { overflow-wrap: anywhere; }
        @media (max-width: 600px) { main { padding-top: 24px; } section, .notice { padding: 17px; } }
    </style>
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <x-admin-navigation />
<main>
    <header>
        <div>
            <span class="badge">Tutor-facing evaluation</span>
            <h1>Model evaluation</h1>
            <p class="muted">Measured comparison of the two candidate models using this project’s Pima dataset and preprocessing.</p>
        </div>
    </header>

    @if ($results === null)
        <section class="notice" role="status">
            <h2>Evaluation results unavailable</h2>
            <p>The saved selection evaluation is missing, unreadable, or invalid. No example metrics are shown.</p>
        </section>
    @else
        <aside class="notice" role="note">
            <strong>Prototype evaluation only.</strong>
            This application classifies the Pima Indians Diabetes dataset’s Outcome (class 1 is positive). The dataset represents Pima Indian women aged 21 and older. The model and threshold are not medically validated and do not provide a diagnosis or clinically validated risk category.
        </aside>

        @php
            $metricLabels = [
                'accuracy' => 'Accuracy',
                'precision' => 'Positive-class precision',
                'recall' => 'Positive-class recall / sensitivity',
                'specificity' => 'Specificity',
                'f1' => 'Positive-class F1',
                'roc_auc' => 'ROC-AUC',
            ];
            $selected = $results['selection']['selected_model'];
        @endphp

        <section class="selected" aria-labelledby="selection-heading">
            <h2 id="selection-heading">Selection result</h2>
            <p><strong>Selected model:</strong> {{ $modelLabels[$selected] }}</p>
            <p><strong>Model version:</strong> {{ $modelVersion }}</p>
            <p><strong>Primary rule:</strong> highest positive-class F1 on stratified out-of-fold training predictions.</p>
            <p><strong>Tie-breakers:</strong> higher positive-class recall/sensitivity, then higher ROC-AUC.</p>
            <p><strong>Threshold rule:</strong> the selected model’s threshold maximizes positive-class F1 on its out-of-fold training scores; ties use higher recall, then the higher threshold. Threshold: <strong>{{ number_format($results['held_out_test']['threshold'], 6) }}</strong>.</p>
            <p class="muted">Evaluation data: {{ $results['experiment']['rows'] }} dataset rows; {{ $results['experiment']['training_rows'] }} stratified training rows and {{ $results['experiment']['held_out_test_rows'] }} held-out test rows. Five-fold stratified cross-validation on training data (seed {{ $results['experiment']['cross_validation']['random_seed'] }}); held-out test used once for final evaluation.</p>
            <p class="muted">Dataset SHA-256: <code>{{ $results['experiment']['dataset_sha256'] }}</code></p>
        </section>

        <section aria-labelledby="candidate-results-heading">
            <h2 id="candidate-results-heading">Candidate out-of-fold training results</h2>
            <p class="muted">Each model’s positive-class F1-maximizing threshold is chosen using training-only out-of-fold scores. Metrics are computed from those out-of-fold predictions; ROC-AUC uses the continuous scores.</p>
            <div class="table-wrap" role="region" tabindex="0" aria-label="Scrollable candidate model metrics table">
                <table>
                    <thead><tr><th scope="col">Candidate</th><th scope="col">OOF threshold</th>@foreach ($metricLabels as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach ($modelLabels as $key => $label)
                        @php($candidate = $results['selection']['candidates'][$key])
                        <tr>
                            <th scope="row">{{ $label }} @if ($key === $selected)<span class="badge">Selected</span>@endif</th>
                            <td>{{ number_format($candidate['threshold_from_oof_training_predictions'], 6) }}</td>
                            @foreach (array_keys($metricLabels) as $metric)
                                <td>{{ number_format($candidate['oof_training_metrics'][$metric], 3) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="candidate-grid" style="margin-top:16px">
                @foreach ($modelLabels as $key => $label)
                    <article class="candidate">
                        <h3>{{ $label }} — OOF confusion matrix</h3>
                        <table class="matrix" aria-label="{{ $label }} out-of-fold confusion matrix">
                            <thead><tr><th scope="col">Actual / predicted</th><th scope="col">Class 0</th><th scope="col">Class 1</th></tr></thead>
                            <tbody>
                            <tr><th scope="row">Actual 0</th><td>{{ $results['selection']['candidates'][$key]['oof_training_confusion_matrix'][0][0] }}</td><td>{{ $results['selection']['candidates'][$key]['oof_training_confusion_matrix'][0][1] }}</td></tr>
                            <tr><th scope="row">Actual 1</th><td>{{ $results['selection']['candidates'][$key]['oof_training_confusion_matrix'][1][0] }}</td><td>{{ $results['selection']['candidates'][$key]['oof_training_confusion_matrix'][1][1] }}</td></tr>
                            </tbody>
                        </table>
                    </article>
                @endforeach
            </div>
        </section>

        <section aria-labelledby="test-results-heading">
            <h2 id="test-results-heading">Selected model — held-out test results</h2>
            <p class="muted">The selected model and threshold were fixed before this held-out evaluation. Confusion matrix layout is [[true negatives, false positives], [false negatives, true positives]].</p>
            <div class="table-wrap" role="region" tabindex="0" aria-label="Scrollable held-out test metrics table">
                <table>
                    <thead><tr>@foreach ($metricLabels as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody><tr>@foreach (array_keys($metricLabels) as $metric)<td>{{ number_format($results['held_out_test']['metrics'][$metric], 3) }}</td>@endforeach</tr></tbody>
                </table>
            </div>
            <table class="matrix" aria-label="Selected model held-out confusion matrix">
                <thead><tr><th scope="col">Actual / predicted</th><th scope="col">Class 0</th><th scope="col">Class 1</th></tr></thead>
                <tbody>
                <tr><th scope="row">Actual 0</th><td>{{ $results['held_out_test']['metrics']['confusion_matrix'][0][0] }}</td><td>{{ $results['held_out_test']['metrics']['confusion_matrix'][0][1] }}</td></tr>
                <tr><th scope="row">Actual 1</th><td>{{ $results['held_out_test']['metrics']['confusion_matrix'][1][0] }}</td><td>{{ $results['held_out_test']['metrics']['confusion_matrix'][1][1] }}</td></tr>
                </tbody>
            </table>
            <p class="status {{ $results['held_out_test']['alert_eligible'] ? '' : 'disabled' }}" role="status">
                @if ($results['held_out_test']['alert_eligible'])
                    Higher-estimated-likelihood alerts are enabled by the evaluation gate: held-out F1 exceeds the all-positive reference F1 ({{ number_format($results['held_out_test']['alert_gate']['all_positive_reference_f1'], 3) }}) and held-out ROC-AUC exceeds 0.5.
                @else
                    Higher-estimated-likelihood alerts are disabled because the held-out results did not pass the evaluation gate. {{ $results['held_out_test']['limitation'] }}
                @endif
            </p>
            <p><strong>Plain-language limitation:</strong> {{ $results['held_out_test']['limitation'] }}</p>
            <p class="muted">These results do not establish general performance, calibration, clinical usefulness, or applicability outside the dataset population.</p>
        </section>

        <section aria-labelledby="preprocessing-heading">
            <h2 id="preprocessing-heading">Dataset and preprocessing</h2>
            <p>{{ $results['experiment']['dataset'] }} · {{ $results['experiment']['rows'] }} rows · positive class {{ $results['experiment']['positive_class'] }}.</p>
            <p>{{ $results['experiment']['preprocessing'] }}</p>
            <ul>
                @foreach ($results['experiment']['candidate_definitions'] as $key => $definition)
                    <li><strong>{{ $modelLabels[$key] }}:</strong> {{ $definition }}</li>
                @endforeach
            </ul>
        </section>
    @endif
</main>
</body>
</html>
