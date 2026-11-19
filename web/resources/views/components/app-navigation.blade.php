@props(['unreadNotificationCount' => null, 'recentNotifications' => null, 'plainAssessmentHistory' => false])
@php
    $member = auth()->user();
    $unread = $unreadNotificationCount ?? $member->inAppNotifications()->whereNull('read_at')->count();
    $recentNotifications ??= $member->inAppNotifications()->latest()->latest('id')->limit(4)->get();
    $initials = \Illuminate\Support\Str::of($member->name)->squish()->explode(' ')
        ->take(2)->map(fn ($part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))->implode('');
    $groups = [
        'dashboard' => [
            'title' => 'Dashboard',
            'description' => 'Your personal health overview and insights.',
            'tag' => 'Your health journey',
            'headline' => 'Your health, your journey, all in one place.',
            'small' => 'Start with your personal overview or explore deeper insights into your health progress.',
            'active' => request()->routeIs('home', 'dashboard'),
            'items' => [
                ['Home', 'Return to your personalised welcome page and health journey overview.', 'home', route('home'), request()->routeIs('home')],
                ['Detailed Dashboard', 'Explore your health indicators, assessment results and historical trends.', 'chart', route('dashboard'), request()->routeIs('dashboard')],
            ],
        ],
        'health' => [
            'title' => 'My Health',
            'description' => 'Review your overview, calendar and health updates.',
            'tag' => 'Health management',
            'headline' => 'A clearer picture of your health.',
            'small' => 'Keep records organised and review changes over time.',
            'active' => request()->routeIs('my-health', 'health-records.*', 'health-trends', 'health-calendar'),
            'items' => [
                ['My Health', 'Review your overview, calendar and health updates', 'heart', route('my-health')],
                ['Health indicator trends', 'Review measurements over time', 'chart', route('health-trends')],
            ],
        ],
        'assessments' => [
            'title' => 'Assessments',
            'description' => 'Start an assessment and understand past results.',
            'tag' => 'Risk awareness',
            'headline' => 'Understand estimated risk, not just a number.',
            'small' => 'Predictions are for awareness and do not replace professional medical advice.',
            'active' => request()->routeIs('prediction.*'),
            'items' => [
                ['New assessment', 'Start a new health assessment', 'pulse', route('prediction.create')],
                ['Latest assessment result', 'Review the latest record and available result', 'heart', route('dashboard').'#latest-assessment-result'],
                ['Assessment history', 'Access previous assessments', 'clock', route('dashboard').'#assessment-history'],
                [$plainAssessmentHistory ? 'Past assessment summaries' : 'CDC score history', $plainAssessmentHistory ? 'Review saved assessment summaries by date' : 'Review dated CDC classifications and experimental scores', 'chart', route('dashboard').'#assessment-history'],
            ],
        ],
        'guidance' => [
            'title' => 'Guidance',
            'description' => 'Health education and preventive support.',
            'tag' => 'Learning & support',
            'headline' => 'Small steps towards informed decisions.',
            'small' => 'Explore health education and personalised guidance.',
            'active' => request()->routeIs('education.*'),
            'items' => [
                ['Health education', 'Browse educational articles', 'book', route('education.index')],
                ['Personalised recommendations', 'View your personalised recommendations', 'heart', route('recommendations.index')],
            ],
        ],
        'reports' => [
            'title' => 'Reports',
            'description' => 'Useful summaries of your health journey.',
            'tag' => 'Reporting & follow-up',
            'headline' => 'Your health information, thoughtfully summarised.',
            'small' => 'Review your records and estimated risk results.',
            'active' => request()->routeIs('health-reports.*'),
            'items' => [
                ['Generate Report', 'Choose a date range to create a concise summary', 'plus', route('health-reports.index').'#date-range-heading'],
                ['Report History', 'Review reports saved to your account', 'clock', route('health-reports.history')],
            ],
        ],
    ];
@endphp

<div class="cp-navigation" data-carepulse-navigation>
    <header class="cp-header">
        <div class="cp-header-inner">
            <a class="cp-brand" href="{{ route('home') }}" aria-label="CarePulse home">
                <span class="cp-brand-art"><img src="{{ asset('images/carepulse-logo.png') }}" alt="CarePulse" width="1448" height="1086"></span>
                <span class="cp-brand-name" aria-hidden="true"><span>Care</span><span>Pulse</span></span>
            </a>
            <nav class="cp-desktop-nav" aria-label="Main navigation">
                @foreach ($groups as $key => $group)
                    <button type="button" class="cp-nav-trigger {{ $group['active'] ? 'cp-current' : '' }}" data-cp-panel="cp-menu-{{ $key }}" aria-expanded="false" aria-controls="cp-menu-{{ $key }}">
                        {{ $group['title'] }} <span class="cp-chevron" aria-hidden="true">⌄</span>
                    </button>
                @endforeach
            </nav>
            <div class="header-actions">
                <button type="button" class="cp-icon-button cp-mobile-toggle" data-cp-panel="cp-mobile-nav" aria-label="Toggle navigation" aria-expanded="false" aria-controls="cp-mobile-nav">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6H20 M4 12H20 M4 18H20" /></svg>
                </button>
                <button type="button" class="cp-icon-button" data-cp-panel="cp-notifications" aria-label="Notifications, {{ $unread }} unread" aria-expanded="false" aria-controls="cp-notifications">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" /></svg>
                    @if ($unread > 0)<span class="cp-unread-count" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
                </button>
                <button type="button" class="cp-avatar-button" data-cp-panel="cp-account" aria-label="Account menu for {{ $member->name }}" aria-expanded="false" aria-controls="cp-account">
                    <span class="cp-avatar" aria-hidden="true">{{ $initials }}</span><span class="cp-chevron" aria-hidden="true">⌄</span>
                </button>
            </div>
        </div>
    </header>
    <div class="cp-overlay" data-cp-overlay hidden aria-hidden="true"></div>
    @foreach ($groups as $key => $group)
        <section class="cp-mega-menu" id="cp-menu-{{ $key }}" data-cp-surface hidden aria-labelledby="cp-menu-title-{{ $key }}">
            <div>
                <div class="cp-menu-label">Quick navigation</div>
                <h2 class="cp-menu-title" id="cp-menu-title-{{ $key }}">{{ $group['title'] }}</h2>
                <p class="cp-menu-description">{{ $group['description'] }}</p>
                <div class="cp-menu-list">
                    @foreach ($group['items'] as $item)
                        @php([$title, $description, $icon, $url] = $item)
                        <a class="cp-menu-item" href="{{ $url }}"@if ($item[4] ?? false) aria-current="page" @endif>
                            <span class="cp-menu-icon"><x-icon :name="$icon" size="21" /></span>
                            <span class="cp-menu-copy"><span class="cp-menu-item-title">{{ $title }}</span><span class="cp-menu-item-subtitle">{{ $description }}</span></span>
                            <span class="cp-menu-arrow" aria-hidden="true">›</span>
                        </a>
                    @endforeach
                </div>
            </div>
            <aside class="cp-menu-art">
                <button type="button" class="cp-mega-close" data-cp-close aria-label="Close {{ $group['title'] }} menu">×</button>
                <div class="cp-art-copy">
                    <div class="cp-art-tag">{{ $group['tag'] }}</div>
                    <div class="cp-art-headline">{{ $group['headline'] }}</div>
                    <p class="cp-art-small">{{ $group['small'] }}</p>
                </div>
                @if ($key === 'dashboard')
                    <svg class="cp-art-image cp-dashboard-art-image" viewBox="0 0 260 220" fill="none" aria-hidden="true">
                        <rect x="27" y="28" width="206" height="158" rx="21" fill="white" fill-opacity=".84" stroke="#D1EAE4" />
                        <circle cx="48" cy="49" r="5" fill="#80C5B5" />
                        <rect x="60" y="45" width="78" height="8" rx="4" fill="#D5EBE5" />
                        <rect x="45" y="67" width="112" height="46" rx="12" fill="#EAF6F2" />
                        <path d="M55 91h17l8-13 10 25 10-19 8 8h38" stroke="#3B938A" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" />
                        <rect x="45" y="124" width="112" height="45" rx="11" fill="#F2F8FC" />
                        <path d="M57 157v-10m16 10v-16m16 16v-8m16 8v-22m16 22v-13" stroke="#7FAFD0" stroke-width="5" stroke-linecap="round" />
                        <path d="M174 100a25 25 0 1 1 0 1" stroke="#D8E9E6" stroke-width="8" stroke-linecap="round" />
                        <path d="M174 75a25 25 0 0 1 23 35" stroke="#55A99A" stroke-width="8" stroke-linecap="round" />
                        <circle cx="204" cy="57" r="14" fill="#DDEFF7" />
                        <path d="M204 51v12m-6-6h12" stroke="#568FB4" stroke-width="2.5" stroke-linecap="round" />
                        <circle cx="180" cy="157" r="5" fill="#80C5B5" />
                        <circle cx="207" cy="145" r="4" fill="#9AC8E2" />
                    </svg>
                @else
                    <svg class="cp-art-image" viewBox="0 0 260 220" fill="none" aria-hidden="true">
                        <rect x="25" y="30" width="202" height="151" rx="22" fill="white" fill-opacity=".8" stroke="#D1EAE4" />
                        <path d="M50 110h28l12-30 19 65 16-46 11 11h60" stroke="#3B938A" stroke-width="7" stroke-linecap="round" stroke-linejoin="round" />
                        <circle cx="195" cy="60" r="19" fill="#BCE4D7" /><path d="M188 60h14M195 53v14" stroke="#358C80" stroke-width="3" stroke-linecap="round" />
                        <circle cx="49" cy="164" r="7" fill="#9AC8E2" /><circle cx="202" cy="167" r="5" fill="#80C5B5" />
                    </svg>
                @endif
            </aside>
        </section>
    @endforeach
    <section class="cp-popover" id="cp-notifications" data-cp-surface hidden aria-labelledby="cp-notifications-title">
        <h2 id="cp-notifications-title">Notifications</h2>
        <p>{{ $unread }} unread notification(s)</p>
        <div class="cp-popover-divider"></div>
        @forelse ($recentNotifications as $notification)
            <a class="cp-popover-row" href="{{ route('notifications.index').'#notification-'.$notification->id }}">
                <span class="cp-notification-copy"><strong>{{ $notification->title }}</strong><span class="cp-notification-text">{{ $notification->message }}</span><time class="cp-notification-text" datetime="{{ $notification->created_at->toIso8601String() }}">{{ \App\Support\DisplayTime::format($notification->created_at) }} MYT</time></span>
                @if (! $notification->read_at)<span class="cp-notification-new">Unread</span>@endif
            </a>
        @empty
            <p>No notifications yet.</p>
        @endforelse
        <div class="cp-popover-divider"></div>
        <a class="cp-popover-row" href="{{ route('notifications.index') }}">View all notifications <x-icon name="arrow" size="16" /></a>
    </section>
    <section class="cp-popover" id="cp-account" data-cp-surface hidden aria-labelledby="cp-account-title">
        <div class="cp-popover-row cp-account-summary">
            <span class="cp-avatar" aria-hidden="true">{{ $initials }}</span>
            <span class="cp-account-copy"><strong id="cp-account-title">{{ $member->name }}</strong><span class="cp-notification-text">{{ $member->email }}</span></span>
        </div>
        <div class="cp-popover-divider"></div>
        <a class="cp-popover-row" href="{{ route('profile.settings.edit') }}">Settings</a>
        <a class="cp-popover-row" href="{{ route('profile.preferences.edit').'#reminder-preferences-heading' }}">Reminder preferences</a>
        <div class="cp-popover-divider"></div>
        <form method="POST" action="{{ route('logout') }}" data-confirm-logout>
            @csrf
            <button type="submit" class="cp-popover-row cp-sign-out">Sign out</button>
        </form>
    </section>
    <nav class="cp-mobile-nav" id="cp-mobile-nav" data-cp-surface hidden aria-label="Mobile navigation">
        @foreach ($groups as $key => $group)
            <div class="cp-mobile-group">
                <button type="button" class="cp-mobile-heading {{ $group['active'] ? 'cp-current' : '' }}" data-cp-accordion aria-expanded="false" aria-controls="cp-mobile-{{ $key }}">{{ $group['title'] }} <span class="cp-chevron" aria-hidden="true">⌄</span></button>
                <div class="cp-mobile-items" id="cp-mobile-{{ $key }}" hidden>
                    @foreach ($group['items'] as $item)
                        <a href="{{ $item[3] }}"@if ($item[4] ?? false) aria-current="page" @endif>{{ $item[0] }}</a>
                    @endforeach
                </div>
            </div>
        @endforeach
    </nav>
    <x-logout-confirmation />
</div>
