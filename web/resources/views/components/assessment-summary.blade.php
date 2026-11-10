@props(['result', 'linked' => true])
<div class="assessment-saved-summary">
    <p><strong>{{ $result->modelLabel() }}</strong> · {{ $result->model_version }}</p>
    <p>{{ $result->classificationLabel() }}</p>
    @if ($result->isCdc())
        @if ($result->model_score !== null)
            <p>Experimental classification score: <strong>{{ number_format($result->model_score, 4) }}</strong>@if ($result->classification_threshold !== null) · validation-selected threshold {{ number_format($result->classification_threshold, 4) }} @endif</p>
        @else
            <p>The score was not recorded with this historical result.</p>
        @endif
        <p class="muted">{{ $result->configurationLabel() }} · US BRFSS survey · not a diagnosis or future-onset probability.</p>
        <x-lifestyle-values :result="$result" />
    @else
        <p>Legacy Pima score: {{ number_format($result->probability_of_outcome_1 * 100, 1) }}%. This historical model is separate from CDC; scores are not comparable.</p>
    @endif
    @if ($linked)<a href="{{ route('prediction.show', $result->id) }}">View assessment and explanation</a>@endif
</div>
