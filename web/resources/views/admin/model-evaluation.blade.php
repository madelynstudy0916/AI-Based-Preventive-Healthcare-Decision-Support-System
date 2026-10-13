<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Model evaluation | {{ config('app.name', 'Laravel') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2f7f4; color: #18332d; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
        main { width: min(100% - 32px, 1180px); margin: 0 auto; padding: 34px 0 64px; }
        nav, header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; }
        nav { margin-bottom: 36px; }
        a { color: #18704f; font-weight: 700; text-decoration: none; }
        h1 { margin: 8px 0; font-size: clamp(2rem, 5vw, 2.8rem); letter-spacing: -.04em; }
        h2 { margin: 0 0 14px; font-size: 1.25rem; }
        p { line-height: 1.55; }
        .eyebrow, .muted { color: #62766e; }
        .eyebrow { color: #28745d; font-size: .76rem; font-weight: 800; letter-spacing: .13em; text-transform: uppercase; }
        section, .notice { margin-top: 20px; padding: 22px; border: 1px solid #dce9e2; border-radius: 14px; background: #fff; }
        .notice { border-color: #e8d8a8; background: #fffaf0; color: #604e21; }
        .conclusion { border-color: #b42318; background: #fef3f2; color: #7a271a; }
        .summary { border-color: #b8d8c9; background: #f7fbf8; }
        .summary li, .explanation-list li { margin: 9px 0; line-height: 1.55; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th, td { padding: 12px 10px; border-bottom: 1px solid #e7eee9; white-space: nowrap; }
        th { color: #52685e; font-size: .86rem; }
        .leader { display: inline-block; margin-top: 5px; padding: 3px 7px; border-radius: 99px; background: #e4f3e9; color: #285d49; font-size: .74rem; font-weight: 800; }
        .reference { display: inline-block; margin-top: 5px; color: #62766e; font-size: .74rem; font-weight: 700; }
        .matrix-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 14px; }
        .matrix-card { padding: 16px; border: 1px solid #e7eee9; border-radius: 10px; }
        .matrix-card h3 { margin: 0 0 10px; font-size: 1rem; }
        .matrix-card table { text-align: center; }
        .matrix-card th, .matrix-card td { padding: 8px; }
        .method-list { padding-left: 20px; line-height: 1.7; }
        code { white-space: normal; overflow-wrap: anywhere; }
        @media (max-width: 600px) { main { padding-top: 24px; } section { padding: 17px; } }
    </style>
</head>
<body>
<main>
    <nav aria-label="Admin navigation">
        <div>
            <a href="{{ route('admin.dashboard') }}">Admin dashboard</a>
            <span aria-hidden="true"> · </span>
            <a href="{{ route('admin.articles.index') }}">Manage education articles</a>
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">Sign out</button>
        </form>
    </nav>
    <header>
        <div>
            <div class="eyebrow">Administrator tools</div>
            <h1>Model evaluation</h1>
            <p class="muted">Read-only comparison of the saved cross-validation results.</p>
        </div>
    </header>

    @if ($results === null)
        <section class="notice" role="status">
            <h2>Evaluation results unavailable</h2>
            <p>The model comparison results file is missing, unreadable, or invalid. No example results are displayed.</p>
        </section>
    @else
        <div class="notice" role="note">
            <strong>Prototype evaluation only.</strong>
            These are cross-validation results on this dataset, not clinical validation or proof of general performance.
            This experiment does not establish statistical significance or performance on an independent external dataset.
        </div>

        @php
            $logisticAccuracy = $results['models']['logistic_regression']['metrics_across_folds']['accuracy'];
            $ensembleAccuracy = $results['models']['majority_vote_ensemble']['metrics_across_folds']['accuracy'];
            $logisticF1 = $results['models']['logistic_regression']['metrics_across_folds']['f1'];
            $ensembleF1 = $results['models']['majority_vote_ensemble']['metrics_across_folds']['f1'];
            $accuracyLeader = $leaders['accuracy'][0];
            $accuracyLeaderValues = $results['models'][$accuracyLeader]['metrics_across_folds']['accuracy'];
            $sensitivityLeader = $leaders['sensitivity_recall'][0];
            $f1MeanDifference = abs((float) $ensembleF1['mean'] - (float) $logisticF1['mean']);
        @endphp
        <section class="summary" aria-labelledby="summary-heading">
            <h2 id="summary-heading">Results summary</h2>
            <p><strong>Primary selection criterion:</strong> mean accuracy across the five cross-validation folds. {{ $modelLabels[$accuracyLeader] }} has the highest mean accuracy in this experiment ({{ number_format((float) $accuracyLeaderValues['mean'], 3) }} &plusmn; {{ number_format((float) $accuracyLeaderValues['std'], 3) }}); this does not make it a universally best model.</p>
            <ul>
                <li>The majority-vote ensemble's mean accuracy is {{ number_format((float) $ensembleAccuracy['mean'], 3) }} &plusmn; {{ number_format((float) $ensembleAccuracy['std'], 3) }}; it did not beat Logistic Regression on accuracy.</li>
                <li>Ensemble F1 is {{ number_format((float) $ensembleF1['mean'], 3) }} &plusmn; {{ number_format((float) $ensembleF1['std'], 3) }}, versus Logistic Regression at {{ number_format((float) $logisticF1['mean'], 3) }} &plusmn; {{ number_format((float) $logisticF1['std'], 3) }} (displayed mean difference: {{ number_format($f1MeanDifference, 3) }}). This is a very small observed difference, not proof that the ensemble is superior.</li>
                <li>{{ $modelLabels[$sensitivityLeader] }} has the highest mean sensitivity among the candidate models.</li>
                <li>The majority-class baseline is a reference only, not a candidate winner. Its 1.000 specificity occurs alongside 0.000 sensitivity because it predicts no positive cases.</li>
            </ul>
        </section>

        <section aria-labelledby="comparison-heading">
            <h2 id="comparison-heading">Cross-validation metric comparison</h2>
            <p class="muted">Values show mean &plusmn; sample standard deviation across folds. Higher is generally better for a given metric, but each metric captures a different aspect of performance. Leaders are candidate-model comparisons for that metric only; they are not combined into one winner. The majority-class baseline is shown for reference and is excluded from candidate leaders.</p>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th scope="col">Model</th>
                        @foreach ($metricLabels as $metric => $label)
                            <th scope="col">{{ $label }}<br><span class="muted">mean &plusmn; SD</span></th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($modelLabels as $model => $modelLabel)
                        <tr>
                            <th scope="row">
                                {{ $modelLabel }}
                                @if ($model === 'majority_class_baseline')
                                    <br><span class="reference">Reference baseline only</span>
                                @endif
                            </th>
                            @foreach ($metricLabels as $metric => $label)
                                @php($metricValues = $results['models'][$model]['metrics_across_folds'][$metric])
                                <td>
                                    {{ number_format((float) $metricValues['mean'], 3) }} &plusmn; {{ number_format((float) $metricValues['std'], 3) }}
                                    @if (in_array($model, $leaders[$metric], true))
                                        <br><span class="leader">Metric leader</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section aria-labelledby="confusion-heading">
            <h2 id="confusion-heading">Summed confusion matrices</h2>
            <p class="muted">Each model has its own confusion matrix. Each summed matrix combines that model's held-out predictions across the five cross-validation folds; it is not built by combining the metric leaders from different columns. Order: [[true negatives, false positives], [false negatives, true positives]]. Rows are actual classes and columns are predicted classes; class {{ $results['experiment']['positive_class'] }} is the positive class.</p>
            <div class="matrix-grid">
                @foreach ($modelLabels as $model => $modelLabel)
                    @php($matrix = $results['models'][$model]['summed_confusion_matrix'])
                    <article class="matrix-card">
                        <h3>{{ $modelLabel }}</h3>
                        <table>
                            <caption class="muted">Actual class by predicted class</caption>
                            <thead>
                            <tr><th scope="col">Actual \ Predicted</th><th scope="col">0</th><th scope="col">1</th></tr>
                            </thead>
                            <tbody>
                            <tr><th scope="row">Actual 0</th><td><abbr title="True negatives">TN</abbr>: {{ $matrix[0][0] }}</td><td><abbr title="False positives">FP</abbr>: {{ $matrix[0][1] }}</td></tr>
                            <tr><th scope="row">Actual 1</th><td><abbr title="False negatives">FN</abbr>: {{ $matrix[1][0] }}</td><td><abbr title="True positives">TP</abbr>: {{ $matrix[1][1] }}</td></tr>
                            </tbody>
                        </table>
                    </article>
                @endforeach
            </div>
        </section>

        <section aria-labelledby="metric-guide-heading">
            <h2 id="metric-guide-heading">What the metrics mean and their limitations</h2>
            <p class="muted">A higher value is generally preferable for each metric, but no one metric establishes a universally best model. Each measure has limitations when considered alone.</p>
            <ul class="explanation-list">
                @foreach ($metricLabels as $metric => $label)
                    <li><strong>{{ $label }}:</strong> {{ $metricExplanations[$metric]['meaning'] }} <span class="muted">Limitation: {{ $metricExplanations[$metric]['limitation'] }}</span></li>
                @endforeach
            </ul>
        </section>

        <section aria-labelledby="methodology-heading">
            <h2 id="methodology-heading">Methodology and interpretation</h2>
            <ul class="method-list">
                <li>Dataset: Pima dataset (<code>{{ $results['experiment']['dataset'] }}</code>), {{ number_format($results['experiment']['rows']) }} rows.</li>
                <li>{{ $results['experiment']['cross_validation']['folds'] }}-fold stratified cross-validation with shuffle and random seed {{ $results['experiment']['cross_validation']['random_seed'] }}; the same splits were used for all candidates.</li>
                <li>Preprocessing was fitted fold-locally: {{ $results['experiment']['preprocessing'] }}</li>
                <li>MLP settings were fixed: <code>{{ $results['experiment']['candidate_definitions']['mlp'] }}</code></li>
                <li>No hyperparameter tuning was performed.</li>
                <li>The ensemble combines the three model predictions by majority vote (class 1 when at least two models vote class 1); it does not combine model input features.</li>
                <li>Individual-model ROC-AUC values use predicted class-1 probabilities. Ensemble ROC-AUC uses vote fractions, which are not probabilities.</li>
            </ul>
        </section>

        <div class="notice conclusion" role="note">
            <p>The three-model majority-vote ensemble achieved higher mean accuracy than the MLP alone, but lower mean accuracy than Logistic Regression. Therefore, under the experiment’s primary criterion of mean accuracy, Logistic Regression was the leading candidate. This conclusion applies to the models and evaluation method tested; it does not show that all possible ensembles perform worse.</p>
        </div>
    @endif
</main>
</body>
</html>
