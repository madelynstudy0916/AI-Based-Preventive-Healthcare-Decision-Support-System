<section class="cdc-evidence-block" data-evaluation-subsection aria-labelledby="lifestyle-calibration-heading">
    @if (! $lifestyle)
        <h3 id="lifestyle-calibration-heading">Lifestyle calibration evidence</h3>
        <p>Saved lifestyle calibration evidence is unavailable; no curves or bin counts are inferred.</p>
    @else
        @php
            $lifestyleLabels = [
                'logistic_regression_binary' => 'Logistic Regression — binary',
                'logistic_regression_detailed' => 'Logistic Regression — detailed',
                'random_forest_binary' => 'Random Forest — binary',
                'random_forest_detailed' => 'Random Forest — detailed',
            ];
            $lifestyleMetrics = ['accuracy' => 'Accuracy', 'precision' => 'Precision', 'recall_sensitivity' => 'Sensitivity / recall', 'specificity' => 'Specificity', 'f1' => 'F1', 'roc_auc' => 'ROC-AUC', 'average_precision' => 'Average precision', 'brier_score' => 'Brier', 'log_loss' => 'Log loss'];
        @endphp
        <h3 id="lifestyle-calibration-heading">Confusion matrices and calibration</h3>
        <p>{{ $lifestyle['calibration_findings'] }}</p>
        <div class="cdc-reliability-grid">
            @foreach ($lifestyleLabels as $key => $label)
                @php
                    $matrix = $lifestyle['models'][$key]['metrics']['test']['confusion_matrix'];
                    $curve = $lifestyle['models'][$key]['chart_data']['calibration'];
                    $points = collect($curve['mean_predicted_probability'])->map(fn ($value, $index) => (45 + $value * 280).','. (235 - $curve['observed_positive_fraction'][$index] * 200))->implode(' ');
                @endphp
                <article class="cdc-chart-card" data-evaluation-subsection>
                    <h4>{{ $label }}</h4>
                    <p>Saved held-out calibration bins; the diagonal indicates agreement between model score and observed positive fraction.</p>
                    <table class="cdc-point-table"><caption>Actual rows; predicted columns</caption><thead><tr><th scope="col">Class</th><th scope="col">0</th><th scope="col">1</th></tr></thead><tbody><tr><th scope="row">0</th><td>{{ $matrix[0][0] }}</td><td>{{ $matrix[0][1] }}</td></tr><tr><th scope="row">1</th><td>{{ $matrix[1][0] }}</td><td>{{ $matrix[1][1] }}</td></tr></tbody></table>
                    <div class="cdc-chart-viewport" role="region" tabindex="0" aria-label="Scrollable chart; exact values are in the accompanying table"><svg viewBox="0 0 370 285" role="img" aria-label="{{ $label }} reliability diagram: observed positive fraction against mean predicted score" style="width:100%;height:auto">
                        <line x1="45" y1="235" x2="325" y2="35" stroke-dasharray="5 4" style="stroke:var(--cp-chart-axis)" />
                        <path d="M45 35 V235 H325" fill="none" style="stroke:var(--cp-chart-axis)" />
                        <polyline points="{{ $points }}" fill="none" stroke-width="3" style="stroke:var(--cp-chart-series-1)" />
                        @foreach ($curve['mean_predicted_probability'] as $index => $value)<circle cx="{{ 45 + $value * 280 }}" cy="{{ 235 - $curve['observed_positive_fraction'][$index] * 200 }}" r="4" style="fill:var(--cp-chart-series-1)" />@endforeach
                        <text x="45" y="257" font-size="12" fill="currentColor">0</text><text x="318" y="257" font-size="12" fill="currentColor">1</text><text x="60" y="277" font-size="12" fill="currentColor">Mean predicted score</text><text x="10" y="35" font-size="12" fill="currentColor">1</text><text x="10" y="235" font-size="12" fill="currentColor">0</text>
                    </svg></div>
                    <details class="evaluation-details" data-evaluation-subsection><summary>Calibration values and bin counts</summary><div class="cdc-table-wrap"><table class="cdc-point-table"><thead><tr><th scope="col">Mean score</th><th scope="col">Observed fraction</th><th scope="col">Count</th></tr></thead><tbody>@foreach ($curve['count'] as $index => $count)<tr><td>{{ number_format($curve['mean_predicted_probability'][$index], 4) }}</td><td>{{ number_format($curve['observed_positive_fraction'][$index], 4) }}</td><td>{{ number_format($count) }}</td></tr>@endforeach</tbody></table></div></details>
                </article>
            @endforeach
        </div>
        <details class="evaluation-details" data-evaluation-subsection><summary>Experiment limitations</summary><ul>@foreach ($lifestyle['limitations'] as $limitation)<li>{{ $limitation }}</li>@endforeach</ul></details>
        <p class="muted">Research results are read from versioned files. This page never trains a model or changes the deployed assessment.</p>

    @endif
</section>
