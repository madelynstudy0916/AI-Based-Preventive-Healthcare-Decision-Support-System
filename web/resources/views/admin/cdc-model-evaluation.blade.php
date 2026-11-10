@extends('layouts.experience')

@section('title', 'CDC Diabetes Model Evaluation')
@section('description', 'Saved CDC BRFSS feature-count and lifestyle research comparisons, plus final bounded prototype validation.')
@section('body-class', 'cdc-evaluation carepulse-admin')
@section('authenticated-navigation', 'true')

@section('navigation')
    <x-admin-navigation />
@endsection

@section('content')
    @php
        $audit = $datasetAudit;
        $modelLabels = [
            'logistic_regression_full' => 'Logistic Regression — 21 features',
            'random_forest_full' => 'Random Forest — 21 features',
            'logistic_regression_simplified' => 'Logistic Regression — 10 features',
            'random_forest_simplified' => 'Random Forest — 10 features',
        ];
        $metricLabels = [
            'accuracy' => 'Accuracy',
            'precision' => 'Precision',
            'recall_sensitivity' => 'Sensitivity / recall',
            'specificity' => 'Specificity',
            'f1' => 'F1-score',
            'roc_auc' => 'ROC-AUC',
            'precision_recall_auc' => 'PR-AUC',
            'brier_score' => 'Brier score',
        ];
        $firstModelKey = array_key_first($modelLabels);
        $firstModel = $results['models'][$firstModelKey] ?? null;
    @endphp

    <div class="page-header cdc-page-header">
        <p class="eyebrow">Research evaluation · administrator access</p>
        <h1>CDC Diabetes Model Evaluation</h1>
        <p class="panel-intro">Two separate US BRFSS research comparisons: the original 21-feature versus 10-feature experiment, followed by the matched-cohort binary versus detailed lifestyle experiment. These historical comparisons retain their original research models and thresholds. Final bounded validation of the frozen LR and RF prototype appears separately below.</p>
        <p class="notice warning">This research page does not predict for CarePulse users, alter the Pima workflow, or provide a diagnosis. Training runs only through the documented Python command.</p>
    </div>

    <section class="cdc-panel" aria-labelledby="cdc-dataset-heading">
        <div class="cdc-section-heading">
            <div>
                <p class="eyebrow">Section A</p>
                <h2 id="cdc-dataset-heading">Original feature-count experiment: dataset overview</h2>
            </div>
            @if ($datasetLoaded)
                <span class="cdc-status cdc-status-loaded">Dataset loaded</span>
            @else
                <span class="cdc-status cdc-status-missing">Dataset not loaded</span>
            @endif
        </div>
        @if ($audit)
            <div class="cdc-stat-grid">
                <article class="cdc-stat-card">
                    <span>Records</span>
                    <strong>{{ number_format($audit['record_count']) }}</strong>
                </article>
                <article class="cdc-stat-card">
                    <span>Input features</span>
                    <strong>{{ $audit['feature_count'] }}</strong>
                </article>
                <article class="cdc-stat-card">
                    <span>Class 0 · other included statuses</span>
                    <strong>{{ number_format($audit['target']['distribution']['0']['count']) }}</strong>
                    <small>{{ number_format($audit['target']['distribution']['0']['proportion'] * 100, 2) }}%</small>
                </article>
                <article class="cdc-stat-card">
                    <span>Class 1 · reported diabetes</span>
                    <strong>{{ number_format($audit['target']['distribution']['1']['count']) }}</strong>
                    <small>{{ number_format($audit['target']['distribution']['1']['proportion'] * 100, 2) }}%</small>
                </article>
            </div>
            <dl class="cdc-facts">
                <div><dt>File</dt><dd><code>{{ $audit['dataset'] }}</code></dd></div>
                <div><dt>Dataset fingerprint</dt><dd><code>{{ $audit['sha256'] }}</code></dd></div>
                <div><dt>Source</dt><dd><a href="{{ $audit['source'] }}" rel="noreferrer">{{ $audit['source'] }}</a></dd></div>
                <div><dt>Underlying source</dt><dd>{{ $audit['underlying_source'] }}</dd></div>
                <div><dt>Target</dt><dd><code>Diabetes_binary</code>: 1 = reported diabetes; 0 = other included statuses (no diabetes, prediabetes/borderline and pregnancy-only diabetes). Unknown/refused/missing status was excluded.</dd></div>
            </dl>
            <h3>Input features ({{ $audit['feature_count'] }})</h3>
            <ul class="cdc-feature-list">
                @foreach (array_slice($audit['columns'], 1) as $feature)
                    <li><code>{{ $feature }}</code></li>
                @endforeach
            </ul>
            <p class="notice warning">This outcome is not a time-defined prediction of future diabetes onset; it represents prepared, cross-sectional US survey observations.</p>
            <div class="cdc-audit-notes">
                <p><strong>Data validation:</strong> {{ array_sum($audit['missing_values']) === 0 ? 'No missing values detected.' : 'Missing values were detected; see the audit report.' }} Values were checked against the documented coding ranges.</p>
                <p><strong>Duplicate observations:</strong> {{ number_format($audit['duplicates']['exact_duplicate_observations_after_first']) }} exact duplicate rows, {{ number_format($audit['duplicates']['rows_repeating_an_input_feature_vector_after_first']) }} repeated full-feature rows, and {{ number_format($audit['duplicates']['rows_repeating_a_simplified_feature_vector_after_first']) }} repeated simplified-feature rows after first occurrence. Rows are retained; identical simplified inputs are kept in one partition to prevent leakage for both models.</p>
                <p><strong>Conflicting identical feature vectors:</strong> {{ number_format($audit['duplicates']['feature_groups_with_conflicting_target_labels']) }} groups have different target labels for identical input features.</p>
                <p><strong>Demographic / socioeconomic attributes:</strong> Sex, age category, education, and income are present and require careful interpretation.</p>
                <p><strong>Licence:</strong> {{ $audit['licence_status'] }}</p>
            </div>
        @elseif ($datasetLoaded)
            <p class="notice warning">The CSV exists, but its validated audit report is unavailable. Run the explicit CDC audit command before relying on dataset details.</p>
        @else
            <div class="cdc-empty-state" role="status">
                <h3>Dataset not loaded</h3>
                <p>Place the exact Kaggle file in <code>ml_experiments/cdc/data/raw/</code>, then run the documented audit command. No evaluation metrics are shown.</p>
            </div>
        @endif
    </section>

    <section class="cdc-panel" aria-labelledby="cdc-comparison-heading">
        <p class="eyebrow">Section B</p>
        <h2 id="cdc-comparison-heading">Model comparison</h2>
        @if ($results)
            <p class="muted">Saved experiment version: <code>{{ $results['experiment']['model_version'] }}</code>. The four entries below are research fits; they are separate from the deployed CDC model version.</p>
        @endif
        <p class="panel-intro">The table compares actual held-out test results for each independently trained feature configuration. Select a model name to inspect its plots and confusion matrix.</p>
        @if ($results)
            <div class="cdc-table-wrap" role="region" tabindex="0" aria-label="Scrollable CDC test model comparison table">
                <table class="cdc-comparison-table">
                    <thead>
                        <tr>
                            <th scope="col">Experiment</th>
                            <th scope="col">Threshold</th>
                            @foreach ($metricLabels as $label)
                                <th scope="col">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($modelLabels as $key => $label)
                            @php($model = $results['models'][$key])
                            <tr>
                                <th scope="row">
                                    <button class="cdc-model-choice" type="button" data-cdc-model-choice="{{ $key }}" aria-pressed="{{ $key === $firstModelKey ? 'true' : 'false' }}">
                                        {{ $label }}
                                    </button>
                                </th>
                                <td>{{ number_format($model['threshold'], 4) }}</td>
                                @foreach (array_keys($metricLabels) as $metric)
                                    <td>{{ number_format($model['test_metrics'][$metric], 4) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="muted">Class imbalance is retained in each partition. Thresholds are selected on validation data, not on this test set. Accuracy alone is not used to select or recommend a model.</p>
            <figure class="cdc-chart-card">
                <figcaption><strong>Held-out model comparison</strong><span>Positive-class F1, sensitivity, ROC-AUC, and PR-AUC are compared on the same untouched test partition; higher is better for these measures.</span></figcaption>
                <canvas id="cdc-comparison-chart" width="900" height="390" role="img" aria-label="Grouped bar chart comparing F1, sensitivity, ROC-AUC, and PR-AUC for the four CDC experiments. The table below provides exact values.">
                    Interactive chart unavailable; use the model comparison table above.
                </canvas>
                <div class="cdc-table-wrap">
                    <table class="cdc-point-table">
                        <caption>Exact values plotted in the model comparison chart</caption>
                        <thead><tr><th scope="col">Experiment</th><th scope="col">F1-score</th><th scope="col">Sensitivity</th><th scope="col">ROC-AUC</th><th scope="col">PR-AUC</th></tr></thead>
                        <tbody>
                            @foreach ($modelLabels as $key => $label)
                                <tr>
                                    <th scope="row">{{ $label }}</th>
                                    <td>{{ number_format($results['models'][$key]['test_metrics']['f1'], 4) }}</td>
                                    <td>{{ number_format($results['models'][$key]['test_metrics']['recall_sensitivity'], 4) }}</td>
                                    <td>{{ number_format($results['models'][$key]['test_metrics']['roc_auc'], 4) }}</td>
                                    <td>{{ number_format($results['models'][$key]['test_metrics']['precision_recall_auc'], 4) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </figure>
        @else
            <div class="cdc-empty-state" role="status">
                <h3>Evaluation results unavailable</h3>
                <p>{{ $datasetLoaded ? 'The dataset is loaded, but evaluation results have not been generated. Run the explicit Python training command; this page never starts training.' : 'No dataset or genuine evaluation results are available. No example or simulated metrics are displayed.' }}</p>
            </div>
        @endif
    </section>

    <section class="cdc-panel" aria-labelledby="cdc-performance-heading">
        <p class="eyebrow">Section C</p>
        <h2 id="cdc-performance-heading">Performance analysis</h2>
        @if ($results && $firstModel)
            <div class="cdc-model-controls">
                <label for="cdc-model-select">Inspect trained model</label>
                <select id="cdc-model-select">
                    @foreach ($modelLabels as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
                <span id="cdc-model-version" class="cdc-status">{{ $results['experiment']['model_version'] }}</span>
            </div>
            <p id="cdc-experiment-details" class="muted">
                {{ $firstModel['algorithm_label'] }} · {{ $firstModel['feature_count'] }} selected features · validation threshold {{ number_format($firstModel['threshold'], 4) }}.
                Trained {{ $results['experiment']['trained_at_utc'] }}.
            </p>
            <p id="cdc-threshold-rule" class="cdc-info-note">{{ $firstModel['threshold_selection'] }}</p>

            <h3>Selected model metrics</h3>
            <dl class="cdc-metric-grid">
                @foreach ($metricLabels as $metric => $label)
                    <div class="cdc-metric-card">
                        <dt>{{ $label }}</dt>
                        <dd data-cdc-metric="{{ $metric }}">{{ number_format($firstModel['test_metrics'][$metric], 4) }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="muted">Brier score summarizes probability error (lower is better). PR-AUC is average precision and is useful to read alongside class imbalance. Values shown are from the untouched test partition.</p>
            <h3>In-sample training versus untouched test</h3>
            <p class="muted">A larger training score than test score can indicate overfitting. Training metrics are in-sample, so this is a descriptive comparison rather than an unbiased estimate of generalization.</p>
            <div class="cdc-table-wrap">
                <table class="cdc-gap-table">
                    <thead><tr><th scope="col">Metric</th><th scope="col">Training</th><th scope="col">Test</th><th scope="col">Test − training</th></tr></thead>
                    <tbody>
                        @foreach (['accuracy' => 'Accuracy', 'f1' => 'F1-score', 'roc_auc' => 'ROC-AUC', 'brier_score' => 'Brier score'] as $metric => $label)
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                <td data-cdc-training="{{ $metric }}">{{ number_format($firstModel['training_metrics'][$metric], 4) }}</td>
                                <td data-cdc-test="{{ $metric }}">{{ number_format($firstModel['test_metrics'][$metric], 4) }}</td>
                                <td data-cdc-gap="{{ $metric }}">{{ number_format($firstModel['test_metrics'][$metric] - $firstModel['training_metrics'][$metric], 4) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="cdc-matrix-block">
                <div>
                    <h3>Confusion matrix</h3>
                    <p class="muted">Rows are actual classes; columns are predicted classes. Counts use the validation-selected threshold.</p>
                </div>
                <div class="cdc-table-wrap">
                    <table class="cdc-matrix-table" aria-label="Selected model test confusion matrix">
                        <thead><tr><th scope="col">Actual / predicted</th><th scope="col">Other included statuses (0)</th><th scope="col">Reported diabetes (1)</th></tr></thead>
                        <tbody>
                            <tr><th scope="row">Other included statuses (0)</th><td data-cdc-matrix="0-0">{{ $firstModel['test_metrics']['confusion_matrix'][0][0] }}</td><td data-cdc-matrix="0-1">{{ $firstModel['test_metrics']['confusion_matrix'][0][1] }}</td></tr>
                            <tr><th scope="row">Reported diabetes (1)</th><td data-cdc-matrix="1-0">{{ $firstModel['test_metrics']['confusion_matrix'][1][0] }}</td><td data-cdc-matrix="1-1">{{ $firstModel['test_metrics']['confusion_matrix'][1][1] }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <h3>Test performance charts</h3>
            <div class="cdc-chart-grid">
                <figure class="cdc-chart-card">
                    <figcaption><strong>ROC curve</strong><span>Shows sensitivity against false-positive rate as the threshold varies.</span></figcaption>
                    <canvas id="cdc-roc-chart" width="720" height="360" role="img" aria-label="Selected model ROC curve. The associated table lists representative false-positive and true-positive rates.">
                        Interactive chart unavailable; use the ROC-AUC metric and accessible point table.
                    </canvas>
                    <div class="cdc-table-wrap">
                        <table class="cdc-point-table" id="cdc-roc-points">
                            <caption>Representative ROC curve points</caption>
                            <thead><tr><th scope="col">False-positive rate</th><th scope="col">True-positive rate</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </figure>
                <figure class="cdc-chart-card">
                    <figcaption><strong>Precision–recall curve</strong><span>Shows precision against sensitivity across probability thresholds.</span></figcaption>
                    <canvas id="cdc-pr-chart" width="720" height="360" role="img" aria-label="Selected model precision-recall curve. The associated table lists representative recall and precision values.">
                        Interactive chart unavailable; use the PR-AUC metric and accessible point table.
                    </canvas>
                    <div class="cdc-table-wrap">
                        <table class="cdc-point-table" id="cdc-pr-points">
                            <caption>Representative precision–recall curve points</caption>
                            <thead><tr><th scope="col">Recall</th><th scope="col">Precision</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </figure>
                <figure class="cdc-chart-card">
                    <figcaption><strong>Calibration</strong><span>Compares predicted probabilities with observed positive fractions; closer to the diagonal is better calibrated.</span></figcaption>
                    <canvas id="cdc-calibration-chart" width="720" height="360" role="img" aria-label="Selected model calibration chart. The associated table includes predicted probability, observed positive fraction, and bin count.">
                        Interactive chart unavailable; use the Brier score and accessible calibration table.
                    </canvas>
                    <div class="cdc-table-wrap">
                        <table class="cdc-point-table" id="cdc-calibration-points">
                            <caption>Test-set calibration bins</caption>
                            <thead><tr><th scope="col">Mean predicted probability</th><th scope="col">Observed positive fraction</th><th scope="col">Observations</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </figure>
            </div>

            <h3>Descriptive subgroup results</h3>
            <p class="muted">Test-set summaries by recorded sex code and broad age category are descriptive only. They do not establish fairness or clinical validity.</p>
            <div class="cdc-table-wrap" role="region" tabindex="0" aria-label="Scrollable test subgroup metrics">
                <table class="cdc-subgroup-table">
                    <thead><tr><th scope="col">Group</th><th scope="col">Test observations</th><th scope="col">Sensitivity</th><th scope="col">Specificity</th><th scope="col">F1-score</th></tr></thead>
                    <tbody id="cdc-subgroup-rows"></tbody>
                </table>
            </div>

            <h3>Feature configuration and parameters</h3>
            <p id="cdc-model-parameters" class="muted"></p>
            <ul id="cdc-model-features" class="cdc-feature-list">
                @foreach ($firstModel['features'] as $feature)
                    <li><code>{{ $feature }}</code></li>
                @endforeach
            </ul>
        @else
            <div class="cdc-empty-state" role="status">
                <h3>Performance charts unavailable</h3>
                <p>Charts, confusion matrices, and metrics will appear only after genuine model evaluation output is generated.</p>
            </div>
        @endif

        <div class="cdc-explainer-grid">
            <article><h3>Sensitivity / recall</h3><p>Of observations with target class 1, the proportion correctly classified as class 1.</p></article>
            <article><h3>Specificity</h3><p>Of observations with target class 0, the proportion correctly classified as class 0.</p></article>
            <article><h3>F1-score</h3><p>The harmonic mean of positive-class precision and sensitivity; it balances these two measures, but does not show all error costs.</p></article>
            <article><h3>ROC-AUC</h3><p>How well model scores rank a randomly selected class 1 above class 0 across thresholds. It is not a calibration measure and can look favorable with an imbalanced target.</p></article>
        </div>
    </section>

    <section class="cdc-panel" aria-labelledby="cdc-limitations-heading">
        <p class="eyebrow">Section D</p>
        <h2 id="cdc-limitations-heading">Model limitations and conclusion</h2>
        <ul class="cdc-limitations">
            <li><strong>Source population:</strong> prepared survey respondents in the United States; performance is not validated for Malaysian users.</li>
            <li><strong>Survey outcome:</strong> cross-sectional reported diabetes in class 1; other included statuses, including prediabetes and pregnancy-only diabetes, in class 0. This is not onset within a defined future time window.</li>
            <li><strong>Self-reporting:</strong> recall, reporting, survey sampling, and dataset-preparation choices may affect labels and predictors.</li>
            <li><strong>Class imbalance:</strong> class 1 is the minority. Class weighting and validation threshold selection do not remove bias or guarantee useful operating characteristics.</li>
            <li><strong>Risk-score interpretation:</strong> scores are experimental classifier outputs, not diagnoses or clinically validated individual probabilities.</li>
            <li><strong>Clinical validity:</strong> a held-out test score does not establish clinical utility, prospective benefit, generalizability, or fairness.</li>
            <li><strong>Data rights:</strong> confirm the Kaggle uploader and original CDC/BRFSS licence terms before redistribution.</li>
        </ul>
        @if ($results)
            <p class="cdc-conclusion"><strong>Research conclusion:</strong> {{ $results['recommendation']['message'] }}</p>
            <p class="muted">No model is automatically selected from the highest accuracy or connected to production assessments, the Pima Flask endpoint, health records, or personalised recommendations.</p>
        @else
            <p class="cdc-conclusion"><strong>Research conclusion:</strong> No model recommendation is available because genuine experiment results have not been loaded.</p>
        @endif
    </section>

    @if ($results && $firstModel)
        <script>
            (() => {
                const models = @js($results['models']);
                const select = document.getElementById('cdc-model-select');
                const palette = getComputedStyle(document.documentElement);
                const color = (token) => palette.getPropertyValue(token).trim();
                const format = (value) => value === null || value === undefined ? '—' : Number(value).toFixed(4);
                const matrixCell = (row, column, value) => {
                    const cell = document.querySelector(`[data-cdc-matrix="${row}-${column}"]`);
                    if (cell) cell.textContent = String(value);
                };
                const addRows = (tableId, rows) => {
                    const body = document.querySelector(`#${tableId} tbody`);
                    body.replaceChildren();
                    rows.forEach((values) => {
                        const row = document.createElement('tr');
                        values.forEach((value) => {
                            const cell = document.createElement('td');
                            cell.textContent = value;
                            row.append(cell);
                        });
                        body.append(row);
                    });
                };
                const sampledRows = (series) => {
                    const indexes = Array.from({ length: Math.min(10, series.x.length) }, (_, index) =>
                        Math.round(index * (series.x.length - 1) / Math.max(1, Math.min(10, series.x.length) - 1)));
                    return [...new Set(indexes)].map((index) => [
                        format(series.x[index]),
                        format(series.y[index]),
                    ]);
                };
                const drawComparisonChart = () => {
                    const canvas = document.getElementById('cdc-comparison-chart');
                    const context = canvas.getContext('2d');
                    if (!context) return;
                    const metrics = [
                        { key: 'f1', label: 'F1-score', token: '--cp-chart-series-1' },
                        { key: 'recall_sensitivity', label: 'Sensitivity', token: '--cp-chart-series-2' },
                        { key: 'roc_auc', label: 'ROC-AUC', token: '--cp-chart-series-3' },
                        { key: 'precision_recall_auc', label: 'PR-AUC', token: '--cp-chart-series-4' },
                    ];
                    const keys = Object.keys(models);
                    const left = 250;
                    const right = canvas.width - 24;
                    const top = 60;
                    const rowHeight = (canvas.height - top - 12) / keys.length;
                    const plotWidth = right - left;
                    context.clearRect(0, 0, canvas.width, canvas.height);
                    context.font = '13px system-ui, sans-serif';
                    context.textAlign = 'center';
                    for (let tick = 0; tick <= 4; tick += 1) {
                        const value = tick / 4;
                        const position = left + value * plotWidth;
                        context.beginPath();
                        context.strokeStyle = color('--cp-chart-grid');
                        context.moveTo(position, top - 8);
                        context.lineTo(position, canvas.height - 12);
                        context.stroke();
                        context.fillStyle = color('--cp-chart-axis');
                        context.fillText(value.toFixed(2), position, top - 18);
                    }
                    keys.forEach((key, index) => {
                        const model = models[key];
                        const center = top + rowHeight * (index + 0.5);
                        context.textAlign = 'right';
                        context.fillStyle = color('--cp-text');
                        context.fillText(
                            `${model.algorithm_label} · ${model.feature_count} features`,
                            left - 12,
                            center + 4,
                        );
                        const barHeight = Math.min(9, rowHeight / 7);
                        const barGap = 3;
                        const totalHeight = metrics.length * barHeight + (metrics.length - 1) * barGap;
                        metrics.forEach((metric, metricIndex) => {
                            const barY = center - totalHeight / 2 + metricIndex * (barHeight + barGap);
                            context.fillStyle = color(metric.token);
                            context.fillRect(
                                left,
                                barY,
                                model.test_metrics[metric.key] * plotWidth,
                                barHeight,
                            );
                        });
                    });
                    let legendX = left;
                    const legendY = 22;
                    context.textAlign = 'left';
                    metrics.forEach((metric) => {
                        context.fillStyle = color(metric.token);
                        context.fillRect(legendX, legendY - 9, 10, 10);
                        context.fillStyle = color('--cp-text');
                        context.fillText(metric.label, legendX + 15, legendY);
                        legendX += 115;
                    });
                };
                const drawChart = (canvas, series, options = {}) => {
                    const context = canvas.getContext('2d');
                    if (!context || !series.x.length) return;
                    const width = canvas.width;
                    const height = canvas.height;
                    const plot = { left: 64, right: width - 24, top: 24, bottom: height - 52 };
                    const x = (value) => plot.left + value * (plot.right - plot.left);
                    const y = (value) => plot.bottom - value * (plot.bottom - plot.top);
                    context.clearRect(0, 0, width, height);
                    context.font = '15px system-ui, sans-serif';
                    context.lineWidth = 1;
                    context.strokeStyle = color('--cp-chart-grid');
                    context.fillStyle = color('--cp-chart-axis');
                    for (let tick = 0; tick <= 4; tick += 1) {
                        const value = tick / 4;
                        context.beginPath();
                        context.moveTo(x(value), plot.top);
                        context.lineTo(x(value), plot.bottom);
                        context.moveTo(plot.left, y(value));
                        context.lineTo(plot.right, y(value));
                        context.stroke();
                        context.fillText(value.toFixed(2), x(value) - 15, plot.bottom + 22);
                        context.fillText(value.toFixed(2), 8, y(value) + 5);
                    }
                    if (options.diagonal) {
                        context.beginPath();
                        context.setLineDash([6, 5]);
                        context.strokeStyle = color('--cp-chart-axis');
                        context.moveTo(x(0), y(0));
                        context.lineTo(x(1), y(1));
                        context.stroke();
                        context.setLineDash([]);
                    }
                    context.beginPath();
                    context.lineWidth = 3;
                    context.strokeStyle = color('--cp-chart-series-1');
                    series.x.forEach((xValue, index) => {
                        if (index === 0) context.moveTo(x(xValue), y(series.y[index]));
                        else context.lineTo(x(xValue), y(series.y[index]));
                    });
                    context.stroke();
                    context.fillStyle = color('--cp-chart-axis');
                    context.textAlign = 'center';
                    context.fillText(options.xLabel, (plot.left + plot.right) / 2, height - 8);
                    context.save();
                    context.translate(17, (plot.top + plot.bottom) / 2);
                    context.rotate(-Math.PI / 2);
                    context.fillText(options.yLabel, 0, 0);
                    context.restore();
                };
                const renderSubgroups = (groups) => {
                    const rows = [];
                    Object.entries(groups.sex_code || {}).forEach(([code, group]) => {
                        rows.push([`Sex code ${code}`, group.count, format(group.metrics.recall_sensitivity), format(group.metrics.specificity), format(group.metrics.f1)]);
                    });
                    Object.entries(groups.age_category || {}).forEach(([label, group]) => {
                        rows.push([label, group.count, format(group.metrics.recall_sensitivity), format(group.metrics.specificity), format(group.metrics.f1)]);
                    });
                    addRows('cdc-subgroup-rows', rows);
                };
                const render = (modelKey) => {
                    const model = models[modelKey];
                    if (!model) return;
                    document.querySelectorAll('[data-cdc-metric]').forEach((element) => {
                        element.textContent = format(model.test_metrics[element.dataset.cdcMetric]);
                    });
                    document.querySelectorAll('[data-cdc-training]').forEach((element) => {
                        const metric = element.dataset.cdcTraining;
                        element.textContent = format(model.training_metrics[metric]);
                    });
                    document.querySelectorAll('[data-cdc-test]').forEach((element) => {
                        const metric = element.dataset.cdcTest;
                        element.textContent = format(model.test_metrics[metric]);
                    });
                    document.querySelectorAll('[data-cdc-gap]').forEach((element) => {
                        const metric = element.dataset.cdcGap;
                        element.textContent = format(model.test_metrics[metric] - model.training_metrics[metric]);
                    });
                    const matrix = model.test_metrics.confusion_matrix;
                    matrix.forEach((row, rowIndex) => row.forEach((value, columnIndex) => matrixCell(rowIndex, columnIndex, value)));
                    document.getElementById('cdc-experiment-details').textContent =
                        `${model.algorithm_label} · ${model.feature_count} selected features · validation threshold ${format(model.threshold)}.`;
                    document.getElementById('cdc-threshold-rule').textContent = model.threshold_selection;
                    document.getElementById('cdc-model-parameters').textContent =
                        `Parameters: ${JSON.stringify(model.parameters)}`;
                    const featureList = document.getElementById('cdc-model-features');
                    featureList.replaceChildren();
                    model.features.forEach((feature) => {
                        const item = document.createElement('li');
                        const code = document.createElement('code');
                        code.textContent = feature;
                        item.append(code);
                        featureList.append(item);
                    });
                    drawChart(document.getElementById('cdc-roc-chart'), model.chart_data.roc_curve, {
                        diagonal: true,
                        xLabel: 'False-positive rate',
                        yLabel: 'True-positive rate',
                    });
                    drawChart(document.getElementById('cdc-pr-chart'), model.chart_data.precision_recall_curve, {
                        xLabel: 'Recall',
                        yLabel: 'Precision',
                    });
                    drawChart(document.getElementById('cdc-calibration-chart'), {
                        x: model.chart_data.calibration.mean_predicted_probability,
                        y: model.chart_data.calibration.observed_positive_fraction,
                    }, {
                        diagonal: true,
                        xLabel: 'Mean predicted probability',
                        yLabel: 'Observed positive fraction',
                    });
                    addRows('cdc-roc-points', sampledRows(model.chart_data.roc_curve));
                    addRows('cdc-pr-points', sampledRows(model.chart_data.precision_recall_curve));
                    addRows('cdc-calibration-points', model.chart_data.calibration.mean_predicted_probability.map((value, index) => [
                        format(value),
                        format(model.chart_data.calibration.observed_positive_fraction[index]),
                        model.chart_data.calibration.count[index],
                    ]));
                    renderSubgroups(model.subgroup_test_metrics);
                    document.querySelectorAll('[data-cdc-model-choice]').forEach((button) => {
                        button.setAttribute('aria-pressed', String(button.dataset.cdcModelChoice === modelKey));
                    });
                    if (select.value !== modelKey) select.value = modelKey;
                };
                select.addEventListener('change', () => render(select.value));
                document.querySelectorAll('[data-cdc-model-choice]').forEach((button) => {
                    button.addEventListener('click', () => render(button.dataset.cdcModelChoice));
                });
                drawComparisonChart();
                render(select.value);
            })();
        </script>
    @endif
    @include('admin.partials.lifestyle-evaluation', ['lifestyle' => $lifestyleResults])
    @include('admin.partials.cdc-bounded-validation', ['bounded' => $boundedResults])
@endsection
