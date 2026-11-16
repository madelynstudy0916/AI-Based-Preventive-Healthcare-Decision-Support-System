@if ($assessmentHistory)
    <p>Assessment results are shown chronologically. Results produced by different model versions or configurations may not be directly comparable.</p>
    <p>{{ $assessmentComparison }}</p>
    <div class="table-wrap" role="region" tabindex="0" aria-label="Risk assessment history">
        <table>
            <thead><tr><th scope="col">Assessment date</th><th scope="col">Estimated risk level</th><th scope="col">Stored score</th><th scope="col">Model</th></tr></thead>
            <tbody>
            @foreach ($assessmentHistory as $assessment)
                <tr>
                    <td>{{ \App\Support\DisplayTime::format(\Illuminate\Support\Carbon::parse($assessment['assessment_date']), 'j M Y') }} MYT</td>
                    <td>{{ $assessment['risk_label'] }}</td>
                    <td>{{ is_numeric($assessment['probability'] ?? null) ? number_format((float) $assessment['probability'] * 100, 1).'%' : (is_numeric($assessment['model_score'] ?? null) ? $assessment['model_score'] : 'Not available') }}</td>
                    <td>{{ $assessment['model_label'] ?? 'Not recorded' }} @if (! empty($assessment['model_version']))({{ $assessment['model_version'] }})@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@else
    <x-empty-state id="assessment-history-empty" title="No risk assessments in this period" description="No stored risk assessments were found for the selected reporting period." />
@endif
