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
        </div><div class="lifestyle-outcome-mark" aria-hidden="true">{{ $resultData['class'] === 1 ? '!' : 'i' }}</div>
    </section>

    <section class="lifestyle-section" aria-labelledby="attention-heading">
        <div class="lifestyle-section-heading"><div><h2 id="attention-heading">What needs your attention</h2><p>Based on your saved answers, not an explanation of the AI prediction.</p></div></div>
        @if ($resultData['hasMissing'])<p class="lifestyle-missing" role="status"><strong>Some answers were not recorded.</strong> {{ implode('; ', $resultData['reviewIssues']) }}. <a href="{{ route('health-records.create') }}">Review health records</a></p>@endif
        @if ($resultData['labels'] !== [])<div class="lifestyle-attention-grid">
            @foreach ($resultData['labels'] as $label)<article class="lifestyle-attention-card"><span class="lifestyle-attention-icon" aria-hidden="true">i</span><div><h3>{{ $label['title'] }}</h3><strong>{{ $label['value'] }}</strong><details><summary>Why shown</summary><p>{{ $label['detail'] }}</p></details><a href="{{ $label['action'] }}">{{ $label['action_label'] }} →</a></div></article>@endforeach
        </div>@else<p class="lifestyle-neutral-note"><strong>No attention labels were identified from the available answers.</strong> This does not establish that you are free of health concerns.</p>@endif
        <p class="lifestyle-note">Labels are rule-based summaries of recorded answers. Their display order is not a ranking of medical importance or model influence.</p>
    </section>

    <section class="lifestyle-section" aria-labelledby="glance-heading"><h2 id="glance-heading">Your answers at a glance</h2>
        <div class="lifestyle-glance-grid">
            <article class="lifestyle-panel"><p class="eyebrow">Activity</p><h3>{{ $resultData['activity'] === null ? 'Not recorded' : number_format($resultData['activity'], 0).' min/week' }}</h3><p>Moderate-equivalent non-work activity saved in this assessment.</p><a href="{{ route('health-records.create') }}">Review health records</a></article>
            <article class="lifestyle-panel lifestyle-food"><h3>Fruit and vegetable frequency</h3><p>Times per day · Frequency, not portions</p>
                @foreach ([['Fruit incl. pure juice', $resultData['fruit']], ['Vegetables', $resultData['vegetables']]] as [$name, $value])<div class="lifestyle-bar-row"><span>{{ $name }}</span><div class="lifestyle-track" aria-hidden="true"><span style="width: {{ $value === null ? 0 : ($value == 0 ? 0 : max(2, min(100, $value / max(0.1, $resultData['fruit'] ?? 0, $resultData['vegetables'] ?? 0.1) * 100))) }}%"></span></div><strong>{{ $value === null ? 'Not recorded' : number_format($value, 2) }}</strong></div>@endforeach
                @php($chartMax = max(0.1, $resultData['fruit'] ?? 0, $resultData['vegetables'] ?? 0))
                <p class="lifestyle-axis"><span>0</span><span>{{ number_format($chartMax, 2) }} times/day · shared scale</span></p>
                <table class="lifestyle-data-table"><caption>Recorded frequencies</caption><tbody><tr><th>Fruit, including pure juice</th><td>{{ $resultData['fruit'] === null ? 'Not recorded' : number_format($resultData['fruit'], 2).' times/day' }}</td></tr><tr><th>Vegetables</th><td>{{ $resultData['vegetables'] === null ? 'Not recorded' : number_format($resultData['vegetables'], 2).' times/day' }}</td></tr></tbody></table>
            </article>
            <article class="lifestyle-panel"><p class="eyebrow">Body measurements</p><dl class="lifestyle-measurements"><div><dt>Height</dt><dd>{{ $resultData['height'] === null ? 'Not recorded' : number_format($resultData['height'], 0).' cm' }}</dd></div><div><dt>Weight</dt><dd>{{ $resultData['weight'] === null ? 'Not recorded' : number_format($resultData['weight'], 1).' kg' }}</dd></div><div><dt>Calculated BMI</dt><dd>{{ $resultData['bmi'] === null ? 'Not recorded' : number_format($resultData['bmi'], 1).' kg/m²' }}</dd></div></dl><a href="{{ route('health-records.create') }}">Review height and weight</a></article>
        </div>
    </section>

    <div class="lifestyle-history-layout">
        <section class="lifestyle-section" aria-labelledby="journey-heading"><h2 id="journey-heading">My health journey</h2><p>Saved assessments from your account, shown chronologically.</p>
            <div class="lifestyle-timeline">@foreach ($compatible as $item)<article><time>{{ \App\Support\DisplayTime::format($item->assessment_date) }}</time><h3>{{ $item->predicted_outcome === 1 ? 'Diabetes predicted' : 'Diabetes not predicted' }}</h3><p>{{ $item->modelLabel() }}</p><a href="{{ route('prediction.show', $item->id) }}">View this saved result</a></article>@endforeach</div>
            @php($compatibleIds = collect($compatible)->pluck('id')->all())
            @if ($recent->contains(fn ($item) => ! in_array($item->id, $compatibleIds, true)))<h3>Other historical assessments (not compared)</h3><ul>@foreach ($recent->reject(fn ($item) => in_array($item->id, $compatibleIds, true)) as $item)<li>{{ \App\Support\DisplayTime::format($item->assessment_date) }} · {{ $item->modelLabel() }} — <a href="{{ route('prediction.show', $item->id) }}">View historical result</a></li>@endforeach</ul>@endif
            @if ($previous)<p>A previous compatible detailed assessment is available. <a href="{{ route('prediction.show', $previous->id) }}">view the previous result</a>.</p><h3>What changed?</h3><p>Previous and selected assessment values. Differences describe recorded values only.</p><div class="lifestyle-table-wrap"><table class="lifestyle-comparison"><thead><tr><th>Measure</th><th>Previous · {{ \App\Support\DisplayTime::format($previous->assessment_date) }}</th><th>Selected · {{ \App\Support\DisplayTime::format($prediction->assessment_date) }}</th><th>Difference</th></tr></thead><tbody>@foreach ($comparison as $row)<tr><th>{{ $row['label'] }}</th><td>{{ $row['previous'] }}</td><td>{{ $row['current'] }}</td><td>{{ $row['difference'] }}</td></tr>@endforeach</tbody></table></div>
            @else<p class="lifestyle-neutral-note">No previous compatible detailed assessment is available. A second compatible assessment will enable comparison.</p>@endif
            <a href="{{ route('dashboard') }}#assessment-history">View assessment history</a>
        </section>
        <aside class="lifestyle-next"><h2>Your next step</h2><p>Check the answers saved with this assessment.</p>
            @if ($resultData['hasMissing'])<a class="lifestyle-primary-action" href="#original-answers">Review assessment answers</a>@else<a class="lifestyle-primary-action" href="{{ route('education.index') }}">Explore health guidance</a>@endif
            <p><a href="{{ route('education.index') }}">Explore health education</a></p><p><a href="{{ route('dashboard') }}#assessment-history">View assessment history</a></p><p><a href="{{ route('health-records.index') }}">View health records</a></p>
            @if ($latestReport)<p><a href="{{ route('health-reports.pdf', $latestReport->id) }}">Download report</a></p>@endif
            <hr><p>Concerned about your health? Speak with a healthcare professional.</p>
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
