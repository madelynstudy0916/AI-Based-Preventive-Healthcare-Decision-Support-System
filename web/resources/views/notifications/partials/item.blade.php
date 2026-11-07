@php($isFeatured = $featured ?? false)
<article id="{{ $isFeatured ? 'featured-notification-' : 'notification-' }}{{ $notification->id }}" class="notification {{ $notification->read_at ? '' : 'unread' }}">
    <div class="notification-header">
        <div class="notification-title-wrap">
            @if (! $notification->read_at)<span class="notification-unread-dot" aria-hidden="true"></span>@endif
            <h3>{{ $notification->title }}</h3>
        </div>
        <span class="notification-status status {{ $notification->read_at ? 'read-status' : 'unread-status' }}">{{ $notification->read_at ? 'Read' : 'Unread' }}</span>
    </div>
    <p class="notification-message">{{ $notification->message }}</p>
    <div class="notification-footer">
        <time class="notification-time" datetime="{{ $notification->created_at->toIso8601String() }}"><x-icon name="clock" size="15" /> {{ \App\Support\DisplayTime::format($notification->created_at) }} MYT</time>
        <div class="notification-actions">
            @if ($notification->action_url)
                <a class="notification-link" href="{{ $notification->action_url }}">Open related page <x-icon name="arrow" size="15" /></a>
            @endif
            @if (! $notification->read_at)
                <form method="POST" action="{{ route('notifications.read', $notification) }}">
                    @csrf
                    @method('PATCH')
                    <button class="notification-read-button secondary" type="submit">Mark as read</button>
                </form>
            @endif
        </div>
    </div>
</article>
