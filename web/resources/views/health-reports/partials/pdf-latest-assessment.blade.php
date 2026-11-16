@if ($latestAssessment)
    <p>Estimated risk level: <strong>{{ $latestAssessment['risk_label'] }}</strong></p>
    <p>Assessment date: {{ \App\Support\DisplayTime::format(\Illuminate\Support\Carbon::parse($latestAssessment['assessment_date']), 'j M Y') }} MYT</p>
    <p>Model: {{ $latestAssessment['model_label'] ?? 'Not recorded' }} @if (! empty($latestAssessment['model_version']))({{ $latestAssessment['model_version'] }})@endif</p>
    @if (is_numeric($latestAssessment['probability'] ?? null))<p>Stored model probability: {{ number_format((float) $latestAssessment['probability'] * 100, 1) }}%</p>@endif
    @if (! empty($latestAssessment['lifestyle_measurements']))
        <ul>@foreach ($latestAssessment['lifestyle_measurements'] as $label => $value)<li>{{ $label }}: {{ $value }}</li>@endforeach</ul>
    @endif
@else
    <p>No stored prediction result is available for this report.</p>
@endif
