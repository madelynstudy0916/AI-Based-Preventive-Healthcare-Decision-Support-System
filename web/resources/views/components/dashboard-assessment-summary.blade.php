@props(['result'])
@php($summary = \App\Support\DashboardAssessment::summary($result))
<div {{ $attributes->class(['dashboard-assessment-result', 'dashboard-assessment-result-accent' => $summary['accent']]) }}>
    <strong class="dashboard-assessment-result-title">{{ $summary['title'] }}</strong>
    <p class="dashboard-assessment-result-supporting">{{ $summary['supporting'] }}</p>
</div>
