<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My preferences | {{ config('app.name', 'Laravel') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2f7f4; color: #18332d; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
        main { width: min(100% - 32px, 760px); margin: 0 auto; padding: 34px 0 64px; }
        nav { margin-bottom: 30px; }
        a { color: #18704f; font-weight: 700; text-decoration: none; }
        h1 { margin: 8px 0; font-size: clamp(2rem, 5vw, 2.6rem); letter-spacing: -.04em; }
        p { line-height: 1.55; }
        .muted { color: #62766e; }
        form, .notice { margin-top: 18px; padding: 24px; border: 1px solid #dce9e2; border-radius: 15px; background: #fff; }
        label { display: block; margin: 18px 0 6px; color: #40564f; font-weight: 700; }
        select { width: 100%; min-height: 44px; border: 1px solid #cbdad2; border-radius: 8px; padding: 8px 10px; color: #18332d; font: inherit; }
        button { margin-top: 22px; border: 0; border-radius: 8px; padding: 11px 16px; background: #18704f; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .notice { border-left: 4px solid #52846d; border-radius: 8px; background: #e9f3ed; color: #40564f; font-size: .9rem; }
        .flash { margin-top: 16px; color: #285d49; }
        .error { color: #a33f3f; font-size: .88rem; }
    </style>
</head>
<body>
<main>
    <nav aria-label="Account navigation">
        <a href="{{ route('dashboard') }}">← Dashboard</a>
    </nav>
    <h1>My preferences</h1>
    <p class="muted">These preferences belong to your signed-in account. They do not affect predictions or create a risk category.</p>

    <aside class="notice">Food and activity preferences are used only to select published general education articles. Health-update reminders are in-app only, can be turned off below, and are due after the configured interval without a new saved health record.</aside>

    @if (session('status'))
        <p class="flash" role="status">{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ route('profile.preferences.update') }}">
        @csrf
        @method('PUT')

        <label for="food_pattern">Main food pattern</label>
        <select id="food_pattern" name="food_pattern">
            @foreach ($foodPatterns as $value => $label)
                <option value="{{ $value }}" @selected(old('food_pattern', $user->food_pattern ?? 'no_preference') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('food_pattern') <p class="error">{{ $message }}</p> @enderror

        <label for="movement_interest">Activity you prefer most</label>
        <select id="movement_interest" name="movement_interest">
            @foreach ($movementInterests as $value => $label)
                <option value="{{ $value }}" @selected(old('movement_interest', $user->movement_interest ?? 'no_preference') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('movement_interest') <p class="error">{{ $message }}</p> @enderror

        <label for="health_update_reminders_enabled">Health-update reminders</label>
        <input type="hidden" name="health_update_reminders_enabled" value="0">
        <input
            id="health_update_reminders_enabled"
            name="health_update_reminders_enabled"
            type="checkbox"
            value="1"
            @checked(old('health_update_reminders_enabled', $user->health_update_reminders_enabled))
            aria-describedby="reminder-description"
        >
        <span id="reminder-description">Send an in-app reminder after {{ config('health_reminders.interval_days') }} days without a new saved health record.</span>
        @error('health_update_reminders_enabled') <p class="error">{{ $message }}</p> @enderror

        <button type="submit">Save preferences</button>
    </form>
</main>
</body>
</html>
