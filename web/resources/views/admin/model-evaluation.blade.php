@extends('layouts.experience')

@section('title', 'Model Evaluation')
@section('description', 'Pima dataset evaluation: saved candidate comparisons, held-out results and prototype limitations.')
@section('body-class', 'model-evaluation carepulse-admin')
@section('authenticated-navigation', 'true')

@section('navigation')
    <x-admin-navigation />
@endsection

@section('content')
<div class="evaluation-page" data-evaluation-page>
    <div class="page-header evaluation-header">
        <p class="eyebrow">Pima dataset · administrator access</p>
        <h1>Model evaluation</h1>
        <p class="panel-intro">Measured comparison of the two candidate models using this project’s Pima dataset and preprocessing.</p>
        <a class="evaluation-research-link" href="{{ route('research.model-evaluation') }}">View the separate CDC research evaluation <span aria-hidden="true">→</span></a>
        <p class="evaluation-caption">CDC feature-count, binary and detailed lifestyle experiments use different evaluation setups. Their results are kept on the CDC page and should not be treated as directly equivalent to this Pima evaluation.</p>
    </div>
    <div class="evaluation-search" data-evaluation-search hidden role="search" aria-label="Search evaluation content">
        <label for="evaluation-search-input">Find in this evaluation</label>
        <div class="evaluation-search-controls">
            <input type="search" id="evaluation-search-input" placeholder="Try sensitivity, Random Forest or threshold" aria-describedby="evaluation-search-help evaluation-search-status" aria-controls="evaluation-search-results" autocomplete="off">
            <button type="button" class="secondary" data-evaluation-search-clear disabled>Clear search</button>
        </div>
        <p id="evaluation-search-help" class="evaluation-caption">Search headings, models, metrics and technical details. Use ↓ to reach results, Tab to move between them and Enter to open one. Escape clears the search.</p>
        <p id="evaluation-search-status" aria-live="polite" aria-atomic="true"></p>
        <ul id="evaluation-search-results" class="evaluation-search-results" aria-label="Matching evaluation sections" hidden></ul>
    </div>
    @if ($results === null)
        <section data-evaluation-section aria-labelledby="unavailable-heading" class="notice" role="status">
            <h2 id="unavailable-heading" tabindex="-1">Evaluation results unavailable</h2>
            <p>The saved selection evaluation is missing, unreadable, or invalid. No example metrics are shown.</p>
        </section>
    @else
        <aside class="notice warning" role="note">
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
        <x-evaluation-navigation :sections="[
            'selection-heading' => '01 Overview',
            'preprocessing-heading' => '02 Dataset & setup',
            'candidate-results-heading' => '03 Model comparison',
            'test-results-heading' => '04 Held-out results',
            'matrices-heading' => '05 Confusion matrices',
            'tradeoffs-heading' => '06 Selection & trade-offs',
            'metrics-heading' => '07 Metric guide',
        ]" />
        <section class="evaluation-panel evaluation-overview" data-evaluation-section aria-labelledby="selection-heading">
            <p class="eyebrow">01 · Evaluation overview</p>
            <h2 id="selection-heading" tabindex="-1">Selection result</h2>
            <p><strong>Selected model:</strong> {{ $modelLabels[$selected] }}</p>
            <p><strong>Model version:</strong> {{ $modelVersion }}</p>
            <p>The candidates are compared using training data first. The selected model is then checked once on a separate held-out test set. These stages answer different questions and are shown separately below.</p>
            <p class="evaluation-caption">“Selected” records the saved evaluation decision. It does not identify whichever model has the highest accuracy, and this page does not independently verify the model loaded by the prediction service.</p>
        </section>

        <section class="evaluation-panel" data-evaluation-section aria-labelledby="preprocessing-heading">
            <p class="eyebrow">02 · Dataset and evaluation setup</p>
            <h2 id="preprocessing-heading" tabindex="-1">Dataset and preprocessing</h2>
            <p>{{ $results['experiment']['dataset'] }} · {{ $results['experiment']['rows'] }} rows · positive class {{ $results['experiment']['positive_class'] }}.</p>
            <p class="muted">Evaluation data: {{ $results['experiment']['rows'] }} dataset rows; {{ $results['experiment']['training_rows'] }} stratified training rows and {{ $results['experiment']['held_out_test_rows'] }} held-out test rows. Five-fold stratified cross-validation on training data (seed {{ $results['experiment']['cross_validation']['random_seed'] }}); held-out test used once for final evaluation.</p>
            <p>Out-of-fold (OOF) means each training row is scored by a model fitted on the other folds. The held-out rows are reserved for the final check, after model and threshold selection.</p>
            <details class="evaluation-details" data-evaluation-subsection>
                <summary>Technical details: preprocessing, candidate definitions and dataset identity</summary>
                <p>{{ $results['experiment']['preprocessing'] }}</p>
                <ul>
                    @foreach ($results['experiment']['candidate_definitions'] as $key => $definition)
                        <li><strong>{{ $modelLabels[$key] }}:</strong> {{ $definition }}</li>
                    @endforeach
                </ul>
                <p class="muted">Dataset SHA-256: <code>{{ $results['experiment']['dataset_sha256'] }}</code></p>
            </details>
        </section>

        <section class="evaluation-panel" data-evaluation-section aria-labelledby="candidate-results-heading">
            <p class="eyebrow">03 · Model performance comparison</p>
            <h2 id="candidate-results-heading" tabindex="-1">Candidate out-of-fold training results</h2>
            <p class="muted">Each model’s positive-class F1-maximizing threshold is chosen using training-only out-of-fold scores. Metrics are computed from those out-of-fold predictions; ROC-AUC uses the continuous scores.</p>
            <p>All six metrics are scores on a <strong>0–1 scale, not percentages</strong>. Higher values indicate better performance for each measure here, but each measures something different. Accuracy alone does not determine the selected model. <a href="#metrics-heading">Read the metric guide</a>.</p>
            <figure class="evaluation-comparison" data-evaluation-comparison hidden aria-labelledby="comparison-caption">
                <figcaption id="comparison-caption"><strong>Two candidates, the same training evaluation</strong><span>Grouped horizontal bars use a shared 0–1 scale. Labels reproduce the exact three-decimal values in the source table below.</span></figcaption>
                <div class="evaluation-bar-groups" data-evaluation-bars></div>
            </figure>
            <div class="table-wrap" role="region" tabindex="0" aria-label="Scrollable candidate model metrics table">
                <table id="evaluation-candidate-table"><caption>Candidate scores and OOF thresholds — saved training evaluation</caption>
                    <thead><tr><th scope="col">Candidate</th><th scope="col">OOF threshold</th>@foreach ($metricLabels as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach ($modelLabels as $key => $label)
                        @php($candidate = $results['selection']['candidates'][$key])
                        <tr>
                            <th scope="row"><span data-evaluation-model-label>{{ $label }}</span> @if ($key === $selected)<span class="evaluation-badge">Selected</span>@endif</th>
                            <td>{{ number_format($candidate['threshold_from_oof_training_predictions'], 6) }}</td>
                            @foreach (array_keys($metricLabels) as $metric)
                                <td>{{ number_format($candidate['oof_training_metrics'][$metric], 3) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="evaluation-panel" data-evaluation-section aria-labelledby="test-results-heading">
            <p class="eyebrow">04 · Final evaluation</p>
            <h2 id="test-results-heading" tabindex="-1">Selected model — held-out test results</h2>
            <p class="muted">The selected model and threshold were fixed before this held-out evaluation. Confusion matrix layout is [[true negatives, false positives], [false negatives, true positives]].</p>
            <p>These scores describe the selected model on the reserved test rows. They are not another candidate comparison; the saved evaluation does not supply held-out results for the other candidate.</p>
            <div class="table-wrap" role="region" tabindex="0" aria-label="Scrollable held-out test metrics table">
                <table id="evaluation-test-table"><caption>Selected model held-out scores — 0–1 scale</caption>
                    <thead><tr>@foreach ($metricLabels as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody><tr>@foreach (array_keys($metricLabels) as $metric)<td>{{ number_format($results['held_out_test']['metrics'][$metric], 3) }}</td>@endforeach</tr></tbody>
                </table>
            </div>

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

        <section class="evaluation-panel" data-evaluation-section aria-labelledby="matrices-heading">
            <p class="eyebrow">05 · Classification counts</p>
            <h2 id="matrices-heading" tabindex="-1">Confusion matrices</h2>
            <p>Rows show the actual dataset Outcome; columns show the predicted class. Class 1 is the positive Outcome and class 0 is the negative Outcome. Correct classifications lie on the diagonal; the other two cells show errors. A predicted class is not a diagnosis.</p>
            <p class="evaluation-caption">Heatmap shading represents counts within each matrix: darker means more rows. Each matrix uses its own count scale; compare the printed counts and evaluation stage, rather than colour across matrices. The tables remain readable without colour.</p>
            <div class="evaluation-matrix-grid">
                @foreach ($modelLabels as $key => $label)
                    <article class="evaluation-matrix-card" data-evaluation-subsection>
                        <h3>{{ $label }} — OOF confusion matrix</h3>
                        <table class="evaluation-matrix" data-evaluation-matrix aria-label="{{ $label }} out-of-fold confusion matrix">
                            <thead><tr><th scope="col">Actual / predicted</th><th scope="col">Class 0</th><th scope="col">Class 1</th></tr></thead>
                            <tbody>
                                <tr><th scope="row">Actual 0</th><td>{{ $results['selection']['candidates'][$key]['oof_training_confusion_matrix'][0][0] }}</td><td>{{ $results['selection']['candidates'][$key]['oof_training_confusion_matrix'][0][1] }}</td></tr>
                                <tr><th scope="row">Actual 1</th><td>{{ $results['selection']['candidates'][$key]['oof_training_confusion_matrix'][1][0] }}</td><td>{{ $results['selection']['candidates'][$key]['oof_training_confusion_matrix'][1][1] }}</td></tr>
                            </tbody>
                        </table>
                    </article>
                @endforeach
            </div>
            <article class="evaluation-matrix-card" data-evaluation-subsection>
                <h3>Selected model — held-out confusion matrix</h3>
                <p class="evaluation-caption">Final test predictions</p>
                <table class="evaluation-matrix" data-evaluation-matrix aria-label="Selected model held-out confusion matrix">
                    <thead><tr><th scope="col">Actual / predicted</th><th scope="col">Class 0</th><th scope="col">Class 1</th></tr></thead>
                    <tbody>
                        <tr><th scope="row">Actual 0</th><td>{{ $results['held_out_test']['metrics']['confusion_matrix'][0][0] }}</td><td>{{ $results['held_out_test']['metrics']['confusion_matrix'][0][1] }}</td></tr>
                        <tr><th scope="row">Actual 1</th><td>{{ $results['held_out_test']['metrics']['confusion_matrix'][1][0] }}</td><td>{{ $results['held_out_test']['metrics']['confusion_matrix'][1][1] }}</td></tr>
                    </tbody>
                </table>
            </article>
            <details class="evaluation-details" data-evaluation-subsection>
                <summary>Technical details: true and false classifications</summary>
                <dl class="evaluation-definitions">
                    <div><dt>True negative (TN)</dt><dd>Actual 0, predicted 0: a negative Outcome correctly classified.</dd></div>
                    <div><dt>False positive (FP)</dt><dd>Actual 0, predicted 1: a negative Outcome classified as positive.</dd></div>
                    <div><dt>False negative (FN)</dt><dd>Actual 1, predicted 0: a positive Outcome missed by the classifier.</dd></div>
                    <div><dt>True positive (TP)</dt><dd>Actual 1, predicted 1: a positive Outcome correctly classified.</dd></div>
                </dl>
            </details>
        </section>

        <section class="evaluation-panel" data-evaluation-section aria-labelledby="tradeoffs-heading">
            <p class="eyebrow">06 · Model selection and trade-offs</p>
            <h2 id="tradeoffs-heading" tabindex="-1">How the saved selection was made</h2>
            <p>F1 balances positive-class precision and recall. Recall describes how many positive Outcomes are found; precision describes how often a positive prediction is correct. Neither shows every type of error or establishes clinical usefulness.</p>
            <p>Use the candidate table to examine these trade-offs. The saved selection follows the rule below; a higher value for any one metric does not replace that decision.</p>
            <details class="evaluation-details" data-evaluation-subsection>
                <summary>Technical details: selection rules and fixed threshold</summary>
                <p><strong>Primary rule:</strong> highest positive-class F1 on stratified out-of-fold training predictions.</p>
                <p><strong>Tie-breakers:</strong> higher positive-class recall/sensitivity, then higher ROC-AUC.</p>
                <p><strong>Threshold rule:</strong> the selected model’s threshold maximizes positive-class F1 on its out-of-fold training scores; ties use higher recall, then the higher threshold. Threshold: <strong>{{ number_format($results['held_out_test']['threshold'], 6) }}</strong>.</p>
            </details>
        </section>

        <section class="evaluation-panel" data-evaluation-section aria-labelledby="metrics-heading">
            <p class="eyebrow">07 · Technical explanations and limitations</p>
            <h2 id="metrics-heading" tabindex="-1">Reading the metrics</h2>
            <p>Every positive-class metric below refers to Outcome 1 in the Pima dataset. Higher is better for these displayed scores, read alongside the counts and population limitations.</p>
            <div class="evaluation-metric-guide">
                <article data-evaluation-subsection>
                    <h3>Accuracy</h3>
                    <p>The proportion of all rows classified correctly, whether Outcome 0 or 1. It can hide differences in how well each class is recognised.</p>
                    <details class="evaluation-details">
                        <summary>Technical definition: Accuracy</summary>
                        <p><code>(TP + TN) / (TP + TN + FP + FN)</code>. Both classes contribute to this score.</p>
                    </details>
                </article>
                <article data-evaluation-subsection>
                    <h3>Positive-class precision</h3>
                    <p>Of the rows predicted as Outcome 1, the proportion whose actual Outcome is 1.</p>
                    <details class="evaluation-details">
                        <summary>Technical definition: Positive-class precision</summary>
                        <p><code>TP / (TP + FP)</code>. The evaluation uses zero when this denominator is zero.</p>
                    </details>
                </article>
                <article data-evaluation-subsection>
                    <h3>Positive-class recall / sensitivity</h3>
                    <p>Of the rows with actual Outcome 1, the proportion correctly predicted as class 1. Lower recall means more positive Outcomes are missed.</p>
                    <details class="evaluation-details">
                        <summary>Technical definition: Positive-class recall / sensitivity</summary>
                        <p><code>TP / (TP + FN)</code>. Recall and sensitivity are names for the same measure here. The evaluation uses zero when this denominator is zero.</p>
                    </details>
                </article>
                <article data-evaluation-subsection>
                    <h3>Specificity</h3>
                    <p>Of the rows with actual Outcome 0, the proportion correctly predicted as class 0.</p>
                    <details class="evaluation-details">
                        <summary>Technical definition: Specificity</summary>
                        <p><code>TN / (TN + FP)</code>. The evaluation uses zero when this denominator is zero.</p>
                    </details>
                </article>
                <article data-evaluation-subsection>
                    <h3>Positive-class F1</h3>
                    <p>A single measure balancing positive-class precision and recall. It does not include true negatives or express the consequences of each error.</p>
                    <details class="evaluation-details">
                        <summary>Technical definition: Positive-class F1</summary>
                        <p><code>2 × precision × recall / (precision + recall)</code>, equivalently <code>2TP / (2TP + FP + FN)</code>. The evaluation uses zero when the score is undefined.</p>
                    </details>
                </article>
                <article data-evaluation-subsection>
                    <h3>ROC-AUC / AUC</h3>
                    <p>How well continuous scores rank positive Outcomes above negative Outcomes across thresholds. This is not the accuracy at the chosen threshold or a measure of calibration.</p>
                    <details class="evaluation-details">
                        <summary>Technical definition: ROC-AUC / AUC</summary>
                        <p>Area under the receiver operating characteristic curve: true-positive rate (recall) against false-positive rate, <code>FP / (FP + TN)</code>, as the score threshold varies. The saved ROC-AUC is computed from continuous scores, rather than predicted classes.</p>
                    </details>
                </article>
            </div>
            <aside class="evaluation-data-note" role="note"><strong>Available visual evidence</strong><p>The Pima results supplied to this page contain ROC-AUC scores but no ROC curve coordinates, so no ROC curve is drawn. Separate class-distribution counts are also unavailable in the page data; no class-distribution chart is inferred from the matrices.</p></aside>
        </section>
    @endif
</div>
@endsection
