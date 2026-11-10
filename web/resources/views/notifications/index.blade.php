<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Notifications" />
    @include('layouts.partials.assets')
    <style>
        .notifications-page { width: min(calc(100% - 2rem), 64rem); }
        .notifications-header { display: flex; align-items: flex-end; justify-content: space-between; gap: var(--cp-space-6); }
        .notifications-header .page-header { margin-bottom: 0; }
        .notifications-count { display: inline-flex; align-items: center; gap: var(--cp-space-2); flex-shrink: 0; padding: .5rem .75rem; border: 1px solid var(--cp-border); border-radius: 999px; background: var(--cp-surface); color: var(--cp-muted); font-size: .8125rem; font-weight: 700; }
        .notifications-count strong { color: var(--cp-primary); font-size: 1rem; }
        .notifications-filters { display: flex; flex-wrap: wrap; align-items: center; gap: var(--cp-space-2); margin: var(--cp-space-8) 0; padding: .375rem; border: 1px solid var(--cp-border); border-radius: calc(var(--cp-radius-card) + .125rem); background: var(--cp-surface); }
        .notifications-filters-label { width: 100%; margin: 0 0 .125rem .5rem; color: var(--cp-muted); font-size: .75rem; font-weight: 750; letter-spacing: .08em; text-transform: uppercase; }
        .notifications-filter { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; min-height: 2.5rem; flex: 1 1 7rem; border: 1px solid transparent !important; border-radius: var(--cp-radius-control) !important; background: transparent !important; color: var(--cp-muted) !important; text-decoration: none; font-size: .875rem; font-weight: 700; }
        .notifications-filter:hover { background: var(--cp-surface-hover) !important; color: var(--cp-text) !important; }
        .notifications-filter[aria-current="page"] { border-color: var(--cp-primary) !important; background: var(--cp-selected) !important; color: var(--cp-primary) !important; box-shadow: 0 1px 3px rgb(32 48 46 / 8%); }
        .notifications-filter-count { min-width: 1.35rem; padding: .125rem .35rem; border-radius: 999px; background: var(--cp-surface-alt); color: var(--cp-muted); font-size: .7rem; line-height: 1.2; text-align: center; }
        .notifications-filter[aria-current="page"] .notifications-filter-count { background: var(--cp-primary); color: var(--cp-on-primary); }
        .notifications-section { margin-top: var(--cp-space-8); }
        .notifications-section-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: var(--cp-space-4); margin-bottom: var(--cp-space-4); }
        .notifications-section-heading h2 { margin: 0; }
        .notifications-section-heading p { margin: .35rem 0 0; color: var(--cp-muted); font-size: .875rem; }
        .notifications-section-heading > .eyebrow { margin: 0 0 .4rem; }
        .notifications-section-heading > .badge { flex-shrink: 0; }
        .notifications-featured { position: relative; overflow: hidden; padding: var(--cp-space-6); border: 1px solid var(--cp-border); border-radius: var(--cp-radius-card); background: linear-gradient(135deg, var(--cp-surface) 45%, var(--cp-selected)); box-shadow: 0 .5rem 1.5rem rgb(32 48 46 / 7%); }
        .notifications-featured::after { position: absolute; right: -2.5rem; bottom: -3rem; width: 10rem; height: 10rem; border: 1px solid var(--cp-brand-teal); border-radius: 50%; opacity: .13; content: ""; pointer-events: none; }
        .notifications-featured-list { display: grid; gap: var(--cp-space-3); }
        .notification { position: relative; margin: 0; padding: var(--cp-space-6) !important; border-left: .25rem solid transparent !important; transition: border-color .15s ease, box-shadow .15s ease, transform .15s ease; }
        .notification:hover { border-color: var(--cp-brand-teal) !important; box-shadow: 0 .5rem 1.25rem rgb(32 48 46 / 9%); transform: translateY(-1px); }
        .notification.unread { border-left-color: var(--cp-primary) !important; background: var(--cp-surface-alt) !important; }
        .notification-header { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--cp-space-4); }
        .notification-title-wrap { display: flex; align-items: flex-start; gap: .625rem; min-width: 0; }
        .notification-unread-dot { width: .5rem; height: .5rem; flex: 0 0 .5rem; margin-top: .55rem; border-radius: 50%; background: var(--cp-primary); box-shadow: 0 0 0 .25rem color-mix(in srgb, var(--cp-primary) 14%, transparent); }
        .notification h3 { margin: 0; font-size: 1.05rem !important; }
        .notification-status { flex-shrink: 0; }
        .notification-status.unread-status { border-color: color-mix(in srgb, var(--cp-primary) 40%, var(--cp-border)); background: var(--cp-selected); color: var(--cp-primary) !important; }
        .notification-status.read-status { background: transparent; color: var(--cp-muted) !important; }
        .notification-message { margin: var(--cp-space-3) 0 0; color: var(--cp-muted); line-height: 1.6; }
        .notification-footer { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--cp-space-3) var(--cp-space-4); margin-top: var(--cp-space-5); padding-top: var(--cp-space-4); border-top: 1px solid var(--cp-border); }
        .notification-time { display: inline-flex; align-items: center; gap: .4rem; color: var(--cp-muted); font-size: .8125rem; }
        .notification-time .cp-icon { color: var(--cp-primary); }
        .notification-actions { display: flex; flex-wrap: wrap; align-items: center; gap: var(--cp-space-3); }
        .notification-actions form { margin: 0; }
        .notification-link { display: inline-flex; align-items: center; gap: .35rem; font-size: .875rem; font-weight: 700; text-decoration: none; }
        .notification-read-button { min-height: 2.25rem !important; padding: .45rem .75rem !important; }
        .notifications-list { display: grid; gap: var(--cp-space-3); }
        .notifications-empty { margin-top: 0; }
        .notifications-pagination { margin-top: var(--cp-space-6); }
        .notifications-pagination nav { margin: 0; }
        .notifications-pagination svg { max-width: 1rem; }
        .notifications-pagination p { color: var(--cp-muted); }
        .notifications-flash { margin: 0 0 var(--cp-space-6); }
        @media (max-width: 42rem) {
            .notifications-header, .notifications-section-heading { align-items: flex-start; flex-direction: column; }
            .notifications-count { align-self: flex-start; }
            .notifications-filters { margin-block: var(--cp-space-6); }
            .notifications-filter { flex-basis: calc(50% - var(--cp-space-2)); }
            .notification { padding: var(--cp-space-4) !important; }
        }
        @media (max-width: 28rem) {
            .notifications-filter { flex-basis: 100%; }
            .notification-header { gap: var(--cp-space-2); }
            .notification-status { font-size: .75rem; }
            .notification-footer { align-items: flex-start; flex-direction: column; }
        }
    </style>
</head>
<body class="carepulse-authenticated">
    <x-app-navigation />
<main id="main-content" class="notifications-page">
    <div class="notifications-header">
        <x-page-header eyebrow="Your updates" title="Notifications" description="Stay close to the reminders and milestones that matter in your CarePulse journey." />
        <span class="notifications-count"><strong>{{ $unreadCount }}</strong> unread {{ $unreadCount === 1 ? 'notification' : 'notifications' }}</span>
    </div>
    @if (session('status'))
        <p class="notifications-flash flash" role="status">{{ session('status') }}</p>
    @endif
    <nav class="notifications-filters" aria-label="Filter notifications">
        <p class="notifications-filters-label">Show</p>
        @foreach ([
            'all' => ['label' => 'All', 'count' => $totalCount],
            'unread' => ['label' => 'Unread', 'count' => $unreadCount],
            'read' => ['label' => 'Read', 'count' => $readCount],
            'today' => ['label' => 'New today', 'count' => $todayCount],
        ] as $key => $tab)
            <a class="notifications-filter" href="{{ route('notifications.index', ['filter' => $key]) }}" @if ($filter === $key) aria-current="page" @endif>
                {{ $tab['label'] }} <span class="notifications-filter-count">{{ $tab['count'] }}</span>
            </a>
        @endforeach
    </nav>

    <section class="notifications-section" aria-labelledby="new-today-heading">
        <div class="notifications-section-heading">
            <div><p class="eyebrow">A fresh check-in</p><h2 id="new-today-heading">New today</h2><p>Recent updates, reminders and milestones from your CarePulse space.</p></div>
            <span class="badge">{{ $todayNotifications->count() }} {{ $todayNotifications->count() === 1 ? 'update' : 'updates' }}</span>
        </div>
        @if ($todayNotifications->isNotEmpty())
            <div class="notifications-featured">
                <div class="notifications-featured-list">
                    @foreach ($todayNotifications as $notification)
                        @include('notifications.partials.item', ['notification' => $notification, 'featured' => true])
                    @endforeach
                </div>
            </div>
        @else
            <x-empty-state class="notifications-empty" title="No new notifications today" description="You’re all caught up for now. New reminders and updates will appear here." />
        @endif
    </section>

    <section class="notifications-section" aria-labelledby="all-notifications-heading">
        <div class="notifications-section-heading">
            <div><p class="eyebrow">Your notification history</p><h2 id="all-notifications-heading">{{ $filter === 'all' ? 'All notifications' : ucfirst($filter === 'today' ? 'new today' : $filter.' notifications') }}</h2><p>Review your updates in one calm, easy-to-scan timeline.</p></div>
        </div>
        @if ($notifications->isNotEmpty())
            <div class="notifications-list">
                @foreach ($notifications as $notification)
                    @include('notifications.partials.item', ['notification' => $notification])
                @endforeach
            </div>
            <div class="notifications-pagination">{{ $notifications->links() }}</div>
        @else
            <x-empty-state class="notifications-empty" title="{{ $filter === 'all' ? 'No notifications yet' : 'No '.($filter === 'today' ? 'new notifications today' : $filter.' notifications') }}" description="{{ $filter === 'all' ? 'You do not have any notifications yet.' : 'Try another filter to see more of your notification history.' }}" />
        @endif
    </section>
</main>
<x-footer />
</body>
</html>
