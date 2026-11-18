<section class="cdc-evidence-block" data-evaluation-subsection aria-labelledby="bounded-heading">
    <p class="eyebrow">Controlled prototype operating point</p>
    <h3 id="bounded-heading">Final bounded RF validation</h3>
    @if (! $bounded)
        <p class="notice warning" role="status">Bounded validation results unavailable. The earlier research comparisons remain available. No model is evaluated or trained by opening this page.</p>
    @else
        @php
            $labels = ['deployed_lr' => 'Frozen 10-feature LR reference', 'rf_binary' => 'Binary lifestyle RF reference', 'rf_detailed' => 'Detailed lifestyle RF prototype'];
            $columns = ['precision' => 'Precision', 'recall_sensitivity' => 'Recall', 'f1' => 'F1', 'roc_auc' => 'ROC-AUC', 'average_precision' => 'Average precision', 'brier_score' => 'Brier'];
        @endphp
        <p><code>{{ $bounded['prototype']['model_version'] }}</code> · threshold <code>{{ sprintf('%.17g', $bounded['prototype']['threshold']) }}</code></p>
        <p class="notice">{{ $lifestyleActive ? 'The detailed assessment is enabled in this local/test environment.' : 'The original LR assessment is selected; the RF prototype remains prepared.' }} This is a controlled FYP prototype, not clinical deployment. The original research tables above retain their original thresholds.</p>
        <p>{{ $bounded['evaluation']['target_definition'] }}</p>
        <p>The validation-only threshold met both LR precision and recall constraints. Modest improvements on the historical hold-out are not independent confirmation: those test data were previously inspected. Scores are not adequately calibrated as individual clinical probabilities.</p>
        @foreach (['validation' => $bounded['validation'], 'test' => $bounded['evaluation']['metrics']] as $partition => $models)
            <h3>{{ $partition === 'validation' ? 'Common clean validation — 19,996 respondents' : 'Previously inspected historical hold-out — 21,655 respondents' }}</h3>
            <div class="cdc-table-wrap" role="region" tabindex="0" aria-label="{{ $partition }} bounded results">
                <table class="cdc-comparison-table">
                    <caption>Saved matched-cohort results; detailed RF uses the frozen prototype threshold. Counts: false negatives (FN), false positives (FP).</caption>
                    <thead><tr><th scope="col">Model</th>@foreach ($columns as $label)<th scope="col">{{ $label }}</th>@endforeach<th scope="col">FN</th><th scope="col">FP</th></tr></thead>
                    <tbody>@foreach ($labels as $key => $label)<tr><th scope="row">{{ $label }}</th>@foreach ($columns as $metric => $metricLabel)<td>{{ number_format($models[$key][$metric], 4) }}</td>@endforeach<td>{{ number_format($models[$key]['confusion_matrix'][1][0]) }}</td><td>{{ number_format($models[$key]['confusion_matrix'][0][1]) }}</td></tr>@endforeach</tbody>
                </table>
            </div>
        @endforeach
        <p>Detailed RF historical mean score {{ number_format($bounded['evaluation']['calibration']['rf_detailed']['mean_score'], 4) }}, observed reported-diabetes fraction {{ number_format($bounded['evaluation']['calibration']['rf_detailed']['observed_positive_fraction'], 4) }}. Lower Brier score alone does not establish adequate calibration.</p>
        <p class="muted-note">These tables load saved validation/evaluation JSON and its freeze hash. Page requests perform no prediction, threshold search, training or dataset reconstruction.</p>
    @endif
</section>
