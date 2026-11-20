@php
    $groups = [
        'accounts' => [
            'title' => 'Account Management',
            'description' => 'Review registered user accounts and administrator access.',
            'tag' => 'ACCOUNT MANAGEMENT',
            'headline' => 'Keep account information organised.',
            'small' => 'Review basic user account details and manage administrator access where authorised.',
            'active' => request()->routeIs('admin.users.*', 'admin.admins.*'),
            'items' => [
                ['User Management', 'Search and review basic registered user details', 'users', route('admin.users.index'), request()->routeIs('admin.users.*')],
            ],
        ],
        'education' => [
            'title' => 'Education Management',
            'description' => 'Manage educational content and review the published experience.',
            'tag' => 'CONTENT MANAGEMENT',
            'headline' => 'Keep health education clear and well organised.',
            'small' => 'Manage article content and preview the published experience from the admin side.',
            'active' => request()->routeIs('admin.articles.*', 'admin.education.*', 'admin.article-feedback.*'),
            'items' => [
                ['Education articles', 'Create, edit and organise health education articles', 'records', route('admin.articles.index'), request()->routeIs('admin.articles.*')],
                ['Article Feedback', 'Review article ratings and written feedback', 'records', route('admin.article-feedback.index'), request()->routeIs('admin.article-feedback.*')],
                ['View education', 'Preview published education content', 'book', route('admin.education.index'), request()->routeIs('admin.education.*')],
            ],
        ],
        'about' => [
            'title' => 'About CarePulse',
            'description' => 'Explore the research and people behind the project.',
            'tag' => 'SYSTEM INSIGHTS',
            'headline' => 'Understand how CarePulse is built.',
            'small' => 'Review model results, supporting research and project contributors in one place.',
            'active' => request()->routeIs('admin.model-evaluation', 'research.model-evaluation', 'research.recommendation-methodology', 'admin.about-developers'),
            'items' => [
                ['Pima Indian Diabetes Model evaluation', 'Review the performance of the prediction model', 'chart', route('admin.model-evaluation'), request()->routeIs('admin.model-evaluation')],
                ['CDC research evaluation', 'Review the supporting research and dataset analysis', 'records', route('research.model-evaluation'), request()->routeIs('research.model-evaluation')],
                ['Personalised Recommendation Methodology', 'Explore the active rules and a synthetic read-only demonstration', 'book', route('research.recommendation-methodology'), request()->routeIs('research.recommendation-methodology')],
                ['About Developers', 'Yap Ern Tong & Lee Wei Quan', 'shield', route('admin.about-developers'), request()->routeIs('admin.about-developers')],
            ],
        ],
    ];
    $admin = auth()->user();
    $adminInitials = \Illuminate\Support\Str::of($admin?->name ?? 'Admin')->squish()->explode(' ')
        ->take(2)->map(fn ($part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))->implode('');
    if (auth()->user()?->isSuperAdmin()) {
        $groups['accounts']['items'][] = ['Admin Management', 'View and manage administrator accounts', 'shield', route('admin.admins.index'), request()->routeIs('admin.admins.*')];
    }
@endphp

<div class="cp-navigation cp-admin-navigation" data-carepulse-navigation>
    <header class="cp-header">
        <div class="cp-header-inner">
            <a class="cp-brand" href="{{ route('admin.dashboard') }}" aria-label="CarePulse admin dashboard">
                <span class="cp-brand-art"><img src="{{ asset('images/carepulse-logo.png') }}" alt="CarePulse" width="1448" height="1086"></span>
                <span class="cp-brand-name" aria-hidden="true"><span>Care</span><span>Pulse</span></span>
            </a>
            <nav class="cp-desktop-nav" aria-label="Administration navigation">
                <a class="cp-nav-link" href="{{ route('admin.dashboard') }}" @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif>Admin Dashboard</a>
                @foreach ($groups as $key => $group)
                    <button type="button" class="cp-nav-trigger {{ $group['active'] ? 'cp-current' : '' }}" data-cp-panel="cp-admin-menu-{{ $key }}" aria-expanded="false" aria-controls="cp-admin-menu-{{ $key }}">
                        {{ $group['title'] }} <span class="cp-chevron" aria-hidden="true">⌄</span>
                    </button>
                @endforeach
            </nav>
            <div class="header-actions">
                <button type="button" class="cp-icon-button cp-mobile-toggle" data-cp-panel="cp-admin-mobile-nav" aria-label="Toggle admin navigation" aria-expanded="false" aria-controls="cp-admin-mobile-nav">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6H20 M4 12H20 M4 18H20" /></svg>
                </button>
                <button type="button" class="cp-avatar-button" data-cp-panel="cp-admin-account" aria-label="Open account menu" aria-expanded="false" aria-controls="cp-admin-account">
                    <span class="cp-avatar" aria-hidden="true">{{ $adminInitials }}</span><span class="cp-chevron" aria-hidden="true">⌄</span>
                </button>
                <form method="POST" action="{{ route('logout') }}" data-confirm-logout>
                    @csrf
                    <button class="cp-nav-link" type="submit">Sign out</button>
                </form>
            </div>
        </div>
    </header>

    <div class="cp-overlay" data-cp-overlay hidden aria-hidden="true"></div>
    @foreach ($groups as $key => $group)
        <section class="cp-mega-menu" id="cp-admin-menu-{{ $key }}" data-cp-surface hidden aria-labelledby="cp-admin-title-{{ $key }}">
            <div>
                <div class="cp-menu-label">Admin navigation</div>
                <h2 class="cp-menu-title" id="cp-admin-title-{{ $key }}">{{ $group['title'] }}</h2>
                <p class="cp-menu-description">{{ $group['description'] }}</p>
                <div class="cp-menu-list">
                    @foreach ($group['items'] as [$title, $description, $icon, $url, $itemActive])
                        @if ($url)
                            <a class="cp-menu-item" href="{{ $url }}" @if ($itemActive) aria-current="page" @endif>
                                <span class="cp-menu-icon"><x-icon :name="$icon" size="21" /></span>
                                <span class="cp-menu-copy"><span class="cp-menu-item-title">{{ $title }}</span><span class="cp-menu-item-subtitle">{{ $description }}</span></span>
                                <span class="cp-menu-arrow" aria-hidden="true">›</span>
                            </a>
                        @else
                            <div class="cp-menu-item cp-admin-info">
                                <span class="cp-menu-icon"><x-icon :name="$icon" size="21" /></span>
                                <span class="cp-menu-copy"><span class="cp-menu-item-title">{{ $title }}</span><span class="cp-menu-item-subtitle">{{ $description }}</span></span>
                            </div>
                        @endif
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
                @include('components.admin-navigation-art', ['theme' => $key])
            </aside>
        </section>
    @endforeach

    <section class="cp-popover" id="cp-admin-account" data-cp-surface hidden aria-labelledby="cp-admin-account-title">
        <div class="cp-popover-row cp-account-summary">
            <span class="cp-avatar" aria-hidden="true">{{ $adminInitials }}</span>
            <span class="cp-account-copy"><strong id="cp-admin-account-title">{{ $admin?->name }}</strong><span class="cp-notification-text">{{ $admin?->email }}</span></span>
        </div>
        <div class="cp-popover-divider"></div>
        <a class="cp-popover-row" href="{{ route('admin.profile.settings') }}">Admin profile</a>
    </section>

    <nav class="cp-mobile-nav" id="cp-admin-mobile-nav" data-cp-surface hidden aria-label="Mobile administration navigation">
        <div class="cp-mobile-group"><a class="cp-mobile-heading" href="{{ route('admin.dashboard') }}" @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif>Admin Dashboard</a></div>
        @foreach ($groups as $key => $group)
            <div class="cp-mobile-group">
                <button type="button" class="cp-mobile-heading" data-cp-accordion aria-expanded="false" aria-controls="cp-admin-mobile-{{ $key }}">{{ $group['title'] }} <span class="cp-chevron" aria-hidden="true">⌄</span></button>
                <div class="cp-mobile-items" id="cp-admin-mobile-{{ $key }}" hidden>
                    @foreach ($group['items'] as [$title, $description, $icon, $url, $itemActive])
                        @if ($url)
                            <a href="{{ $url }}" @if ($itemActive) aria-current="page" @endif>{{ $title }}<span class="cp-menu-item-subtitle">{{ $description }}</span></a>
                        @else
                            <div class="cp-admin-mobile-info"><span class="cp-menu-item-title">{{ $title }}</span><span class="cp-menu-item-subtitle">{{ $description }}</span></div>
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach
    </nav>
    <x-logout-confirmation />
</div>
