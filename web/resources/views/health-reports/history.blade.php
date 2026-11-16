@extends('layouts.experience')
@section('title', 'Report History')
@section('authenticated-navigation', 'true')
@section('navigation')<x-app-navigation />@endsection
@section('content')
    <x-page-header eyebrow="Reports" title="Report History" description="Review reports you previously generated in CarePulse." />

    @if ($reports->isEmpty())
        <x-empty-state title="No reports generated yet" description="Choose a reporting period and generate a report to see it here.">
            <a class="button" href="{{ route('health-reports.index') }}#report-selection-heading">Generate Report</a>
        </x-empty-state>
    @else
        <section class="health-trends-panel" aria-labelledby="report-history-heading">
            <h2 id="report-history-heading">Previously generated reports</h2>
            <p class="muted">Your generated reports are saved to your CarePulse account.</p>
            <div class="table-wrap" role="region" aria-label="Generated report history" tabindex="0">
                <table>
                    <thead><tr><th scope="col">Report</th><th scope="col">Generated Date</th><th scope="col">Reporting Period</th><th scope="col">Actions</th></tr></thead>
                    <tbody>
                    @foreach ($reports as $report)
                        <tr>
                            <td>{{ $report->report_type === null ? 'Legacy Report' : ($reportTitles[$report->report_type] ?? 'Report') }}</td>
                            <td>{{ \App\Support\DisplayTime::format($report->generated_at, 'j M Y, g:i A') }} MYT</td>
                            <td>{{ $report->start_date }} to {{ $report->end_date }}</td>
                            <td><a href="{{ route('health-reports.show', $report->id) }}">View</a> · <a href="{{ route('health-reports.pdf', $report->id) }}">Download PDF</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
    <p><a href="{{ route('health-reports.index') }}#report-selection-heading">Generate Report</a></p>
@endsection
