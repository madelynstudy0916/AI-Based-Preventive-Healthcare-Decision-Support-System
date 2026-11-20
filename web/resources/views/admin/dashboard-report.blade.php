<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>CarePulse — Admin Dashboard Report</title>
    <style>
        @page { size: A4; margin: 16mm 15mm; }
        body { color: #20302E; font-family: DejaVu Sans, sans-serif; font-size: 10px; line-height: 1.5; }
        h1 { margin: 5px 0; color: #20302E; font-size: 23px; line-height: 1.2; }
        h2 { margin: 0 0 8px; color: #20302E; font-size: 14px; }
        p { margin: 4px 0; }
        .brand { display: flex; align-items: center; gap: 8px; color: #237D73; font-size: 12px; font-weight: bold; letter-spacing: .08em; text-transform: uppercase; }
        .brand img { width: 42px; height: 34px; object-fit: contain; }
        .subtitle, .muted { color: #596763; }
        .metadata { margin: 12px 0 18px; padding: 9px 11px; border-left: 3px solid #00804C; background: #F1F5F4; }
        .metrics { width: 100%; border-collapse: collapse; margin: 8px 0 18px; }
        .metrics td { width: 50%; padding: 9px; border: 1px solid #DCE5E1; vertical-align: top; }
        .metric-label { color: #596763; font-size: 9px; }
        .metric-value { display: block; margin-top: 2px; color: #123253; font-size: 18px; font-weight: bold; }
        section { margin-top: 16px; page-break-inside: avoid; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .data th, .data td { padding: 6px 7px; border-bottom: 1px solid #DCE5E1; text-align: left; vertical-align: top; }
        .data th { background: #F1F5F4; font-size: 9px; }
        .empty { padding: 10px; border: 1px solid #DCE5E1; color: #596763; }
        footer { margin-top: 20px; padding-top: 8px; border-top: 1px solid #DCE5E1; color: #596763; font-size: 8px; }
    </style>
</head>
<body>
    <header>
        <div class="brand"><img src="{{ public_path('images/carepulse-logo.png') }}" alt="">CarePulse</div>
        <h1>Admin Dashboard Report</h1>
        <p class="subtitle">Aggregate platform activity and educational content summary.</p>
    </header>

    <div class="metadata">
        <p><strong>Selected period:</strong> {{ $periodLabel }}</p>
        <p><strong>Date boundaries:</strong> {{ $startDate }} – {{ $endDate }} (Malaysia time)</p>
        <p><strong>Generated:</strong> {{ $generatedAtLabel }}</p>
    </div>

    <section>
        <h2>Platform summary</h2>
        <table class="metrics">
            <tr>
                <td><span class="metric-label">Registered regular users · all time</span><span class="metric-value">{{ number_format($overview['totalUsers']) }}</span></td>
                <td><span class="metric-label">New regular user registrations · selected period</span><span class="metric-value">{{ number_format($activity['registrations']) }}</span></td>
            </tr>
            <tr>
                <td><span class="metric-label">Successful completed assessments · selected period</span><span class="metric-value">{{ number_format($activity['assessments']) }}</span></td>
                <td><span class="metric-label">Regular users with a completed assessment · all time</span><span class="metric-value">{{ number_format($overview['engagedUsers']) }}</span></td>
            </tr>
            <tr>
                <td><span class="metric-label">Educational articles · all time</span><span class="metric-value">{{ number_format($overview['totalArticles']) }}</span></td>
                <td><span class="metric-label">Published articles · all time</span><span class="metric-value">{{ number_format($overview['publishedArticles']) }}</span></td>
            </tr>
            <tr>
                <td><span class="metric-label">Draft articles · all time</span><span class="metric-value">{{ number_format($overview['draftArticles']) }}</span></td>
                <td><span class="metric-label">Articles published today · Malaysia time</span><span class="metric-value">{{ number_format($overview['publishedToday']) }}</span></td>
            </tr>
        </table>
    </section>

    <section>
        <h2>Daily registrations</h2>
        @if ($activity['registrations'] === 0)
            <p class="empty">No regular user registrations were recorded during this period.</p>
        @else
            <table class="data"><thead><tr><th>Date (MYT)</th><th>New registrations</th></tr></thead><tbody>
                @foreach ($activity['trend'] as $day)<tr><td>{{ $day['date'] }}</td><td>{{ number_format($day['count']) }}</td></tr>@endforeach
            </tbody></table>
        @endif
    </section>

    <section>
        <h2>Published educational content by category · all time</h2>
        @if ($overview['publishedArticles'] === 0)
            <p class="empty">No published educational articles are available yet.</p>
        @else
            <table class="data"><thead><tr><th>Category</th><th>Published articles</th></tr></thead><tbody>
                @foreach ($overview['categories'] as $category)<tr><td>{{ $category['label'] }}</td><td>{{ number_format($category['count']) }}</td></tr>@endforeach
            </tbody></table>
        @endif
    </section>

    <footer>Administrative aggregate report. Health records and personal account details are not included. All dates and times use Malaysia time (MYT).</footer>
</body>
</html>
