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
<div class="evaluation-page cdc-research-page" data-evaluation-page data-cdc-research-page>
    <div class="page-header"><p class="eyebrow">CDC · administrator access</p><h1>CDC Diabetes Model Evaluation</h1><p class="panel-intro">The current assessment selection, its supporting research, and the limits of the available evidence.</p></div>
    <div class="evaluation-search" data-evaluation-search hidden role="search" aria-label="Search evaluation content">
        <label for="evaluation-search-input">Find in this evaluation</label>
        <div class="evaluation-search-controls">
            <input type="search" id="evaluation-search-input" placeholder="Try RF, calibration or FruitFrequency" aria-describedby="evaluation-search-help evaluation-search-status" aria-controls="evaluation-search-results" autocomplete="off">
            <button type="button" class="secondary" data-evaluation-search-clear disabled>Clear search</button>
        </div>
        <p id="evaluation-search-help" class="evaluation-caption">Search headings, models, features, metrics and technical details. Use ↓ to reach results, Tab to move between them and Enter to open one. Escape clears the search.</p>
        <p id="evaluation-search-status" aria-live="polite" aria-atomic="true"></p>
        <ul id="evaluation-search-results" class="evaluation-search-results" aria-label="Matching evaluation sections" hidden></ul>
    </div>
    <x-evaluation-navigation label="CDC evaluation sections" :sections="[
        'cdc-overview-heading' => '01 Overview',
        'cdc-final-model-heading' => '02 Final assessment model',
        'cdc-dataset-heading' => '03 Dataset & target',
        'cdc-inputs-heading' => '04 Assessment inputs',
        'cdc-setup-heading' => '05 Evaluation setup',
        'cdc-comparison-heading' => '06 Model comparison',
        'cdc-performance-heading' => '07 Prediction errors',
        'cdc-discrimination-heading' => '08 Discrimination',
        'cdc-calibration-heading' => '09 Calibration',
        'cdc-selection-heading' => '10 Selection & trade-offs',
        'cdc-integration-heading' => '11 Assessment integration',
        'cdc-limitations-heading' => '12 Limitations',
        'cdc-glossary-heading' => '13 Metric glossary',
        'cdc-provenance-heading' => '14 Data sources',
    ]" />
    <section class="cdc-panel" data-evaluation-section aria-labelledby="cdc-overview-heading">
        <p class="eyebrow">01 · Evaluation overview</p>
        <h2 id="cdc-overview-heading" tabindex="-1">What this page evaluates</h2>

        <p>Two separate US BRFSS research comparisons: the original 21-feature versus 10-feature experiment, followed by the matched-cohort binary versus detailed lifestyle experiment. These historical comparisons retain their original research models and thresholds. Final bounded validation of the frozen LR and RF prototype appears separately below.</p>
        <p>The user assessment uses the confirmed detailed Random Forest selection described below. The evaluation target is survey-reported diabetes status, rather than future disease onset; class 0 includes prediabetes and pregnancy-only diabetes.</p>
        <p class="notice warning">This research page does not predict for CarePulse users, alter the Pima workflow, or provide a diagnosis. Training runs only through the documented Python command.</p>
    </section>
    <section class="cdc-panel cdc-final-model" data-evaluation-section aria-labelledby="cdc-final-model-heading">
        <p class="eyebrow">02 · Current assessment selection</p>
        <h2 id="cdc-final-model-heading" tabindex="-1">Final model used in user assessment</h2>

        <p class="evaluation-badge">User-confirmed selection · controlled academic prototype</p>
        <dl class="cdc-final-identity">
            <div><dt>Final model</dt><dd>Random Forest — detailed</dd></div>
            <div><dt>Active driver</dt><dd><code>lifestyle_rf</code></dd></div>
            <div><dt>Model identifier</dt><dd><code>cdc_random_forest</code></dd></div>
            <div><dt>Feature configuration</dt><dd><code>detailed_lifestyle_10</code></dd></div>
            <div><dt>Dataset</dt><dd>CDC</dd></div>
        </dl>
        <p>This is the model selected for the current user assessment, as confirmed by the project owner. “Detailed” refers to the lifestyle inputs, not a different prediction target. It is distinct from the historical research fits and their original thresholds.</p>
        @if ($lifestyleActive)
            <p class="notice">Existing application mode: the detailed lifestyle assessment is enabled in this local/test environment. This page does not contact the prediction service or verify that its model artifact is currently loaded.</p>
        @else
            <p class="notice warning"><strong>Configuration discrepancy:</strong> the confirmed selection above is detailed Random Forest, but the existing application mode does not enable that assessment here. The configured mode is unchanged.</p>
        @endif
        @if (! $boundedResults)
            <p class="notice warning"><strong>Final-model evidence unavailable:</strong> the saved bounded-validation results did not pass the existing availability/integrity checks. No final-model scores are substituted from the earlier research experiments.</p>
        @endif
    </section>

    <section class="cdc-panel" data-evaluation-section aria-labelledby="cdc-dataset-heading">
        <div class="cdc-section-heading">
            <div>
                <p class="eyebrow">03 · Dataset and target</p>
                <h2 id="cdc-dataset-heading" tabindex="-1">Original feature-count experiment: dataset overview</h2>
            </div>
            @if ($datasetLoaded)
                <span class="cdc-status cdc-status-loaded">Dataset loaded</span>
            @else
                <span class="cdc-status cdc-status-missing">Dataset not loaded</span>
            @endif
        </div>
        <p>The prepared feature-count dataset and the matched lifestyle cohort are different selections from US BRFSS. The lifestyle cohort is reconstructed separately from the source survey; it is not a subset of the prepared feature-count CSV. Their absolute metrics are not directly comparable.</p>
        @if ($lifestyleResults)
            <p>Matched lifestyle cohort: <strong>{{ number_format($lifestyleResults['eligible_records']) }}</strong> eligible respondents. Class 0: {{ number_format($lifestyleResults['class_counts'][0]) }}; class 1: {{ number_format($lifestyleResults['class_counts'][1]) }}. The original survey total is not supplied in this page’s data.</p>
        @endif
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

    <section class="cdc-panel " data-evaluation-section aria-labelledby="cdc-inputs-heading">
        <p class="eyebrow">04 · Assessment inputs and feature configurations</p>
        <h2 id="cdc-inputs-heading" tabindex="-1">What detailed lifestyle inputs mean</h2>

        <p>The detailed serving contract uses the inputs below, in this order. The seven shared predictors stay the same between the binary and detailed lifestyle representations.</p>
        <div class="cdc-table-wrap" role="region" tabindex="0" aria-label="Detailed lifestyle input definitions"><table class="cdc-feature-definitions"><thead><tr><th scope="col">Technical identifier</th><th scope="col">Readable input</th><th scope="col">Meaning in the existing implementation</th></tr></thead><tbody>
            <tr><th scope="row"><code>HighBP</code></th><td>Reported high blood pressure</td><td>Reported professional diagnosis; yes/no code.</td></tr>
            <tr><th scope="row"><code>HighChol</code></th><td>Reported high cholesterol</td><td>Reported professional diagnosis; yes/no code.</td></tr>
            <tr><th scope="row"><code>BMI</code></th><td>Body mass index</td><td>Derived from height and weight; the existing serving contract uses a whole-number model code.</td></tr>
            <tr><th scope="row"><code>Smoker</code></th><td>Lifetime cigarette history</td><td>Whether at least 100 cigarettes have been smoked in the respondent’s lifetime.</td></tr>
            <tr><th scope="row"><code>ActivityMinutes</code></th><td>Physical activity</td><td>CDC moderate-equivalent minutes per week; derived from activity type, frequency and duration with the documented age/sex intensity rules.</td></tr>
            <tr><th scope="row"><code>FruitFrequency</code></th><td>Fruit frequency</td><td>Combined daily frequency of 100% fruit juice and fruit excluding juice; not portions or servings.</td></tr>
            <tr><th scope="row"><code>VegetableFrequency</code></th><td>Vegetable frequency</td><td>Combined daily frequency across the four documented vegetable categories; not portions or servings.</td></tr>
            <tr><th scope="row"><code>GenHlth</code></th><td>General health</td><td>The existing five-category self-reported general-health code.</td></tr>
            <tr><th scope="row"><code>Sex</code></th><td>Survey sex category</td><td>The existing survey category encoding; used as a model input.</td></tr>
            <tr><th scope="row"><code>Age</code></th><td>Age category</td><td>Derived from age in years into the existing survey age band.</td></tr>
        </tbody></table></div>
        <details class="evaluation-details" data-evaluation-subsection><summary>Binary versus detailed: actual feature definitions</summary>
            <p>Binary lifestyle uses <code>PhysActivity</code> (any non-work activity), <code>Fruits</code> (fruit at least daily) and <code>Veggies</code> (vegetables at least daily). Detailed lifestyle replaces those inputs with <code>ActivityMinutes</code>, <code>FruitFrequency</code> and <code>VegetableFrequency</code>.</p>
            <p>Both use the same binary prediction target: reported diabetes versus other included statuses. “Binary lifestyle” describes the feature representation. Activity minutes are not simply a continuous version of the any-activity flag: the CDC derivation includes intensity and short/excluded activity rules.</p>
            <p>The encoder derives the three lifestyle inputs from reviewed questionnaire answers. The fitted pipeline applies the existing fixed log1p transformation; no transformation is added by this page.</p>
        </details>
    </section>

    <section class="cdc-panel " data-evaluation-section aria-labelledby="cdc-setup-heading">
        <p class="eyebrow">05 · Training and evaluation setup</p>
        <h2 id="cdc-setup-heading" tabindex="-1">Keep each evaluation stage separate</h2>

        <p>Training fits the model; validation selects its operating threshold; test data describe the fitted model after that selection. The original feature-count and matched lifestyle experiments have different cohorts and partitions.</p>
        @if ($results)
            <details class="evaluation-details" data-evaluation-subsection open><summary>Original feature-count experiment: saved methodology and partitions</summary>
                <p>{{ $results['experiment']['split_method'] }}</p>
                <p>{{ $results['experiment']['preprocessing'] }}</p>
                <p>{{ $results['experiment']['class_imbalance'] }}</p>
                <p>{{ $results['experiment']['model_selection'] }}</p>
                <div class="cdc-table-wrap" role="region" tabindex="0" aria-label="Original experiment partition counts"><table><thead><tr><th scope="col">Partition</th><th scope="col">Rows</th></tr></thead><tbody>@foreach ($results['experiment']['partitions'] as $partition => $details)<tr><th scope="row">{{ ucfirst($partition) }}</th><td>{{ number_format($details['rows']) }}</td></tr>@endforeach</tbody></table></div>
            </details>
        @endif
        @if ($lifestyleResults)
            <details class="evaluation-details" data-evaluation-subsection><summary>Matched lifestyle experiment: saved methodology</summary>
                <p>{{ $lifestyleResults['split_method'] }}</p>
                <p>{{ $lifestyleResults['models']['random_forest_detailed']['preprocessing'] }}</p>
                <p>{{ $lifestyleResults['models']['random_forest_detailed']['threshold_selection'] }}</p>
                <p>Original class weighting is retained: balanced for LR and balanced_subsample for RF. The common test respondents support paired representation comparisons within this experiment, not comparisons against the other cohort.</p>
            </details>
        @endif
        <p>The frozen prototype uses a separate bounded-validation procedure. Its evidence and availability are reported in <a href="#cdc-selection-heading">section 10</a>; its operating point must not be confused with the original lifestyle research threshold.</p>
    </section>

    <section class="cdc-panel" data-evaluation-section aria-labelledby="cdc-comparison-heading">
        <p class="eyebrow">06 · Model performance comparison</p>
        <h2 id="cdc-comparison-heading" tabindex="-1">Model comparison</h2><h3>Original feature-count experiment</h3>
        <p>Fractional metrics use a 0–1 scale; they are not percentages. Higher is better for accuracy, precision, recall, specificity, F1, ROC-AUC and average precision. Lower is better for Brier score and log loss; log loss has no fixed upper bound. The tables retain their original precision.</p>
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
                <div class="cdc-chart-viewport" role="region" tabindex="0" aria-label="Scrollable chart; exact values are in the accompanying table"><canvas id="cdc-comparison-chart" width="900" height="390" role="img" aria-label="Grouped bar chart comparing F1, sensitivity, ROC-AUC, and PR-AUC for the four CDC experiments. The table below provides exact values.">
                    Interactive chart unavailable; use the model comparison table above.
                </canvas></div>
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
        @include('admin.partials.lifestyle-evaluation', ['lifestyle' => $lifestyleResults])
    </section>

    <section class="cdc-panel" data-evaluation-section aria-labelledby="cdc-performance-heading">
        <p class="eyebrow">07 · Confusion matrices and prediction errors</p>
        <h2 id="cdc-performance-heading" tabindex="-1">Performance analysis</h2>
        <p>This inspector shows the original feature-count research fits. Choosing a research model changes only these displayed results, never the model used for user assessment. The same choice applies to the ROC, precision–recall and calibration plots in sections 08 and 09.</p>
        <p>Rows are actual survey status; columns are predicted status. A false negative is reported diabetes (class 1) predicted as class 0. A false positive is a class 0 respondent predicted as class 1. These are classification errors against survey labels, not confirmed missed diagnoses or clinical false alarms.</p>
        <p>The four lifestyle confusion matrices remain alongside their corresponding reliability diagrams in <a href="#cdc-calibration-heading">section 09</a>.</p>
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

            <h3>Descriptive subgroup results</h3>
            <p class="muted">Test-set summaries by recorded sex code and broad age category are descriptive only. They do not establish fairness or clinical validity.</p>
            <div class="cdc-table-wrap" role="region" tabindex="0" aria-label="Scrollable test subgroup metrics">
                <table class="cdc-subgroup-table" id="cdc-subgroup-rows">
                    <thead><tr><th scope="col">Group</th><th scope="col">Test observations</th><th scope="col">Sensitivity</th><th scope="col">Specificity</th><th scope="col">F1-score</th></tr></thead>
                    <tbody></tbody>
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

    </section>

    <section class="cdc-panel " data-evaluation-section aria-labelledby="cdc-discrimination-heading">
        <p class="eyebrow">08 · Discrimination and threshold performance</p>
        <h2 id="cdc-discrimination-heading" tabindex="-1">How the scores distinguish the classes</h2>

        <p>The original research-model inspector in section 07 controls these two plots. The ROC curve shows recall against false-positive rate as the threshold changes. The precision–recall curve shows how many positive predictions are correct at different levels of recall.</p>
        <p>These curves use the existing saved coordinates. ROC-AUC and average precision describe ranking; neither proves that a particular threshold is useful or clinically suitable.</p>
        @if ($results && $firstModel)
            <div class="cdc-chart-grid">                <figure class="cdc-chart-card">
                    <figcaption><strong>ROC curve</strong><span>Shows sensitivity against false-positive rate as the threshold varies.</span></figcaption>
                    <div class="cdc-chart-viewport" role="region" tabindex="0" aria-label="Scrollable chart; exact values are in the accompanying table"><canvas id="cdc-roc-chart" width="720" height="360" role="img" aria-label="Selected model ROC curve. The associated table lists representative false-positive and true-positive rates.">
                        Interactive chart unavailable; use the ROC-AUC metric and accessible point table.
                    </canvas></div>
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
                    <div class="cdc-chart-viewport" role="region" tabindex="0" aria-label="Scrollable chart; exact values are in the accompanying table"><canvas id="cdc-pr-chart" width="720" height="360" role="img" aria-label="Selected model precision-recall curve. The associated table lists representative recall and precision values.">
                        Interactive chart unavailable; use the PR-AUC metric and accessible point table.
                    </canvas></div>
                    <div class="cdc-table-wrap">
                        <table class="cdc-point-table" id="cdc-pr-points">
                            <caption>Representative precision–recall curve points</caption>
                            <thead><tr><th scope="col">Recall</th><th scope="col">Precision</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </figure></div>
        @else
            <p>Original experiment curves are unavailable because the saved research results are unavailable.</p>
        @endif
    </section>

    <section class="cdc-panel " data-evaluation-section aria-labelledby="cdc-calibration-heading">
        <p class="eyebrow">09 · Calibration and reliability of predicted scores</p>
        <h2 id="cdc-calibration-heading" tabindex="-1">Compare model scores with observed outcomes</h2>

        <p>The horizontal axis is the mean model score within a saved bin. The vertical axis is the fraction of respondents in that bin with reported diabetes (class 1). The diagonal represents equal mean score and observed fraction.</p>
        <p>A point below the diagonal has a lower observed positive fraction than its mean score; a point above has a higher observed fraction. Bin counts show how many respondents support each point. All existing bin values and counts remain available in the tables.</p>
        <p>Discrimination asks how well scores rank the classes. Calibration asks how closely those scores agree with observed fractions. These class-weighted scores were not post-hoc calibrated and are not clinically validated individual probabilities.</p>
        @if ($results && $firstModel)
            <h3>Original feature-count experiment — inspected model</h3>
            <p>The horizontal axis retains its original label, “Mean predicted probability”. Read this as the model’s output score; the label does not establish clinical probability validity.</p>
                            <figure class="cdc-chart-card">
                    <figcaption><strong>Calibration</strong><span>Compares predicted probabilities with observed positive fractions; closer to the diagonal is better calibrated.</span></figcaption>
                    <div class="cdc-chart-viewport" role="region" tabindex="0" aria-label="Scrollable chart; exact values are in the accompanying table"><canvas id="cdc-calibration-chart" width="720" height="360" role="img" aria-label="Selected model calibration chart. The associated table includes predicted probability, observed positive fraction, and bin count.">
                        Interactive chart unavailable; use the Brier score and accessible calibration table.
                    </canvas></div>
                    <div class="cdc-table-wrap">
                        <table class="cdc-point-table" id="cdc-calibration-points">
                            <caption>Test-set calibration bins</caption>
                            <thead><tr><th scope="col">Mean predicted probability</th><th scope="col">Observed positive fraction</th><th scope="col">Observations</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </figure>
        @else
            <p>Original experiment calibration evidence is unavailable.</p>
        @endif
        @include('admin.partials.lifestyle-calibration', ['lifestyle' => $lifestyleResults])
    </section>

    <section class="cdc-panel " data-evaluation-section aria-labelledby="cdc-selection-heading">
        <p class="eyebrow">10 · Final model selection and trade-offs</p>
        <h2 id="cdc-selection-heading" tabindex="-1">Confirmed selection, with its evidence limits</h2>

        <p>The confirmed assessment choice is Random Forest — detailed. This is a project selection, not a new ranking made by this page or a claim that it wins every metric.</p>
        <p>The matched lifestyle research comparison in section 06 reports its own F1-selected thresholds. Its paired differences, uncertainty intervals and lower detailed-RF sensitivity warning remain visible. Those historical results must not be presented as the final prototype’s operating-point results.</p>
        <p>The documented frozen-prototype procedure constrains validation precision and recall relative to the LR reference. The saved bounded evidence below is the relevant source for that procedure; if unavailable, this page cannot substantiate the final model’s numerical trade-offs.</p>
        @include('admin.partials.cdc-bounded-validation', ['bounded' => $boundedResults])
    </section>

    <section class="cdc-panel " data-evaluation-section aria-labelledby="cdc-integration-heading">
        <p class="eyebrow">11 · Assessment integration</p>
        <h2 id="cdc-integration-heading" tabindex="-1">From reviewed inputs to a displayed classification</h2>

        <p>The existing assessment separates input validation, derivation, review and prediction. This page explains that flow without sending inputs or changing the selected model.</p>
        <ol class="cdc-integration-steps">
            <li><strong>Validate answers.</strong><span>Known, supported questionnaire answers are checked. Unknown answers are not replaced with “No” or zero.</span></li>
            <li><strong>Derive and review inputs.</strong><span>The existing encoder produces the ordered lifestyle features and an encoding identity; the user reviews the answers.</span></li>
            <li><strong>Run the fixed RF pipeline.</strong><span>After confirmation, the service checks the reviewed encoding and expected model identity, then applies the fitted pipeline and frozen threshold.</span></li>
            <li><strong>Check and display the result.</strong><span>The application verifies the returned identity, features, score, threshold and class before saving and displaying the classification with its limitations.</span></li>
        </ol>
        <details class="evaluation-details" data-evaluation-subsection><summary>Technical details: integration boundaries and failure behaviour</summary><p>The existing detailed flow uses <code>cdc_lifestyle_v1</code>, model family <code>cdc_random_forest</code> and feature configuration <code>detailed_lifestyle_10</code>. Incompatible encoding or model responses fail closed; the flow does not silently substitute the original LR. The score is an <code>uncalibrated_classification_score</code>, not a clinical risk band.</p></details>
    </section>

    <section class="cdc-panel" data-evaluation-section aria-labelledby="cdc-limitations-heading">
        <p class="eyebrow">12 · Limitations and interpretation</p>
        <h2 id="cdc-limitations-heading" tabindex="-1">Model limitations and conclusion</h2>
        <p>The research conclusions below refer to their original experiments. They do not reverse the user-confirmed local prototype selection, and that selection does not establish production or clinical suitability.</p>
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

    <section class="cdc-panel " data-evaluation-section aria-labelledby="cdc-glossary-heading">
        <p class="eyebrow">13 · Metric glossary and technical details</p>
        <h2 id="cdc-glossary-heading" tabindex="-1">Read the results in context</h2>

        <p>Positive-class measures refer to reported diabetes (class 1). Class 0 includes the other documented statuses. Scores, percentages and respondent counts retain their distinct units.</p>
                <div class="cdc-explainer-grid">
            <article><h3>Sensitivity / recall</h3><p>Of observations with target class 1, the proportion correctly classified as class 1.</p></article>
            <article><h3>Specificity</h3><p>Of observations with target class 0, the proportion correctly classified as class 0.</p></article>
            <article><h3>F1-score</h3><p>The harmonic mean of positive-class precision and sensitivity; it balances these two measures, but does not show all error costs.</p></article>
            <article><h3>ROC-AUC</h3><p>How well model scores rank a randomly selected class 1 above class 0 across thresholds. It is not a calibration measure and can look favorable with an imbalanced target.</p></article>
        </div>
        <details class="evaluation-details" data-evaluation-subsection><summary>Technical definitions: confusion-matrix metrics</summary><p>TP and TN are correct positive and negative classifications; FP and FN are errors against the survey target.</p><dl class="evaluation-definitions">
            <div><dt>Accuracy</dt><dd>Proportion classified correctly: <code>(TP + TN) / (TP + TN + FP + FN)</code>.</dd></div>
            <div><dt>Precision</dt><dd>Proportion of positive predictions that have actual class 1: <code>TP / (TP + FP)</code>.</dd></div>
            <div><dt>Recall / sensitivity</dt><dd>Proportion of actual class 1 correctly found: <code>TP / (TP + FN)</code>.</dd></div>
            <div><dt>Specificity</dt><dd>Proportion of actual class 0 correctly found: <code>TN / (TN + FP)</code>.</dd></div>
            <div><dt>F1</dt><dd>Harmonic mean of precision and recall: <code>2TP / (2TP + FP + FN)</code>. It does not count true negatives.</dd></div>
        </dl></details>
        <details class="evaluation-details" data-evaluation-subsection><summary>Technical definitions: ranking and score reliability</summary><dl class="evaluation-definitions">
            <div><dt>ROC-AUC</dt><dd>Area under true-positive rate versus false-positive rate as the threshold varies; a ranking measure, not calibration.</dd></div>
            <div><dt>Average precision / PR-AUC</dt><dd>The saved PR-AUC measure is average precision: recall increments weight the precision at successive thresholds, <code>Σ (Rₙ − Rₙ₋₁) Pₙ</code>. Read it alongside class imbalance.</dd></div>
            <div><dt>Brier score</dt><dd>Mean squared difference between the score and the binary target: <code>mean((score − target)²)</code>. Lower is better, but this combines aspects of discrimination and calibration.</dd></div>
            <div><dt>Log loss</dt><dd>Penalty for scores assigned to the observed class: <code>−mean(y log(p) + (1 − y) log(1 − p))</code>, using the evaluation library’s numerical safeguards. Lower is better; it is not restricted to 0–1.</dd></div>
        </dl></details>
    </section>

    <section class="cdc-panel " data-evaluation-section aria-labelledby="cdc-provenance-heading">
        <p class="eyebrow">14 · Sources and evaluation provenance</p>
        <h2 id="cdc-provenance-heading" tabindex="-1">Trace the saved evidence</h2>

        <p>Source links, dataset fingerprints and licence qualifications remain in section 03. The following metadata is read from the saved evaluations already supplied to this page; no dates or versions are inferred.</p>
        @if ($results)
            <details class="evaluation-details" data-evaluation-subsection><summary>Original feature-count evaluation metadata</summary><dl class="cdc-facts"><div><dt>Saved model version</dt><dd><code>{{ $results['experiment']['model_version'] }}</code></dd></div><div><dt>Recorded training time (UTC)</dt><dd>{{ $results['experiment']['trained_at_utc'] }}</dd></div><div><dt>Dataset identity</dt><dd><code>{{ $results['dataset']['identifier'] }}</code></dd></div></dl></details>
        @endif
        @if ($lifestyleResults)
            <details class="evaluation-details" data-evaluation-subsection><summary>Matched lifestyle evaluation metadata and evidence fingerprints</summary><dl class="cdc-facts"><div><dt>Saved version</dt><dd><code>{{ $lifestyleResults['version'] }}</code></dd></div><div><dt>Created at (UTC)</dt><dd>{{ $lifestyleResults['created_at_utc'] }}</dd></div><div><dt>Cohort fingerprint</dt><dd><code>{{ $lifestyleResults['cohort_sha256'] }}</code></dd></div><div><dt>Reconstruction audit</dt><dd><code>{{ $lifestyleResults['reconstruction_audit_sha256'] }}</code></dd></div><div><dt>Split manifest</dt><dd><code>{{ $lifestyleResults['split_manifest_sha256'] }}</code></dd></div><div><dt>Held-out predictions</dt><dd><code>{{ $lifestyleResults['heldout_predictions_sha256'] }}</code></dd></div></dl></details>
        @endif
        <p class="evaluation-caption">The serving-contract and input explanations follow the existing detailed lifestyle assessment implementation and its project integration documentation. This page does not run a live inference or artifact-health check.</p>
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
</div>
@endsection
