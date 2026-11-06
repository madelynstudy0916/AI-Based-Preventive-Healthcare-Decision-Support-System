<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Notifications | {{ config('app.name', 'Laravel') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2f7f4; color: #18332d; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
        main { width: min(100% - 32px, 860px); margin: 0 auto; padding: 34px 0 64px; }
        nav { margin-bottom: 28px; }
        a { color: #18704f; font-weight: 700; text-decoration: none; }
        h1 { margin: 8px 0; font-size: clamp(2rem, 5vw, 2.6rem); letter-spacing: -.04em; }
        p { line-height: 1.55; }
        .muted { color: #62766e; }
        .notification, .empty { margin-top: 14px; padding: 20px; border: 1px solid #dce9e2; border-radius: 14px; background: #fff; }
        .unread { border-left: 5px solid #18704f; background: #f7fbf8; }
        .status { display: inline-block; margin-left: 7px; padding: 3px 8px; border-radius: 99px; background: #e4f3e9; color: #285d49; font-size: .78rem; font-weight: 800; }
        .actions { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; }
        button { min-height: 38px; border: 0; border-radius: 8px; padding: 0 12px; background: #18704f; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .flash { color: #285d49; }
    </style>
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated">
    <x-app-navigation />
<main>
    <x-page-header title="Notifications" description="{{ $unreadCount }} unread notification(s). Notifications and reminders are private to your account." />
    @if (session('status'))
        <p class="flash" role="status">{{ session('status') }}</p>
    @endif
    @forelse ($notifications as $notification)
        <article id="notification-{{ $notification->id }}" class="notification {{ $notification->read_at ? '' : 'unread' }}">
            <h2>{{ $notification->title }} @if (! $notification->read_at)<span class="status">Unread</span>@else<span class="muted">Read</span>@endif</h2>
            <p>{{ $notification->message }}</p>
            <div class="actions">
                @if ($notification->action_url)
                    <a href="{{ $notification->action_url }}">Open related page</a>
                @endif
                @if (! $notification->read_at)
                    <form method="POST" action="{{ route('notifications.read', $notification) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit">Mark as read</button>
                    </form>
                @endif
            </div>
            <p class="muted">{{ \App\Support\DisplayTime::format($notification->created_at) }} Malaysia time (UTC+08:00)</p>
        </article>
    @empty
        <x-empty-state title="No notifications yet" description="You do not have any notifications yet." />
    @endforelse
    {{ $notifications->links() }}
</main>
</body>
</html>
