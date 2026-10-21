<nav class="app-navigation" aria-label="Account navigation">
    <x-brand-link :href="route('dashboard')" label="CarePulse dashboard" />
    <div class="site-nav-links">
        @foreach ([
            'dashboard' => ['Dashboard', route('dashboard')],
            'prediction.create' => ['New assessment', route('prediction.create')],
            'health-records.create' => ['Add health update', route('health-records.create')],
            'health-records.index' => ['Health records', route('health-records.index')],
            'health-reports.index' => ['Reports', route('health-reports.index')],
            'education.index' => ['Education', route('education.index')],
            'profile.preferences.edit' => ['Settings', route('profile.preferences.edit')],
            'notifications.index' => ['Notifications', route('notifications.index')],
        ] as $routeName => [$label, $url])
            <a href="{{ $url }}" @if (request()->routeIs($routeName)) aria-current="page" @endif>
                {{ $label }}
                @if ($routeName === 'notifications.index' && ($unreadNotificationCount ?? 0) > 0)
                    <x-badge>{{ $unreadNotificationCount }} unread</x-badge>
                @endif
            </a>
        @endforeach
        @if (auth()->user()?->role === 'admin')
            <a href="{{ route('admin.dashboard') }}">Administration</a>
        @endif
    </div>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="button-secondary" type="submit">Sign out</button>
    </form>
</nav>
