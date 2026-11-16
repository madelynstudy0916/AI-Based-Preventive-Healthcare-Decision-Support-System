@if ($latestAssessment)
    <p>Estimated risk level: <strong>{{ $latestAssessment['risk_label'] }}</strong></p>
    <p>Assessment date: {{ \App\Support\DisplayTime::format(\Illuminate\Support\Carbon::parse($latestAssessment['assessment_date']), 'j M Y') }} MYT</p>
    @if (! empty($latestAssessment['model_label']))
        <p>Model: <strong>{{ $latestAssessment['model_label'] }}</strong>
            @if (! empty($latestAssessment['model_version']))&middot; {{ $latestAssessment['model_version'] }}@endif
        </p>
    @endif
    @if (is_numeric($latestAssessment['probability'] ?? null))
        <p>Stored model probability: {{ number_format((float) $latestAssessment['probability'] * 100, 1) }}%</p>
    @endif
    @if (! empty($latestAssessment['lifestyle_measurements']))
        <dl class="assessment-answer-list">
            @foreach ($latestAssessment['lifestyle_measurements'] as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    @endif
    @if (! empty($latestAssessment['id']))<p><a href="{{ route('prediction.show', $latestAssessment['id']) }}">View Assessment Details</a></p>@endif
@else
    <p>No stored prediction result is available for this report.</p>
@endif
