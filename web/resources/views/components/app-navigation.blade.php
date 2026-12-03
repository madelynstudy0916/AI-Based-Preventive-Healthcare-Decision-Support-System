@props(['unreadNotificationCount' => null, 'recentNotifications' => null, 'showAssessmentHistory' => true])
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
    $guidePage = match (true) {
        request()->routeIs('home') => 'home',
        request()->routeIs('dashboard') => 'dashboard',
        request()->routeIs('my-health') => 'my-health',
        request()->routeIs('prediction.create', 'prediction.review', 'prediction.review.show') => 'assessment',
        request()->routeIs('prediction.show') => 'results',
        request()->routeIs('recommendations.index') => 'recommendations',
        request()->routeIs('education.index') => 'education',
        request()->routeIs('profile.preferences.edit') => 'reminders',
        default => null,
    };
    $latestGuideResultId = $member->predictionResults()->latest('id')->value('id');
    $guideAssessmentUrl = route('prediction.create');
    $guideTopics = [
        ['home', 'Home', 'Find your way around assessments, health records, recommendations and articles.', route('home')],
        ['dashboard', 'Dashboard', 'Review your latest saved assessment or start a new one.', route('dashboard')],
        ['my-health', 'My Health', 'Record measurements you already have and revisit earlier health records.', route('my-health')],
        ['assessment', 'Health assessment', 'Answer the questionnaire, then review your entries before generating an assessment.', route('prediction.create')],
        ['results', 'Assessment results', 'Understand the saved classification, explanation and related recommendations.', $latestGuideResultId ? route('prediction.show', $latestGuideResultId) : null],
        ['recommendations', 'Personalised recommendations', 'Explore suggested actions and the reasons provided with them.', route('recommendations.index')],
        ['education', 'Educational articles', 'Browse health education topics and open a published article.', route('education.index')],
        ['reminders', 'Reminder preferences', 'Adjust the available reminder preferences and save your changes.', route('profile.preferences.edit').'#reminder-preferences-heading'],
        ['daily-checklist', 'Daily checklist', 'Find the bottom-right checklist and learn how its completion updates.', null],
    ];
    if (! $showAssessmentHistory) {
        $groups['assessments']['items'] = array_values(array_filter($groups['assessments']['items'], fn ($item) => $item[3] !== route('dashboard').'#assessment-history'));
    }
@endphp

<div class="cp-navigation" data-carepulse-navigation data-user-guide data-guide-page="{{ $guidePage ?? '' }}" data-guide-user="{{ $member->getAuthIdentifier() }}" data-guide-assessment-url="{{ $guideAssessmentUrl }}">
    <header class="cp-header">
        <div class="cp-header-inner">
            <a class="cp-brand" href="{{ route('home') }}" aria-label="CarePulse home">
                <span class="cp-brand-art"><img src="{{ asset('images/carepulse-logo.png') }}" alt="CarePulse" width="1448" height="1086"></span>
                <span class="cp-brand-name" aria-hidden="true"><span>Care</span><span>Pulse</span></span>
            </a>
            <nav class="cp-desktop-nav" aria-label="Main navigation" data-guide-target="home-navigation">
                @foreach ($groups as $key => $group)
                    <button type="button" class="cp-nav-trigger {{ $group['active'] ? 'cp-current' : '' }}" data-cp-panel="cp-menu-{{ $key }}" aria-expanded="false" aria-controls="cp-menu-{{ $key }}">
                        {{ $group['title'] }} <span class="cp-chevron" aria-hidden="true">⌄</span>
                    </button>
                @endforeach
            </nav>
            <div class="header-actions">
                <button type="button" class="cp-icon-button cp-mobile-toggle" data-cp-panel="cp-mobile-nav" aria-label="Toggle navigation" aria-expanded="false" aria-controls="cp-mobile-nav" data-guide-target="home-navigation">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6H20 M4 12H20 M4 18H20" /></svg>
                </button>
                <button type="button" class="cp-icon-button cp-user-guide-trigger" data-user-guide-trigger aria-label="User guide" title="User guide" aria-expanded="false" aria-controls="cp-user-guide-panel">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M9.8 9a2.25 2.25 0 1 1 3.8 1.6c-.9.8-1.6 1.1-1.6 2.4M12 16.5h.01" /></svg>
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
    <aside class="cp-user-guide-intro" data-user-guide-intro hidden role="note">
        <p>Need a hand? Open the user guide for a quick walkthrough.</p>
        <button type="button" class="cp-user-guide-close secondary" data-guide-dismiss-intro aria-label="Dismiss user guide introduction">×</button>
    </aside>
    <section class="cp-user-guide-panel" id="cp-user-guide-panel" data-user-guide-panel hidden role="dialog" aria-modal="false" aria-labelledby="cp-user-guide-title">
        <header class="cp-user-guide-panel-heading">
            <h2 id="cp-user-guide-title">User guide</h2>
            <button type="button" class="cp-user-guide-close secondary" data-guide-close-panel aria-label="Close user guide">×</button>
        </header>
        <div data-guide-home-view>
            <button type="button" class="cp-user-guide-option" data-guide-start>
                <span><strong>Guide this page</strong><small>Start a short walkthrough of this page.</small></span><span aria-hidden="true">›</span>
            </button>
            <button type="button" class="cp-user-guide-option" data-guide-browse>
                <span><strong>Browse all guides</strong><small>Choose a walkthrough for another page.</small></span><span aria-hidden="true">›</span>
            </button>
            <p class="cp-user-guide-message" data-guide-no-page hidden>No walkthrough is available for this page yet.</p>
        </div>
        <div data-guide-list-view hidden>
            <button type="button" class="cp-user-guide-back secondary" data-guide-back-to-home>‹ <span>Back to user guide</span></button>
            <p class="cp-user-guide-current-label">Available guides</p>
            <div class="cp-user-guide-topics">
                @foreach ($guideTopics as [$key, $title, $description, $url])
                    <button type="button" class="cp-user-guide-topic secondary" data-guide-topic="{{ $key }}" data-guide-topic-url="{{ $url ?? '' }}" @if ($key === 'results' && ! $url) data-guide-topic-needs-result="true" @endif @if ($key === $guidePage) aria-current="page" @endif>
                        <strong>{{ $title }}</strong><span>{{ $description }}</span>
                        @if ($key === $guidePage)<small class="cp-user-guide-current-indicator">Current page</small>@endif
                    </button>
                @endforeach
            </div>
            <div class="cp-user-guide-prerequisite" data-guide-prerequisite hidden>
                <h3 tabindex="-1" data-guide-prerequisite-title>Assessment results</h3>
                <p>A saved result page shows the model’s classification and output, supporting explanation and limitations, and a route to Personalised Recommendations. The classification supports awareness; it is not a diagnosis or a future disease forecast.</p>
                <p>You can read this introduction now. Open an assessment only if you choose to; this guide will not submit it or create a result.</p>
                <a class="button" href="{{ $guideAssessmentUrl }}">Start a health assessment</a>
            </div>
        </div>
        <p class="cp-user-guide-status" data-guide-status role="status" hidden></p>
    </section>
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
    <nav class="cp-mobile-nav" id="cp-mobile-nav" data-cp-surface hidden aria-label="Mobile navigation" data-guide-target="home-navigation">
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
    <div class="cp-user-guide-overlay" data-user-guide-overlay hidden role="dialog" aria-modal="true" aria-labelledby="cp-guide-step-title" aria-describedby="cp-guide-step-description">
        <div class="cp-user-guide-shade" data-guide-shade="top"></div>
        <div class="cp-user-guide-shade" data-guide-shade="left"></div>
        <div class="cp-user-guide-shade" data-guide-shade="right"></div>
        <div class="cp-user-guide-shade" data-guide-shade="bottom"></div>
        <div class="cp-user-guide-target-blocker" data-guide-target-blocker></div>
        <div class="cp-user-guide-spotlight" data-guide-spotlight aria-hidden="true"></div>
        <section class="cp-user-guide-card" data-guide-card>
            <button type="button" class="cp-user-guide-close cp-user-guide-tour-close secondary" data-guide-close-tour aria-label="Close walkthrough">×</button>
            <div class="cp-user-guide-step-copy" aria-live="polite" aria-atomic="true">
                <p class="cp-user-guide-progress" data-guide-progress></p>
                <h2 id="cp-guide-step-title" tabindex="-1" data-guide-step-title></h2>
                <p id="cp-guide-step-description" data-guide-step-description></p>
            </div>
            <div class="cp-user-guide-controls" data-guide-controls></div>
        </section>
    </div>
    <x-logout-confirmation />
</div>
<x-user-checklist />
