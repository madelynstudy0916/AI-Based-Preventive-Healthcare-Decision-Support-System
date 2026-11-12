<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="My Health" />
    <style>
        :root { --page: var(--cp-page, #f6f7ed); --surface: var(--cp-surface, #fff); --text: var(--cp-text, #001f3f); --muted: var(--cp-muted, #52636f); --border: var(--cp-border, #d9e2df); --primary: var(--cp-primary, #00804c); --selected: var(--cp-selected, #f0f4c4); }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--page); color: var(--text); font-family: ui-sans-serif, system-ui, sans-serif; }
        main { width: min(calc(100% - 2rem), 70rem); margin: 0 auto; padding: 2rem 0 3rem; }
        h1, h2, h3 { color: var(--text); }
        h1 { margin: .5rem 0; font-size: 2rem; }
        h2 { margin: 0; font-size: 1.35rem; }
        h3 { margin: 0; font-size: 1.05rem; }
        p { line-height: 1.55; }
        a { color: var(--primary); }
        a:focus-visible, summary:focus-visible { outline: 3px solid var(--primary); outline-offset: 3px; border-radius: .25rem; }
        .muted { color: var(--muted); }
        .panel { margin-top: 1.25rem; border: 1px solid var(--border); border-radius: .75rem; background: var(--surface); padding: clamp(1rem, 3vw, 1.5rem); }
        .page-header, .section-header, .month-nav, .tree-summary { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
        .page-header { align-items: end; }
        .button { display: inline-flex; align-items: center; justify-content: center; min-height: 2.75rem; border: 1px solid var(--border); border-radius: .5rem; padding: .625rem 1rem; background: var(--surface); color: var(--text); font: inherit; font-weight: 650; text-decoration: none; }
        .button:hover { background: var(--selected); }
        .tree-panel { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: 1.25rem; }
        .tree-art { display: grid; place-items: center; width: 7.5rem; height: 7.5rem; border-radius: 50%; background: var(--selected); color: var(--primary); }
        .tree-art svg { width: 6.5rem; height: 6.5rem; }
        .tree-art[data-stage="seed"] svg { width: 4rem; height: 4rem; }
        .tree-copy h2 { margin-bottom: .5rem; }
        .tree-copy p { margin: .35rem 0; }
        .tree-summary { justify-content: flex-start; gap: 1.5rem; margin-top: .75rem; }
        .tree-summary strong { display: block; font-size: 1.2rem; }
        .month-nav { margin: 1rem 0; }
        .month-nav h2 { text-align: center; }
        .month-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: .3rem; }
        .calendar-panel { min-width: 0; }
        .weekday { padding: .35rem .1rem; color: var(--muted); font-size: .875rem; font-weight: 650; text-align: center; }
        .calendar-day { display: grid; grid-template-rows: 1fr auto; place-items: center; min-width: 0; min-height: 3.1rem; border: 1px solid var(--border); border-radius: .5rem; background: var(--surface); color: var(--text); font: inherit; text-decoration: none; }
        .calendar-day:hover { background: var(--selected); }
        .calendar-day[aria-current="date"] { outline: 2px solid var(--primary); outline-offset: 1px; }
        .calendar-day[data-today="true"] { border-color: var(--primary); }
        .calendar-day[data-outside-month="true"] { visibility: hidden; }
        .day-number { align-self: end; line-height: 1.1; }
        .day-check { min-height: 1rem; color: var(--primary); font-size: .75rem; font-weight: 750; line-height: 1; }
        .empty-day { color: var(--muted); font-size: .75rem; }
        .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; clip-path: inset(50%); }
        .detail-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: .75rem; margin-top: 1rem; }
        .latest-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: .75rem; margin-top: 1rem; }
        .latest-item { border: 1px solid var(--border); border-radius: .6rem; padding: 1rem; }
        .latest-item h3 { margin-bottom: .3rem; }
        .latest-item p { margin: .25rem 0; }
        .measurement-detail { border: 1px solid var(--border); border-radius: .6rem; padding: 1rem; }
        .measurement-detail h3 { margin-bottom: .3rem; }
        .measurement-detail p { margin: .25rem 0; }
        .measurement-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-top: .85rem; }
        .measurement-actions form { margin: 0; }
        .measurement-actions .button { min-height: 2.35rem; padding: .45rem .75rem; font-size: .9rem; }
        .measurement-actions .button.danger { border-color: var(--cp-danger, #852f31); color: var(--cp-danger, #852f31); }
        .empty-message { border-left: .25rem solid var(--primary); padding: .75rem 1rem; color: var(--muted); }
        .seed-message { margin-top: 1rem; }
        .flash { color: var(--cp-success, #21613c); }
        .add-update-panel > summary { cursor: pointer; color: var(--primary); font-size: 1.1rem; font-weight: 700; }
        .late-entry { font-size: .8rem; font-weight: 650; }
        @media (max-width: 640px) {
            main { width: min(calc(100% - .5rem), 70rem); padding-top: 1rem; }
            .page-header { align-items: flex-start; }
            .tree-panel { grid-template-columns: 1fr; justify-items: center; text-align: center; }
            .tree-summary { justify-content: center; }
            .calendar-panel { padding: .25rem 0; }
            .month-grid { gap: 0; }
            .calendar-day { min-height: 2.75rem; border-radius: .35rem; }
            .weekday { font-size: .75rem; }
            .month-nav h2 { font-size: 1.15rem; }
        }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { scroll-behavior: auto !important; animation-duration: .01ms !important; animation-iteration-count: 1 !important; transition-duration: .01ms !important; } }
    </style>
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated">
    <x-app-navigation />
    <main>
        <header class="page-header">
            <div>
                <p class="muted">My Health</p>
                <h1>My Health</h1>
                <p class="muted">Review your overview, calendar and health updates.</p>
                <p class="muted">Measurements are stored for your personal history and do not diagnose conditions or change an assessment.</p>
            </div>
            <a class="button" href="{{ route('my-health', array_filter(['month' => request('month'), 'date' => request('date'), 'add' => 1])) }}#add-update">+ Add Health Update</a>
        </header>

        @if (session('status'))
            <p class="flash" role="status">{{ session('status') }}</p>
        @endif
        @if (session('treeGrowth'))
            <p class="flash" role="status">Your Health Tree grew today. This is one check-in day, even if you record more measurements today.</p>
        @endif

        <section class="panel tree-panel" aria-labelledby="health-tree-heading">
            <div class="tree-art" data-stage="{{ $treeStage['key'] }}" aria-hidden="true">
                <svg viewBox="0 0 160 160" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M30 132H130" stroke="currentColor" stroke-width="5" stroke-linecap="round" />
                    @if ($treeStage['key'] === 'seed')
                        <ellipse cx="80" cy="124" rx="13" ry="8" fill="currentColor" />
                    @elseif ($treeStage['key'] === 'sprout')
                        <path d="M80 126V94" stroke="currentColor" stroke-width="7" stroke-linecap="round" />
                        <path d="M80 108C62 108 54 99 54 86C70 86 80 94 80 108Z" fill="currentColor" />
                        <path d="M80 101C80 84 91 75 107 75C107 91 97 101 80 101Z" fill="currentColor" />
                    @elseif ($treeStage['key'] === 'small-plant')
                        <path d="M80 126V82" stroke="currentColor" stroke-width="8" stroke-linecap="round" />
                        <path d="M80 111C58 111 47 99 47 83C67 83 80 94 80 111Z" fill="currentColor" />
                        <path d="M80 98C80 76 94 65 114 65C114 85 102 98 80 98Z" fill="currentColor" />
                        <path d="M80 85C64 85 57 76 57 64C72 64 80 72 80 85Z" fill="currentColor" />
                    @else
                        <path d="M80 130V82" stroke="currentColor" stroke-width="10" stroke-linecap="round" />
                        <path d="M80 107L57 87M80 100L103 78" stroke="currentColor" stroke-width="7" stroke-linecap="round" />
                        <circle cx="80" cy="58" r="28" fill="currentColor" />
                        <circle cx="57" cy="75" r="20" fill="currentColor" />
                        <circle cx="103" cy="75" r="20" fill="currentColor" />
                        @if ($treeStage['key'] === 'growing-tree')
                            <circle cx="62" cy="48" r="15" fill="currentColor" />
                            <circle cx="98" cy="48" r="15" fill="currentColor" />
                        @endif
                    @endif
                </svg>
            </div>
            <div class="tree-copy">
                <h2 id="health-tree-heading">Your Health Tree</h2>
                @if ($currentMonthCount === 0)
                    <p><strong>Your Health Tree is ready to grow.</strong></p>
                    <p><strong>0 check-in days this month</strong></p>
                    <p class="muted">Record your first health update to begin building your health history.</p>
                @else
                    <p><strong>{{ $treeStage['label'] }}</strong> · {{ $currentMonthCount }} {{ \Illuminate\Support\Str::plural('check-in day', $currentMonthCount) }} this month</p>
                    <p class="muted">Keep building your health history over time. The tree reflects recording days only.</p>
                @endif
                <div class="tree-summary" aria-label="Health recording summary">
                    <span><strong>{{ $currentMonthCount }}</strong><span class="muted">This month</span></span>
                    <span><strong>{{ $totalRecordedDays }}</strong><span class="muted">Total recorded days</span></span>
                </div>
            </div>
        </section>

        @if (! $hasAnyMeasurements)
            <p class="panel empty-message seed-message">Your calendar will show completed check-in days when you record measurements.</p>
        @endif

        <section class="panel" aria-labelledby="latest-health-heading">
            <div class="section-header">
                <h2 id="latest-health-heading">Latest Health Summary</h2>
                <a href="#health-calendar-heading">View Health Calendar</a>
            </div>
            <div class="latest-list">
                @foreach (\App\Models\HealthMeasurement::TYPES as $type)
                    @php
                        $latest = $latestMeasurements[$type];
                    @endphp
                    <article class="latest-item">
                        <h3>{{ \App\Models\HealthMeasurement::LABELS[$type] }}</h3>
                        @if ($latest)
                            <p><strong>{{ $latest->displayValue() }} {{ $latest->unit }}</strong></p>
                            <p class="muted">{{ \App\Support\DisplayTime::format($latest->measured_at, 'j M Y, g:i A') }} MYT</p>
                        @else
                            <p class="muted">No reading recorded yet.</p>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>

        <section class="panel calendar-panel" id="health-calendar" aria-labelledby="health-calendar-heading">
            <div class="section-header">
                <h2 id="health-calendar-heading">Health Calendar</h2>
            </div>
            <nav class="month-nav" aria-label="Calendar month navigation">
                <a class="button" href="{{ route('my-health', ['month' => $month->subMonth()->format('Y-m')]) }}" aria-label="Previous month">Previous</a>
                <h2>{{ $month->format('F Y') }}</h2>
                <a class="button" href="{{ route('my-health', ['month' => $month->addMonth()->format('Y-m')]) }}" aria-label="Next month">Next</a>
                @if ($month->format('Y-m') !== $currentMonth->format('Y-m'))
                    <a class="button" href="{{ route('my-health') }}">Current month</a>
                @endif
            </nav>

            <div class="month-grid" role="group" aria-label="{{ $month->format('F Y') }} health check-in calendar">
                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                    <span class="weekday"><span class="sr-only">{{ ['Mon' => 'Monday', 'Tue' => 'Tuesday', 'Wed' => 'Wednesday', 'Thu' => 'Thursday', 'Fri' => 'Friday', 'Sat' => 'Saturday', 'Sun' => 'Sunday'][$weekday] }}</span><span aria-hidden="true">{{ $weekday }}</span></span>
                @endforeach
                @foreach ($calendarDays as $day)
                    @if ($day['in_month'])
                        @php
                            $isComplete = $day['measurement_count'] > 0;
                            $accessibleDate = \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $day['date'], config('app.display_timezone'))->format('j F Y');
                            $dayLabel = $accessibleDate . ($isComplete
                                ? ', health check-in completed, ' . $day['measurement_count'] . ' ' . \Illuminate\Support\Str::plural('measurement', $day['measurement_count'])
                                : ', no health measurements recorded');
                        @endphp
                        <a class="calendar-day" href="{{ route('my-health', ['month' => $month->format('Y-m'), 'date' => $day['date']]) }}" aria-label="{{ $dayLabel }}" @if ($selectedDate?->format('Y-m-d') === $day['date']) aria-current="date" @endif data-today="{{ $day['is_today'] ? 'true' : 'false' }}">
                            <span class="day-number">{{ $day['day'] }}</span>
                            @if ($isComplete)
                                <span class="day-check" aria-hidden="true">✓</span>
                                <span class="sr-only">Health check-in completed, {{ $day['measurement_count'] }} {{ \Illuminate\Support\Str::plural('measurement', $day['measurement_count']) }}</span>
                            @else
                                <span class="day-check empty-day" aria-hidden="true">·</span>
                                <span class="sr-only">No health measurements recorded</span>
                            @endif
                        </a>
                    @else
                        <span class="calendar-day" data-outside-month="true" aria-hidden="true"></span>
                    @endif
                @endforeach
            </div>
            <p class="muted">✓ Recorded health check-in</p>
        </section>

        @if ($selectedDate !== null)
            <section class="panel" aria-labelledby="selected-day-heading" aria-live="polite">
                <div class="section-header">
                    <h2 id="selected-day-heading">{{ $selectedDate->format('j M Y') }}</h2>
                    @if ($selectedMeasurements->isNotEmpty())
                        <span class="muted">Health check-in completed ✓</span>
                    @endif
                </div>
                @if ($selectedMeasurements->isEmpty())
                    <p class="empty-message">No health measurements were recorded on this day.</p>
                    @if ($canAddForSelectedDate)
                        <a class="button" href="{{ route('my-health', ['month' => $month->format('Y-m'), 'date' => $selectedDate->format('Y-m-d'), 'add' => 1]) }}#add-update">Add record for this date</a>
                    @endif
                @else
                    <div class="detail-list">
                        @foreach ($selectedMeasurements as $measurement)
                            <article class="measurement-detail">
                                <h3>{{ $measurement->label() }}</h3>
                                <p><strong>{{ $measurement->displayValue() }} {{ $measurement->unit }}</strong></p>
                                <p class="muted">{{ \App\Support\DisplayTime::format($measurement->measured_at, 'g:i A') }} MYT</p>
                                @if ($measurement->measurement_context)
                                    <p class="muted">{{ $measurement->measurement_type === 'blood_glucose' ? (\App\Models\HealthMeasurement::GLUCOSE_CONTEXTS[$measurement->measurement_context] ?? $measurement->measurement_context) : (\App\Models\HealthMeasurement::ACTIVITY_CONTEXTS[$measurement->measurement_context] ?? $measurement->measurement_context) }}</p>
                                @endif
                                @if ($measurement->meal_context)
                                    <p class="muted">Meal: {{ \App\Models\HealthMeasurement::MEAL_CONTEXTS[$measurement->meal_context] ?? $measurement->meal_context }}</p>
                                @endif
                                @if ($measurement->notes)
                                    <p>{{ $measurement->notes }}</p>
                                @endif
                                @if ($measurement->created_at && $measurement->created_at->setTimezone(config('app.display_timezone'))->toDateString() !== $measurement->measured_at->setTimezone(config('app.display_timezone'))->toDateString())
                                    <p class="muted"><span class="late-entry">Late entry</span> · Entered {{ \App\Support\DisplayTime::format($measurement->created_at, 'j M Y, g:i A') }} MYT</p>
                                @endif
                                <div class="measurement-actions">
                                    <a class="button secondary" href="{{ route('health-measurements.edit', $measurement) }}">Edit</a>
                                    <form method="POST" action="{{ route('health-measurements.destroy', $measurement) }}" data-confirm-action data-confirm-title="Delete this measurement?" data-confirm-message="This will permanently remove this measurement from your health history." data-confirm-label="Delete measurement" data-confirm-danger>
                                        @csrf
                                        @method('DELETE')
                                        <button class="button danger" type="submit">Delete</button>
                                    </form>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif

        <details id="add-update" class="panel add-update-panel" @if ($formOpen) open @endif>
            <summary>+ Add Health Update</summary>
            <p class="muted">Record a measurement you already have. If you select a date from the calendar, enter the actual time it was taken.</p>
            <x-health-update-form :measurement-type="$measurementType" :embedded="true" :date-prefill="$datePrefill" :pulse-prefill="$pulsePrefill" />
        </details>
    </main>
    <x-confirmation-dialog />
</body>
</html>
