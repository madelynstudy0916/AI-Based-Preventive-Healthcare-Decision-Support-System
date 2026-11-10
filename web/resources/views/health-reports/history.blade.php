@extends('layouts.experience')
@section('title', 'Report History')
@section('authenticated-navigation', 'true')
@section('navigation')<x-app-navigation />@endsection
@section('content')
    <x-page-header eyebrow="Reports" title="Report History" description="Reports generated during your current signed-in session." />

    @if ($reports->isEmpty())
        <x-empty-state title="No reports generated yet" description="Choose a reporting period and generate a report to see it here.">
            <a class="button" href="{{ route('health-reports.index') }}#date-range-heading">Generate Report</a>
        </x-empty-state>
    @else
        <section class="health-trends-panel" aria-labelledby="report-history-heading">
            <h2 id="report-history-heading">Previously generated reports</h2>
            <p class="muted">This history is kept for the current signed-in session.</p>
            <div class="table-wrap" role="region" aria-label="Generated report history" tabindex="0">
                <table>
                    <thead><tr><th scope="col">Generated Date</th><th scope="col">Reporting Period</th><th scope="col">Actions</th></tr></thead>
                    <tbody>
                    @foreach ($reports as $report)
                        <tr>
                            <td>{{ \App\Support\DisplayTime::format(\Illuminate\Support\Carbon::parse($report['generated_at']), 'j M Y, g:i A') }} MYT</td>
                            <td>{{ $report['start_date'] }} to {{ $report['end_date'] }}</td>
                            <td>
                                <a href="{{ route('health-reports.index', ['start_date' => $report['start_date'], 'end_date' => $report['end_date']]) }}">View</a>
                                · <a href="{{ route('health-reports.pdf', ['start_date' => $report['start_date'], 'end_date' => $report['end_date']]) }}">Download PDF</a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <p><a href="{{ route('health-reports.index') }}#date-range-heading">Generate Report</a></p>
@endsection
