@if ($assessmentHistory)
    <p class="model-warning">Assessment results are shown chronologically. Results produced by different model versions or configurations may not be directly comparable.</p>
    @if (! empty($assessmentComparison))<p class="muted">{{ $assessmentComparison }}</p>@endif
    <table class="assessment-table"><thead><tr><th class="date">Assessment date</th><th class="risk">Estimated risk level</th><th class="score">Stored score</th><th class="model">Model</th></tr></thead><tbody>
        @foreach ($assessmentHistory as $assessment)
            <tr>
                <td>{{ \App\Support\DisplayTime::format(\Illuminate\Support\Carbon::parse($assessment['assessment_date']), 'j M Y') }} MYT</td>
                <td>{{ $assessment['risk_label'] }}</td>
                <td>{{ is_numeric($assessment['probability'] ?? null) ? number_format((float) $assessment['probability'] * 100, 1).'%' : (is_numeric($assessment['model_score'] ?? null) ? $assessment['model_score'] : 'Not available') }}</td>
                <td>{{ $assessment['model_label'] ?? 'Not recorded' }} @if (! empty($assessment['model_version']))({{ $assessment['model_version'] }})@endif</td>
            </tr>
        @endforeach
    </tbody></table>
@else
    <p>No stored prediction results were recorded in the selected period.</p>
@endif
