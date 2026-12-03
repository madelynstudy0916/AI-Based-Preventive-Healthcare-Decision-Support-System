<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="My Health" />
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated">
    <x-app-navigation />
    <main class="my-health-page">
        <header class="page-header">
            <div>
                <p class="muted">My Health</p>
                <h1>My Health</h1>
                <p class="muted">Review your overview, calendar and health updates.</p>
                <p class="muted">Measurements are stored for your personal history and do not diagnose conditions or change an assessment.</p>
            </div>
            <a class="button" href="{{ route('my-health', array_filter(['month' => request('month'), 'date' => request('date'), 'add' => 1])) }}#add-update" data-guide-target="health-update">+ Add Health Update</a>
        </header>

        <details id="add-update" class="panel add-update-panel" @if ($formOpen) open @else hidden @endif>
            <summary>+ Add Health Update</summary>
            <p class="muted">Record a measurement you already have. If you select a date from the calendar, enter the actual time it was taken.</p>
            @if ($datePrefill)
                <p class="muted">Add record for this date: {{ $selectedDate->format('j F Y') }}. Check the date below and enter the actual measurement time.</p>
            @endif
            <x-health-update-form :measurement-type="$measurementType" :embedded="true" :date-prefill="$datePrefill" :pulse-prefill="$pulsePrefill" />
        </details>

        @if (session('status'))
            <p class="flash" role="status">{{ session('status') }}</p>
        @endif
        @if (session('highBloodPressureReading'))
            <x-blood-pressure-high-guidance />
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
                @else
                    <p><strong>{{ $treeStage['label'] }}</strong> · {{ $currentMonthCount }} {{ \Illuminate\Support\Str::plural('check-in day', $currentMonthCount) }} this month</p>
                @endif
                <p class="muted tree-explanation">Your tree grows with your recording activity. It does not represent your health status.</p>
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
            <div class="latest-list" data-border-spotlight="summary" data-spotlight-intensity="0.58">
                @foreach (\App\Models\HealthMeasurement::TYPES as $type)
                    @php
                        $latest = $latestMeasurements[$type];
                    @endphp
                    <article class="latest-item" data-measurement-type="{{ $type }}">
                        <h3>{{ \App\Models\HealthMeasurement::LABELS[$type] }}</h3>
                        @if ($latest)
                            <p><strong>{{ $latest->displayValue() }} {{ $latest->unit }}</strong></p>
                            <x-my-health-measurement-time :measurement="$latest" />
                        @else
                            <p class="muted">No reading recorded yet.</p>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>

        <div class="calendar-timeline-layout">
            <section class="panel calendar-panel" id="health-calendar" aria-labelledby="health-calendar-heading">
                <div class="section-header">
                    <h2 id="health-calendar-heading" data-guide-target="health-records" @if (! $hasAnyMeasurements) data-guide-state="empty" @endif>Health Calendar</h2>
                </div>
                <nav class="month-nav" aria-label="Calendar month navigation">
                    <a class="button secondary" href="{{ route('my-health', ['month' => $month->subMonth()->format('Y-m'), 'date' => $selectedDate->subMonthNoOverflow()->format('Y-m-d')]) }}" aria-label="Previous month">Previous</a>
                    <h3>{{ $month->format('F Y') }}</h3>
                    <a class="button secondary" href="{{ route('my-health', ['month' => $month->addMonth()->format('Y-m'), 'date' => $selectedDate->addMonthNoOverflow()->format('Y-m-d')]) }}" aria-label="Next month">Next</a>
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
                            <a class="calendar-day" href="{{ route('my-health', ['month' => $month->format('Y-m'), 'date' => $day['date']]) }}#selected-day-heading" aria-label="{{ $dayLabel }}" @if ($selectedDate?->format('Y-m-d') === $day['date']) aria-current="date" @endif data-today="{{ $day['is_today'] ? 'true' : 'false' }}">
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
                <section class="panel daily-measurements" aria-labelledby="selected-day-heading">
                    <div class="section-header">
                        <h2 id="selected-day-heading" tabindex="-1">Measurements for {{ $selectedDate->format('j F Y') }}</h2>
                        @if ($selectedMeasurements->isNotEmpty())
                            <span class="muted">Health check-in completed ✓</span>
                        @endif
                    </div>
                    @if ($selectedMeasurements->isEmpty())
                        <div class="timeline-empty">
                            <x-icon name="records" size="28" />
                            <p>No measurements recorded for this day.</p>
                            <a href="{{ route('my-health', ['month' => $month->format('Y-m'), 'date' => $selectedDate->format('Y-m-d'), 'add' => 1]) }}#add-update">Add Health Update</a>
                        </div>
                    @else
                        <ol class="measurement-timeline">
                            @foreach ($selectedMeasurements as $measurement)
                                <li class="measurement-event" data-measurement-id="{{ $measurement->id }}">
                                    <x-my-health-measurement-time :measurement="$measurement" :compact="true" />
                                    <article class="measurement-detail" aria-labelledby="measurement-{{ $measurement->id }}-heading">
                                        <h3 id="measurement-{{ $measurement->id }}-heading">{{ $measurement->label() }}</h3>
                                        <p><strong>{{ $measurement->displayValue() }}@if ($measurement->measurement_type === 'blood_pressure' && $measurement->value_secondary === null) Not recorded @endif {{ $measurement->unit }}</strong></p>
                                        @if ($measurement->measurement_context)
                                            <p class="muted">{{ $measurement->measurement_type === 'blood_glucose' ? (\App\Models\HealthMeasurement::GLUCOSE_CONTEXTS[$measurement->measurement_context] ?? $measurement->measurement_context) : (\App\Models\HealthMeasurement::ACTIVITY_CONTEXTS[$measurement->measurement_context] ?? $measurement->measurement_context) }}</p>
                                        @endif
                                        @if ($measurement->meal_context)
                                            <p class="muted">Meal: {{ \App\Models\HealthMeasurement::MEAL_CONTEXTS[$measurement->meal_context] ?? $measurement->meal_context }}</p>
                                        @endif
                                        @if ($measurement->notes)
                                            <p>{{ $measurement->notes }}</p>
                                        @endif
                                        @if ($measurement->created_at && $measurement->measured_at && \App\Support\DisplayTime::format($measurement->created_at, 'Y-m-d') !== \App\Support\DisplayTime::format($measurement->measured_at, 'Y-m-d'))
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
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>
            @endif
        </div>


    </main>
    <x-footer />
    <x-confirmation-dialog />
</body>
</html>
