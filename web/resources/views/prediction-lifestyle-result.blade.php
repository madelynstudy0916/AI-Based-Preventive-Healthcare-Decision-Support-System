@extends('layouts.experience')
@section('title', 'Your diabetes assessment')
@section('authenticated-navigation', 'true')
@section('navigation')<x-app-navigation />@endsection
@section('content')
<div class="lifestyle-result">
    <x-page-header eyebrow="Assessments / Saved result" title="Your diabetes assessment" description="Saved {{ \App\Support\DisplayTime::format($prediction->assessment_date) }} MYT · Based on the answers saved with this assessment." />
@if ($latest && $latest->id !== $prediction->id)<p class="lifestyle-latest-link"><a class="button-secondary" href="{{ route('prediction.show', $latest->id) }}">View latest assessment</a></p>@endif

    <section class="lifestyle-outcome {{ $resultData['class'] === 1 ? 'is-class-one' : '' }}" aria-labelledby="result-outcome-heading">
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
            @foreach ($resultData['labels'] as $label)<article class="lifestyle-attention-card"><span class="lifestyle-attention-icon"><x-icon :name="$label['icon']" size="26" /></span><div><h3>{{ $label['title'] }}</h3><strong>{{ $label['value'] }}</strong><details><summary>Why shown</summary><p>{{ $label['detail'] }}</p></details><a href="{{ $label['action'] }}">{{ $label['action_label'] }} →</a></div></article>@endforeach
        </div>@else<p class="lifestyle-neutral-note"><strong>No attention labels were identified from the available answers.</strong> This does not establish that you are free of health concerns.</p>@endif
        <p class="lifestyle-note">Labels are rule-based summaries of recorded answers. Their display order is not a ranking of medical importance or model influence.</p>
    </section>

    <x-recorded-lifestyle-flags :flags="$resultData['flags']" />

    <section class="lifestyle-section" aria-labelledby="glance-heading">
        <h2 id="glance-heading">Your answers at a glance</h2>
        <div class="lifestyle-chart-grid">
            <article class="lifestyle-panel">
                <h3 class="lifestyle-icon-heading"><span class="lifestyle-icon-holder"><x-icon name="scale" size="26" /></span>BMI across saved assessments</h3>
                <x-saved-bmi-chart :records="$chartRecords" />
                <a href="{{ route('health-records.create') }}">Review measurements</a>
            </article>
            <article class="lifestyle-panel lifestyle-food">
                <h3 class="lifestyle-icon-heading"><span class="lifestyle-icon-holder"><x-icon name="apple" size="26" /></span>Fruit and vegetable frequency</h3>
                <p>Times per day · Frequency, not portions</p>
                <x-recorded-value-bars :rows="[['label' => 'Fruit incl. pure juice', 'value' => $resultData['fruit']], ['label' => 'Vegetables', 'value' => $resultData['vegetables']]]" unit="times/day" title="Recorded food frequency" :precision="2" />
                <p>Less-than-daily frequency does not measure dietary adequacy.</p>
            </article>
            <article class="lifestyle-panel">
                <h3 class="lifestyle-icon-heading"><span class="lifestyle-icon-holder"><x-icon name="walking" size="26" /></span>Recorded activity comparison</h3>
                <p>Moderate-equivalent non-work activity. Work and travel activity may not be included.</p>
                @php
                    $activityRows = array_map(fn ($row) => ['label' => $row['selected'] ? 'Selected' : 'Previous', 'value' => $row['activity'], 'date' => $row['date'], 'selected' => $row['selected']], array_slice($chartRecords, -2));
                    $bothKnown = count($activityRows) === 2 && $activityRows[0]['value'] !== null && $activityRows[1]['value'] !== null;
                @endphp
                <x-recorded-value-bars :rows="$activityRows" unit="min/week" title="Recorded activity comparison" :minimum-max="100" />
                @if ($bothKnown && $activityRows[0]['value'] === $activityRows[1]['value'])<p class="lifestyle-recorded-change">No recorded change.</p>
                @elseif (! $previous)<p>A second compatible assessment will enable comparison.</p>
                @elseif (! $bothKnown)<p>Activity change is not available: both saved measurements are required.</p>@endif
            </article>
            <article class="lifestyle-panel">
                <h3 class="lifestyle-icon-heading"><span class="lifestyle-icon-holder"><x-icon name="scale" size="26" /></span>Body measurements</h3>
                <dl class="lifestyle-measurements"><div><dt>Height</dt><dd>{{ $resultData['height'] === null ? 'Not recorded' : number_format($resultData['height'], 0).' cm' }}</dd></div><div><dt>Weight</dt><dd>{{ $resultData['weight'] === null ? 'Not recorded' : number_format($resultData['weight'], 1).' kg' }}</dd></div></dl>
                <p>BMI is calculated from the saved height and weight. Review measurements if a short-interval change is unexpected.</p>
                <a href="{{ route('health-records.create') }}">Review height and weight</a>
            </article>
        </div>
    </section>

    <div class="lifestyle-history-layout">
        <section class="lifestyle-section" aria-labelledby="journey-heading"><h2 id="journey-heading" class="lifestyle-icon-heading"><span class="lifestyle-icon-holder"><x-icon name="calendar" size="26" /></span>Outcome history</h2><p>Saved assessments from your account, shown chronologically.</p>
            <div class="lifestyle-timeline">@foreach ($compatible as $item)<article><time>{{ \App\Support\DisplayTime::format($item->assessment_date) }}</time><h3>{{ $item->predicted_outcome === 1 ? 'Diabetes predicted' : ($item->predicted_outcome === 0 ? 'Diabetes not predicted' : 'Outcome not available') }}</h3><p>{{ $item->modelLabel() }}</p><a href="{{ route('prediction.show', $item->id) }}">View this saved result</a></article>@endforeach</div>
            @php($compatibleIds = collect($compatible)->pluck('id')->all())
            @if ($recent->contains(fn ($item) => ! in_array($item->id, $compatibleIds, true)))<h3>Other historical assessments (not compared)</h3><ul>@foreach ($recent->reject(fn ($item) => in_array($item->id, $compatibleIds, true)) as $item)<li>{{ \App\Support\DisplayTime::format($item->assessment_date) }} · {{ $item->modelLabel() }} — <a href="{{ route('prediction.show', $item->id) }}">View historical result</a></li>@endforeach</ul>@endif
            @if ($previous)<p>A previous compatible detailed assessment is available. <a href="{{ route('prediction.show', $previous->id) }}">view the previous result</a>.</p><details class="lifestyle-disclosure"><summary>What changed?</summary><p>Previous and selected assessment values. Differences describe recorded values only.</p><div class="lifestyle-table-wrap" role="region" aria-label="What changed comparison" tabindex="0"><table class="lifestyle-comparison"><thead><tr><th>Measure</th><th>Previous · {{ \App\Support\DisplayTime::format($previous->assessment_date) }}</th><th>Selected · {{ \App\Support\DisplayTime::format($prediction->assessment_date) }}</th><th>Difference</th></tr></thead><tbody>@foreach ($comparison as $row)<tr><th>{{ $row['label'] }}</th><td>{{ $row['previous'] }}</td><td>{{ $row['current'] }}</td><td>{{ $row['difference'] }}</td></tr>@endforeach</tbody></table></div></details>
            @else<p class="lifestyle-neutral-note">No previous compatible detailed assessment is available. A second compatible assessment will enable comparison.</p>@endif
            <a href="{{ route('dashboard') }}#assessment-history"><span class="lifestyle-icon-holder"><x-icon name="calendar" size="26" /></span> View assessment history</a>
        </section>
        <aside class="lifestyle-next" aria-labelledby="next-step-heading">
            <header class="lifestyle-next-heading">
                <h2 id="next-step-heading">Your next step</h2>
                <p>Explore recommendations based on this assessment or browse health education resources.</p>
            </header>
            <div class="lifestyle-next-actions" aria-label="Personalised recommendations and health education">
                <a class="lifestyle-next-action lifestyle-next-action--primary" href="{{ route('recommendations.index', ['prediction_result' => $prediction->id]) }}"><x-icon name="heart-handshake" size="20" /><span>View Personalised Recommendations</span></a>
                <a class="lifestyle-next-action lifestyle-next-action--secondary" href="{{ route('education.index') }}"><x-icon name="book-open" size="20" /><span>Explore Health Education</span></a>
            </div>
            @if ($resultData['hasMissing'])<a class="lifestyle-next-review-link" href="#original-answers">Review assessment answers</a>@endif
            <nav class="lifestyle-next-navigation" aria-label="Related health account links">
                <a href="{{ route('dashboard') }}#assessment-history"><span class="lifestyle-next-link-icon" aria-hidden="true"><x-icon name="calendar" size="18" /></span>View assessment history</a>
                <a href="{{ route('health-records.index') }}">View health records</a>
                @if ($latestReport)<a href="{{ route('health-reports.pdf', $latestReport->id) }}"><span class="lifestyle-next-link-icon" aria-hidden="true"><x-icon name="document-download" size="18" /></span>Download report</a>@endif
            </nav>
            <p class="lifestyle-health-reminder">Concerned about your health? Speak with a healthcare professional.</p>
        </aside>
    </div>

    <section class="lifestyle-interpretation"><h2>Understand this result</h2><p>The model compares your answers with patterns in a US health survey. It does not tell you whether you have diabetes now or will develop it later.</p></section>
    <details class="lifestyle-disclosure" id="original-answers"><summary>Your original answers <span>Review all saved answers</span></summary>
        @if ($summary !== [])<div class="assessment-review-grid">@foreach ($summary as $section)<article><h3>{{ $section['title'] }}</h3><dl class="assessment-answer-list">@foreach ($section['answers'] as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl></article>@endforeach</div>@else<p>Some original answers are unavailable in this saved record.</p>@endif
    </details>
    <details class="lifestyle-disclosure"><summary>How this assessment works <span>Model details, score, threshold and limitations</span></summary>
        <p>Random Forest detailed lifestyle model. Not a clinical probability. · {{ $prediction->model_version }}. This historical prediction uses the stored class, score and assessment threshold; it is not recalculated when opened.</p>
        <dl class="lifestyle-technical"><div><dt>Experimental classification score</dt><dd>{{ $prediction->model_score === null ? 'Not recorded' : number_format($prediction->model_score, 4) }} (not a personal diabetes probability)</dd></div><div><dt>Saved classification threshold</dt><dd>{{ $prediction->classification_threshold === null ? 'Not recorded' : number_format($prediction->classification_threshold, 6) }}</dd></div><div><dt>Fitted model identity</dt><dd>{{ $prediction->artifact_id ?? 'Not recorded' }}</dd></div><div><dt>Dataset</dt><dd>{{ $prediction->dataset_name ?? 'Not recorded' }} · {{ $prediction->dataset_identifier ?? 'Not recorded' }}</dd></div><div><dt>Target mapping</dt><dd>Class 1 is reported diabetes. Class 0 combines the other included survey statuses, including no diabetes, prediabetes/borderline and pregnancy-only diabetes. Unknown/refused/missing statuses are excluded.</dd></div><div><dt>Saved preprocessing identity</dt><dd>{{ data_get($prediction->input_snapshot, '_provenance.encoder_version', 'Not recorded') }} · {{ data_get($prediction->input_snapshot, '_provenance.encoder_signature', 'Not recorded') }}</dd></div><div><dt>Attention display policy</dt><dd>Malaysian adult BMI reference, threshold 23.0 kg/m² for adults older than 18; display policy applied when this result is opened.</dd></div></dl>
        <p>The score is not adequately calibrated for individual probability interpretation. Research improvement was modest and evaluated on previously inspected records; this model has no clinical validation for Malaysian users. Per-person feature contributions are unavailable.</p>
        <h3>Saved coded inputs</h3><dl class="assessment-answer-list">@foreach ($prediction->feature_snapshot ?? [] as $field => $value)<div><dt>{{ \App\Services\CdcAssessment::FEATURE_LABELS[$field] ?? $field }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
    </details>
</div>
@endsection
