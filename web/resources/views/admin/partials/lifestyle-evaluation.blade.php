<section class="cdc-panel" aria-labelledby="lifestyle-experiment-heading">
    <p class="eyebrow">Separate research experiment</p>
    <h2 id="lifestyle-experiment-heading">Lifestyle Feature Representation Experiment</h2>
    @if (! $lifestyle)
        <p class="notice warning" role="status">Lifestyle experiment results unavailable. A valid saved evaluation and its matching reconstruction audit are required. Opening this page never trains models.</p>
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
        <p>{{ $lifestyle['dataset'] }} · <code>{{ $lifestyle['version'] }}</code></p>
        <p class="notice warning"><strong>Verified target:</strong> {{ $lifestyle['target_definition'] }} Both experiments use this target. Their different cohorts and partitions prevent a direct comparison of their absolute metrics as evidence of a lifestyle effect. All four lifestyle models are research models, not deployed models.</p>
        <div class="cdc-stat-grid">
            <article class="cdc-stat-card"><span>Matched eligible respondents</span><strong>{{ number_format($lifestyle['eligible_records']) }}</strong></article>
            <article class="cdc-stat-card"><span>Class 0 · includes prediabetes</span><strong>{{ number_format($lifestyle['class_counts'][0]) }}</strong></article>
            <article class="cdc-stat-card"><span>Class 1 · reported diabetes</span><strong>{{ number_format($lifestyle['class_counts'][1]) }}</strong></article>
            <article class="cdc-stat-card"><span>Shared held-out test respondents</span><strong>{{ number_format($lifestyle['partitions']['test']['rows']) }}</strong></article>
        </div>
        <dl class="cdc-facts">
            <div><dt>Shared predictors</dt><dd>{{ implode(', ', $lifestyle['shared_features']) }}</dd></div>
            <div><dt>Binary lifestyle</dt><dd>Any non-work physical activity, fruit at least daily, vegetables at least daily.</dd></div>
            <div><dt>Detailed lifestyle</dt><dd>PA1MIN_ moderate-equivalent minutes/week, _FRUTSUM/100 and _VEGESUM/100 consumption frequencies/day. Fruit includes 100% juice; frequency is not portion size.</dd></div>
            <div><dt>Preprocessing</dt><dd>Detailed lifestyle values use fixed log1p; LR uses training-only scaling. The seven shared predictors and target are unchanged between representations.</dd></div>
            <div><dt>Partitions</dt><dd>{{ $lifestyle['split_method'] }} Train {{ number_format($lifestyle['partitions']['train']['rows']) }}; validation {{ number_format($lifestyle['partitions']['validation']['rows']) }}; test {{ number_format($lifestyle['partitions']['test']['rows']) }}.</dd></div>
            <div><dt>Cohort fingerprint</dt><dd><code>{{ $lifestyle['cohort_sha256'] }}</code></dd></div>
        </dl>
        <h3>Matched held-out model results</h3>
        <div class="cdc-table-wrap" role="region" tabindex="0" aria-label="Lifestyle model metrics">
            <table class="cdc-comparison-table">
                <caption>All four models use the same test respondents. Thresholds were selected only on validation data.</caption>
                <thead><tr><th scope="col">Model</th><th scope="col">Threshold</th>@foreach ($lifestyleMetrics as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($lifestyleLabels as $key => $label)<tr><th scope="row">{{ $label }}</th><td>{{ number_format($lifestyle['models'][$key]['threshold'], 6) }}</td>@foreach ($lifestyleMetrics as $metric => $metricLabel)<td>{{ number_format($lifestyle['models'][$key]['metrics']['test'][$metric], 4) }}</td>@endforeach</tr>@endforeach</tbody>
            </table>
        </div>
        @foreach (['average_precision' => 'Average precision', 'roc_auc' => 'ROC-AUC'] as $metric => $label)
            <figure class="cdc-chart-card">
                <figcaption><strong>{{ $label }} comparison</strong><span>Higher values indicate better held-out discrimination. Exact values are in the table above.</span></figcaption>
                <svg viewBox="0 0 840 270" role="img" aria-label="{{ $label }} for binary and detailed Logistic Regression and Random Forest" style="width:100%;height:auto">
                    <line x1="260" y1="220" x2="760" y2="220" style="stroke:var(--cp-chart-axis)" />
                    @foreach ($lifestyleLabels as $key => $modelLabel)
                        @php
                            $score = $lifestyle['models'][$key]['metrics']['test'][$metric];
                        @endphp
                        <text x="5" y="{{ 38 + $loop->index * 50 }}" fill="currentColor" font-size="13">{{ $modelLabel }}</text>
                        <rect x="260" y="{{ 18 + $loop->index * 50 }}" width="{{ $score * 500 }}" height="28" style="fill:var(--cp-chart-series-{{ str_ends_with($key, '_binary') ? '1' : '2' }})" />
                        <text x="{{ 268 + $score * 500 }}" y="{{ 38 + $loop->index * 50 }}" fill="currentColor" font-size="13">{{ number_format($score, 4) }}</text>
                    @endforeach
                    <text x="260" y="245" fill="currentColor" font-size="13">0</text><text x="750" y="245" fill="currentColor" font-size="13">1</text>
                </svg>
            </figure>
        @endforeach
        <h3>Paired differences and uncertainty</h3>
        <p>Detailed minus binary; positive favors detailed except Brier score. Intervals use 300 paired bootstrap resamples of the common test groups, with fitted models and thresholds frozen.</p>
        <div class="cdc-table-wrap" role="region" tabindex="0" aria-label="Paired lifestyle differences with confidence intervals">
            <table class="cdc-point-table"><thead><tr><th scope="col">Algorithm</th><th scope="col">Metric</th><th scope="col">Difference</th><th scope="col">95% interval</th></tr></thead><tbody>
                @foreach ($lifestyle['paired_comparisons'] as $algorithm => $comparison)
                    @foreach ($comparison['metrics'] as $metric => $interval)
                        <tr><th scope="row">{{ $algorithm === 'logistic_regression' ? 'Logistic Regression' : 'Random Forest' }}</th><td>{{ $lifestyleMetrics[$metric] }}</td><td>{{ sprintf('%+.5f', $interval['difference']) }}</td><td>{{ sprintf('%+.5f to %+.5f', $interval['lower'], $interval['upper']) }}</td></tr>
                    @endforeach
                @endforeach
            </tbody></table>
        </div>
        <p class="notice info"><strong>Interpretation:</strong> {{ $lifestyle['interpretation'] }}</p>
        @if ($lifestyle['models']['random_forest_detailed']['metrics']['test']['recall_sensitivity'] < $lifestyle['models']['random_forest_binary']['metrics']['test']['recall_sensitivity'])
            <p>At their separately selected validation thresholds, detailed Random Forest sensitivity is lower ({{ number_format($lifestyle['models']['random_forest_detailed']['metrics']['test']['recall_sensitivity'], 4) }} versus {{ number_format($lifestyle['models']['random_forest_binary']['metrics']['test']['recall_sensitivity'], 4) }}). Improved ranking or F1 does not guarantee improved sensitivity.</p>
        @endif
        <h3>Confusion matrices and calibration</h3>
        <p>{{ $lifestyle['calibration_findings'] }}</p>
        <div class="cdc-stat-grid">
            @foreach ($lifestyleLabels as $key => $label)
                @php
                    $matrix = $lifestyle['models'][$key]['metrics']['test']['confusion_matrix'];
                    $curve = $lifestyle['models'][$key]['chart_data']['calibration'];
                    $points = collect($curve['mean_predicted_probability'])->map(fn ($value, $index) => (45 + $value * 280).','. (235 - $curve['observed_positive_fraction'][$index] * 200))->implode(' ');
                @endphp
                <article class="cdc-chart-card">
                    <h4>{{ $label }}</h4>
                    <p>Saved held-out calibration bins; the diagonal indicates agreement between model score and observed positive fraction.</p>
                    <table class="cdc-point-table"><caption>Actual rows; predicted columns</caption><thead><tr><th scope="col">Class</th><th scope="col">0</th><th scope="col">1</th></tr></thead><tbody><tr><th scope="row">0</th><td>{{ $matrix[0][0] }}</td><td>{{ $matrix[0][1] }}</td></tr><tr><th scope="row">1</th><td>{{ $matrix[1][0] }}</td><td>{{ $matrix[1][1] }}</td></tr></tbody></table>
                    <svg viewBox="0 0 370 285" role="img" aria-label="{{ $label }} reliability diagram: observed positive fraction against mean predicted score" style="width:100%;height:auto">
                        <line x1="45" y1="235" x2="325" y2="35" stroke-dasharray="5 4" style="stroke:var(--cp-chart-axis)" />
                        <path d="M45 35 V235 H325" fill="none" style="stroke:var(--cp-chart-axis)" />
                        <polyline points="{{ $points }}" fill="none" stroke-width="3" style="stroke:var(--cp-chart-series-1)" />
                        @foreach ($curve['mean_predicted_probability'] as $index => $value)<circle cx="{{ 45 + $value * 280 }}" cy="{{ 235 - $curve['observed_positive_fraction'][$index] * 200 }}" r="4" style="fill:var(--cp-chart-series-1)" />@endforeach
                        <text x="45" y="257" font-size="12" fill="currentColor">0</text><text x="318" y="257" font-size="12" fill="currentColor">1</text><text x="60" y="277" font-size="12" fill="currentColor">Mean predicted score</text><text x="10" y="35" font-size="12" fill="currentColor">1</text><text x="10" y="235" font-size="12" fill="currentColor">0</text>
                    </svg>
                    <details><summary>Calibration values and bin counts</summary><div class="cdc-table-wrap"><table class="cdc-point-table"><thead><tr><th>Mean score</th><th>Observed fraction</th><th>Count</th></tr></thead><tbody>@foreach ($curve['count'] as $index => $count)<tr><td>{{ number_format($curve['mean_predicted_probability'][$index], 4) }}</td><td>{{ number_format($curve['observed_positive_fraction'][$index], 4) }}</td><td>{{ number_format($count) }}</td></tr>@endforeach</tbody></table></div></details>
                </article>
            @endforeach
        </div>
        <details><summary>Experiment limitations</summary><ul>@foreach ($lifestyle['limitations'] as $limitation)<li>{{ $limitation }}</li>@endforeach</ul></details>
        <p class="muted">Research results are read from versioned files. This page never trains a model or changes the deployed assessment.</p>
    @endif
</section>
