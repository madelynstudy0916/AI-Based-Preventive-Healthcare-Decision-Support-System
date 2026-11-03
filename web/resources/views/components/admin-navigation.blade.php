<nav class="admin-navigation" aria-label="Administration navigation">
    <x-brand-link :href="route('admin.dashboard')" label="CarePulse admin dashboard" />
    <div class="site-nav-links">
        <a href="{{ route('admin.dashboard') }}" @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif>Admin dashboard</a>
        <a href="{{ route('admin.model-evaluation') }}" @if (request()->routeIs('admin.model-evaluation')) aria-current="page" @endif>Model evaluation</a>
        <a href="{{ route('research.model-evaluation') }}" @if (request()->routeIs('research.model-evaluation')) aria-current="page" @endif>CDC research evaluation</a>
        <a href="{{ route('admin.articles.index') }}" @if (request()->routeIs('admin.articles.*')) aria-current="page" @endif>Education articles</a>
        <a href="{{ route('education.index') }}">View education</a>
    </div>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="button-secondary" type="submit">Sign out</button>
    </form>
</nav>
