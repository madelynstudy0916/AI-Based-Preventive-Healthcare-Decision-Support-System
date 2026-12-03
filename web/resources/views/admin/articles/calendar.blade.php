<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Education Article Calendar" />
    @include('layouts.partials.assets')
    @vite('resources/js/article-calendar.js')
</head>
<body class="carepulse-authenticated carepulse-admin">
    <x-admin-navigation />
    <main class="education-article-list cp-article-calendar" data-article-calendar data-events-url="{{ route('admin.articles.calendar.events') }}" data-today="{{ $today }}">
        <header class="education-list-header">
            <div>
                <div class="eyebrow">Administrator tools</div>
                <h1>Education articles</h1>
                <p class="muted">Review actual and planned article publication dates. Times are shown in Malaysia time (Asia/Kuala_Lumpur).</p>
            </div>
            <a class="button" href="{{ route('admin.articles.create') }}">Create article</a>
        </header>

        <section class="apc-calendar-panel" aria-label="Article publication calendar">
            <div class="apc-calendar-toolbar">
                <div class="apc-date-controls" role="group" aria-label="Calendar date controls">
                    <button class="secondary apc-today-button" type="button" data-calendar-today>Today</button>
                    <button class="secondary apc-arrow-button" type="button" data-calendar-previous aria-label="Previous month">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                    </button>
                    <button class="secondary apc-arrow-button" type="button" data-calendar-next aria-label="Next month">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                    </button>
                </div>
                <h2 data-calendar-heading aria-live="polite" tabindex="-1"></h2>
                <div class="apc-calendar-tools">
                    <div class="apc-view-controls" role="group" aria-label="Calendar view">
                        <button class="secondary is-current" type="button" data-calendar-view="month" aria-pressed="true">Month</button>
                        <button class="secondary" type="button" data-calendar-view="week" aria-pressed="false">Week</button>
                    </div>
                    <a class="apc-list-link" href="{{ route('admin.articles.index') }}">Article list</a>
                </div>
            </div>

            <div class="apc-filter-row">
                <div class="apc-status-filters" role="group" aria-label="Filter publication status">
                    <button class="apc-filter is-current" type="button" data-calendar-status="all" aria-pressed="true">All</button>
                    <button class="apc-filter" type="button" data-calendar-status="published" aria-pressed="false">Published</button>
                    <button class="apc-filter" type="button" data-calendar-status="scheduled" aria-pressed="false">Scheduled</button>
                </div>
                <div class="apc-legend" aria-label="Publication status legend">
                    <span><i class="apc-status-dot is-published" aria-hidden="true"></i> Published</span>
                    <span><i class="apc-status-dot is-scheduled" aria-hidden="true"></i> Scheduled</span>
                </div>
            </div>

            <p class="apc-state" data-calendar-loading role="status" hidden>Loading article publication events…</p>
            <p class="apc-state" data-calendar-empty role="status" hidden>No published or scheduled articles in this date range.</p>
            <p class="apc-state apc-error" data-calendar-error role="alert" hidden>Article events could not be loaded. Check your connection and try again.</p>
            <div data-month-view>
                <div class="apc-weekdays" data-calendar-weekdays role="row" aria-label="Days of the week"></div>
                <ol class="apc-month-grid" data-calendar-grid aria-label="Article publication dates"></ol>
            </div>
            <div class="apc-week-view" data-week-view hidden aria-label="Weekly publication timetable">
                <div class="apc-week-scroller" data-week-scroller tabindex="0" role="region" aria-label="Scrollable weekly timetable">
                    <div class="apc-week-header" data-week-header></div>
                    <div class="apc-week-timeline" data-week-timeline>
                        <div class="apc-week-days" data-week-days></div>
                        <div class="apc-current-time" data-current-time hidden><span data-current-time-label></span></div>
                    </div>
                </div>
            </div>
            <ol class="apc-agenda" data-calendar-agenda aria-label="Article publication agenda" hidden></ol>
        </section>

        <dialog class="cp-dialog apc-event-dialog" data-event-dialog aria-labelledby="apc-event-title" aria-describedby="apc-event-summary">
            <div class="apc-dialog-content">
                <header class="apc-dialog-header">
                    <div class="apc-dialog-heading">
                        <p class="eyebrow">Article publication</p>
                        <h2 id="apc-event-title" data-event-title aria-live="polite">Article details</h2>
                    </div>
                    <button class="secondary apc-dialog-close" type="button" data-event-close aria-label="Close article details">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                    </button>
                </header>
                <p id="apc-event-summary" class="apc-dialog-summary" data-event-summary></p>
                <div data-event-list-view hidden>
                    <ol class="apc-event-list" data-event-list></ol>
                </div>
                <div data-daily-view hidden>
                    <div class="apc-daily-counts" data-daily-counts></div>
                    <section class="apc-daily-section is-published" data-daily-published-section>
                        <h3>Published <span data-daily-published-count></span></h3>
                        <ol data-daily-published-list></ol>
                    </section>
                    <section class="apc-daily-section is-scheduled" data-daily-scheduled-section>
                        <h3>Scheduled <span data-daily-scheduled-count></span></h3>
                        <ol data-daily-scheduled-list></ol>
                    </section>
                    <p class="apc-daily-empty" data-daily-empty hidden>No articles match this date and filter.</p>
                </div>
                <div data-event-detail-view hidden>
                    <p class="apc-event-status" data-event-status></p>
                    <dl class="apc-event-details">
                        <div><dt>Publication date</dt><dd data-event-date></dd></div>
                        <div><dt>Malaysia time</dt><dd data-event-time></dd></div>
                        <div data-event-categories-row hidden><dt>Categories</dt><dd data-event-categories></dd></div>
                    </dl>
                    <div class="apc-event-actions" data-event-actions>
                        <a class="button" data-event-view hidden>Manage article</a>
                        <a class="button secondary" data-event-edit>Edit article</a>
                    </div>
                </div>
            </div>
        </dialog>
    </main>
    <x-footer />
</body>
</html>
