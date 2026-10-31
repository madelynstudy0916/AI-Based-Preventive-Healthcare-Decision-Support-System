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
        h2 { margin: 0 0 12px; font-size: 1.35rem; }
        h3 { margin: 0 0 12px; font-size: 1.1rem; }
        p { line-height: 1.55; }
        .muted { color: #62766e; }
        form, .notice { margin-top: 18px; padding: 24px; border: 1px solid #dce9e2; border-radius: 15px; background: #fff; }
        label { display: block; margin: 18px 0 6px; color: #40564f; font-weight: 700; }
        select, input[type="email"], input[type="password"] { width: 100%; min-height: 44px; border: 1px solid #cbdad2; border-radius: 8px; padding: 8px 10px; color: #18332d; font: inherit; }
        button { margin-top: 22px; border: 0; border-radius: 8px; padding: 11px 16px; background: #18704f; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        input:disabled { background: #edf1ee; color: #62766e; cursor: not-allowed; }
        button:disabled { background: #697b72; cursor: not-allowed; }
        .notice { border-left: 4px solid #52846d; border-radius: 8px; background: #e9f3ed; color: #40564f; font-size: .9rem; }
        .flash { margin-top: 16px; color: #285d49; }
        .error { color: #a33f3f; font-size: .88rem; }
        .email-section { margin-top: 32px; }
    </style>

    @include('layouts.partials.assets')
</head>
<body>
<main>
    <x-app-navigation />

    <h1>My preferences</h1>

    <p class="muted">
        These preferences belong to your signed-in account.
        They do not affect predictions or create a risk category.
    </p>

    <aside class="notice">
        Food and activity preferences are used only to select published general education articles.
        Health-update reminders are optional
        and are sent in-app and by email after your selected interval
        without a new saved health record.
    </aside>

    @if (session('status'))
        <p class="flash" role="status">{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ route('profile.preferences.update') }}">
        @csrf
        @method('PUT')

        <h2>Preferences and reminders</h2>

        <label for="food_pattern">Main food pattern</label>
        <select id="food_pattern" name="food_pattern">
            @foreach ($foodPatterns as $value => $label)
                <option
                    value="{{ $value }}"
                    @selected(old('food_pattern', $user->food_pattern ?? 'no_preference') === $value)
                >{{ $label }}</option>
            @endforeach
        </select>

        @error('food_pattern')
            <p class="error">{{ $message }}</p>
        @enderror

        <label for="movement_interest">Activity you prefer most</label>
        <select id="movement_interest" name="movement_interest">
            @foreach ($movementInterests as $value => $label)
                <option
                    value="{{ $value }}"
                    @selected(old('movement_interest', $user->movement_interest ?? 'no_preference') === $value)
                >{{ $label }}</option>
            @endforeach
        </select>

        @error('movement_interest')
            <p class="error">{{ $message }}</p>
        @enderror

        <label for="health_update_reminders_enabled">
            Health-update reminders
        </label>

        <input type="hidden" name="health_update_reminders_enabled" value="0">
        <input
            id="health_update_reminders_enabled"
            name="health_update_reminders_enabled"
            type="checkbox"
            value="1"
            @checked(old('health_update_reminders_enabled', $user->health_update_reminders_enabled))
            aria-describedby="reminder-description"
        >

        <span id="reminder-description">
            Notify me after this many days without a new saved health record:
        </span>

        <label for="health_update_reminder_interval_days">Reminder interval</label>
        <select
            id="health_update_reminder_interval_days"
            name="health_update_reminder_interval_days"
            aria-describedby="reminder-description"
        >
            @foreach (\App\Models\User::HEALTH_UPDATE_REMINDER_INTERVALS as $days)
                <option
                    value="{{ $days }}"
                    @selected((int) old('health_update_reminder_interval_days', $user->health_update_reminder_interval_days ?? 30) === $days)
                >{{ $days }} days</option>
            @endforeach
        </select>

        @error('health_update_reminder_interval_days')
            <p class="error">{{ $message }}</p>
        @enderror

        @error('health_update_reminders_enabled')
            <p class="error">{{ $message }}</p>
        @enderror

        <h3 class="mt-8">Routine notifications</h3>
        <p class="muted" id="routine-delivery-description">
            Save your choices for daily activity reminders, monthly health summaries and education updates.
            These notifications will become available in a later update. Saving these settings does not send a notification.
            Turn a setting off whenever you no longer want that notification type.
        </p>

        @foreach ([
            'daily_activity_reminders_enabled' => ['Daily activity reminders', 'Remind me to make time for general everyday activity.'],
            'monthly_summaries_enabled' => ['Monthly health summaries', 'Notify me when a monthly summary of my saved health information is available.'],
            'education_notifications_enabled' => ['Health education updates', 'Notify me about published health education that matches my saved preferences.'],
        ] as $preference => [$label, $description])
            <label for="{{ $preference }}">{{ $label }}</label>
            <input type="hidden" name="{{ $preference }}" value="0">
            <input
                id="{{ $preference }}"
                name="{{ $preference }}"
                type="checkbox"
                value="1"
                @checked(old($preference, $user->getAttribute($preference)))
                aria-describedby="{{ $preference }}-description routine-delivery-description"
                @if ($errors->has($preference)) aria-invalid="true" @endif
            >
            <span id="{{ $preference }}-description">{{ $description }}</span>
            @error($preference)
                <p class="error" role="alert">{{ $message }}</p>
            @enderror

            @if ($preference === 'daily_activity_reminders_enabled')
                <x-field
                    name="daily_activity_reminder_time"
                    label="Daily reminder time (Malaysia time)"
                    type="time"
                    :value="$user->daily_activity_reminder_time"
                    help="Use 24-hour time, such as 08:30 or 18:45. Choose a time when enabling daily reminders."
                    step="60"
                    class="w-full"
                />
            @endif
        @endforeach

        <button type="submit">Save preferences</button>
    </form>

    <section class="email-section" aria-labelledby="email-heading">
        <h2 id="email-heading">Change email address</h2>

        <p>
            Current email: <strong>{{ $user->email }}</strong>
        </p>

        <p class="muted">
            First confirm your current CarePulse password.
            This is the password you use to sign in to CarePulse,
            not your email account password.
            An incorrect password will prevent the email change.
        </p>

        <form method="POST" action="{{ route('profile.email.confirm-password') }}">
            @csrf

            <h3>Step 1: Confirm your password</h3>

            <label for="email-change-password">Current CarePulse password</label>
            <input
                id="email-change-password"
                name="password"
                type="password"
                required
                autocomplete="current-password"
                aria-describedby="password-description"
            >

            <p class="muted" id="password-description">
                Confirmation unlocks email changes for five minutes.
            </p>

            @error('password', 'emailPassword')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror

            <button type="submit">
                {{ $emailChangeUnlocked ? 'Confirm password again' : 'Confirm password' }}
            </button>
        </form>

        <form method="POST" action="{{ route('profile.email.update') }}">
            @csrf
            @method('PUT')

            <h3>Step 2: Enter your new email</h3>

            @if ($emailChangeUnlocked)
                <p class="flash" role="status">
                    Password confirmed. You can now enter your new email address.
                </p>
            @else
                <p class="muted">
                    This section is locked. Confirm your password above to continue.
                </p>
            @endif

            <label for="email">New email address</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ old('email', $user->email) }}"
                maxlength="255"
                required
                autocomplete="email"
                aria-describedby="email-description"
                @disabled(! $emailChangeUnlocked)
            >

            @error('email', 'emailUpdate')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror

            <p class="muted" id="email-description">
                Check the address carefully and use an inbox you can access.
                After updating, you must verify the new address before
                continuing to use CarePulse. Your health records and
                preferences will stay with your account.
            </p>

            <button type="submit" @disabled(! $emailChangeUnlocked)>
                Update email address
            </button>
        </form>
    </section>
</main>
</body>
</html>
