@extends('layouts.experience')
@section('title', 'Your diabetes assessment')
@section('authenticated-navigation', 'true')
@section('navigation')<x-app-navigation :show-assessment-history="false" />@endsection
@section('content')
<div class="lifestyle-result">
    <x-page-header eyebrow="Assessments / Saved result" title="Your diabetes assessment" description="Saved {{ \App\Support\DisplayTime::format($prediction->assessment_date) }} MYT · Based on the answers saved with this assessment." />
@if ($latest && $latest->id !== $prediction->id)<p class="lifestyle-latest-link"><a class="button-secondary" href="{{ route('prediction.show', $latest->id) }}">View latest assessment</a></p>@endif

    <section class="lifestyle-outcome {{ $resultData['class'] === 1 ? 'is-class-one' : '' }}" aria-labelledby="result-outcome-heading" data-guide-target="assessment-result-summary">
        <div><p class="eyebrow">Model prediction</p>
            @if ($resultData['class'] === null)<h2 id="result-outcome-heading">Assessment unavailable</h2><p>We could not display a valid prediction. Please review the assessment or try again.</p>
            @elseif ($resultData['class'] === 1)<h2 id="result-outcome-heading">Diabetes predicted</h2><p>Your answers match patterns in survey reports of diabetes. This does not confirm that you have diabetes.</p>
            @else<h2 id="result-outcome-heading">Diabetes not predicted</h2><p>Your answers were placed in the model's other survey-status group. This group also includes prediabetes and pregnancy-only diabetes. Class 0 cannot rule out diabetes.</p>@endif
            <p class="lifestyle-disclaimer">This is an experimental prediction, not a diagnosis. It cannot confirm or rule out diabetes.</p>
        </div><div class="lifestyle-outcome-mark" aria-hidden="true"><x-icon name="assessment" size="56" /></div>
    </section>

    <section class="lifestyle-section" aria-labelledby="attention-heading">
        <div class="lifestyle-section-heading"><div><h2 id="attention-heading">What needs your attention</h2><p>Based on your saved answers, not an explanation of the AI prediction.</p></div></div>
        @if ($resultData['hasMissing'])<p class="lifestyle-missing" role="status"><strong>Some answers were not recorded.</strong> {{ implode('; ', $resultData['reviewIssues']) }}. <a href="{{ route('health-records.create') }}">Review health records</a></p>@endif
        @if ($resultData['labels'] !== [])<div class="lifestyle-attention-grid">
            @foreach ($resultData['labels'] as $label)
                <article class="lifestyle-attention-card">
                    <span class="lifestyle-attention-icon"><x-icon :name="$label['icon']" size="26" /></span>
                    <div>
                        <h3>{{ $label['title'] }}</h3><strong>{{ $label['value'] }}</strong>
                        <p>{{ $label['detail'] }}</p>
                        <details class="lifestyle-evidence"><summary>Why this is shown<span class="sr-only">: {{ $label['title'] }}</span></summary><div><p>Rule: shown when this health-history answer is Yes. Reference: your saved assessment answer. This self-report does not establish a current clinical measurement, current smoking status or model influence.</p></div></details>
                        <a href="{{ $label['action'] }}">{{ $label['action_label'] }} →</a>
                    </div>
                </article>
            @endforeach
        </div>@else<p class="lifestyle-neutral-note"><strong>No additional health-history items were identified from the available answers.</strong> This does not establish that you are free of health concerns.</p>@endif
        @if (collect($resultData['flags'])->contains('value', 1))
            <p class="lifestyle-review-shortcuts">Review suggested:
                @foreach ($resultData['flags'] as $flag)
                    @if ($flag['value'] === 1)<a href="#review-{{ $flag['key'] }}">{{ $flag['name'] }}</a>@endif
                @endforeach
            </p>
        @endif
    </section>

    <x-recorded-lifestyle-flags :flags="$resultData['flags']" />

    <div class="lifestyle-history-layout">
        <section class="lifestyle-section lifestyle-panel" aria-labelledby="changes-heading">
            <h2 id="changes-heading">What changed?</h2>
            @if ($previous)
                <p>Compared with your nearest earlier compatible assessment. Both use the same model, fitted artifact, dataset, feature definitions, units, encoder, recall period, calibration and classification threshold.</p>
                <p>Differences describe saved answers and outcomes. They do not show that an input caused a prediction change or that your health improved or worsened.</p>
                <div class="lifestyle-table-wrap" role="region" aria-label="What changed comparison" tabindex="0">
                    <table class="lifestyle-comparison">
                        <caption>Saved assessment comparison · dates shown in MYT</caption>
                        <thead><tr><th scope="col">Measure</th><th scope="col">Previous · {{ \App\Support\DisplayTime::format($previous->assessment_date) }}</th><th scope="col">Selected · {{ \App\Support\DisplayTime::format($prediction->assessment_date) }}</th><th scope="col">Difference</th></tr></thead>
                        <tbody>@foreach ($comparison as $row)<tr><th scope="row">{{ $row['label'] }}</th><td>{{ $row['previous'] }}</td><td>{{ $row['current'] }}</td><td>{{ $row['difference'] }}</td></tr>@endforeach</tbody>
                    </table>
                </div>
            @else
                <p class="lifestyle-neutral-note">No previous compatible detailed assessment is available. This may be your first assessment, or earlier records may use a different model or lack the metadata needed for comparison. A second compatible assessment will enable comparison.</p>
            @endif
            <a href="{{ route('dashboard') }}#assessment-history"><x-icon name="calendar" size="20" /> View assessment history</a>
        </section>
        <aside class="lifestyle-next" aria-labelledby="next-step-heading">
            <header class="lifestyle-next-heading">
                <h2 id="next-step-heading">Your next step</h2>
                <p>Explore recommendations based on this assessment or browse health education resources.</p>
            </header>
            <div class="lifestyle-next-actions" aria-label="Personalised recommendations and health education">
                <a class="lifestyle-next-action lifestyle-next-action--primary" href="{{ route('recommendations.index', ['prediction_result' => $prediction->id]) }}" data-guide-target="assessment-recommendations"><x-icon name="heart-handshake" size="20" /><span>View Personalised Recommendations</span></a>
                <a class="lifestyle-next-action lifestyle-next-action--secondary" href="{{ route('education.index') }}"><x-icon name="book-open" size="20" /><span>Explore Health Education</span></a>
            </div>
            @if ($resultData['hasMissing'])<a class="lifestyle-next-review-link" href="#original-answers">Review assessment answers</a>@endif
            <nav class="lifestyle-next-navigation" aria-label="Related health account links">
                <a href="{{ route('health-records.index') }}">View health records</a>
                @if ($latestReport)<a href="{{ route('health-reports.pdf', $latestReport->id) }}"><span class="lifestyle-next-link-icon" aria-hidden="true"><x-icon name="document-download" size="18" /></span>Download report</a>@endif
            </nav>
            <p class="lifestyle-health-reminder">Concerned about your health? Speak with a healthcare professional.</p>
        </aside>
    </div>

    <section class="lifestyle-interpretation" data-guide-target="assessment-explanation"><h2>Understand this result</h2><p>The model compares your answers with patterns in a US health survey. It does not tell you whether you have diabetes now or will develop it later.</p></section>
    <details class="lifestyle-disclosure" id="original-answers"><summary>Your original answers <span>Review all saved answers</span></summary>
        @if ($summary !== [])<div class="assessment-review-grid">@foreach ($summary as $section)<article><h3>{{ $section['title'] }}</h3><dl class="assessment-answer-list">@foreach ($section['answers'] as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl></article>@endforeach</div>@else<p>Some original answers are unavailable in this saved record.</p>@endif
    </details>
    <details class="lifestyle-disclosure"><summary>How this assessment works <span>Model details, score, threshold and limitations</span></summary>
        <p>{{ $prediction->modelLabel() }}. Not a clinical probability. · {{ $prediction->model_version }}. This historical prediction uses the stored class, score and assessment threshold; it is not recalculated when opened.</p>
        <dl class="lifestyle-technical"><div><dt>Experimental classification score</dt><dd>{{ $prediction->model_score === null ? 'Not recorded' : number_format($prediction->model_score, 4) }} (not a personal diabetes probability)</dd></div><div><dt>Saved classification threshold</dt><dd>{{ $prediction->classification_threshold === null ? 'Not recorded' : number_format($prediction->classification_threshold, 6) }}</dd></div><div><dt>Fitted model identity</dt><dd>{{ $prediction->artifact_id ?? 'Not recorded' }}</dd></div><div><dt>Dataset</dt><dd>{{ $prediction->dataset_name ?? 'Not recorded' }} · {{ $prediction->dataset_identifier ?? 'Not recorded' }}</dd></div><div><dt>Target mapping</dt><dd>Class 1 is reported diabetes. Class 0 combines the other included survey statuses, including no diabetes, prediabetes/borderline and pregnancy-only diabetes. Unknown/refused/missing statuses are excluded.</dd></div><div><dt>Saved preprocessing identity</dt><dd>{{ data_get($prediction->input_snapshot, '_provenance.encoder_version', 'Not recorded') }} · {{ data_get($prediction->input_snapshot, '_provenance.encoder_signature', 'Not recorded') }}</dd></div><div><dt>Attention display policy</dt><dd>Malaysian adult BMI reference, threshold 23.0 kg/m² for adults older than 18; display policy applied when this result is opened.</dd></div></dl>
        <p>The score is not adequately calibrated for individual probability interpretation. Research improvement was modest and evaluated on previously inspected records; this model has no clinical validation for Malaysian users. Per-person feature contributions are unavailable.</p>
        <h3>Saved coded inputs</h3><dl class="assessment-answer-list">@foreach ($prediction->feature_snapshot ?? [] as $field => $value)<div><dt>{{ \App\Services\CdcAssessment::FEATURE_LABELS[$field] ?? $field }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
    </details>
</div>
@endsection
