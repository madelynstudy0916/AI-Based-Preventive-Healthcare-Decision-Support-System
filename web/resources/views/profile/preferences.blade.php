@extends('layouts.experience')

@section('title', 'My Preferences')

@section('navigation')
    <x-app-navigation />
@endsection

@section('content')
<div class="preferences-page">
    <x-page-header title="My Preferences" description="Manage your interests and optional notifications for your signed-in account." />

    @if (session('status'))
        <x-alert type="success">{{ session('status') }}</x-alert>
    @endif

    <form class="preferences-form" method="POST" action="{{ route('profile.preferences.update') }}">
        @csrf
        @method('PUT')

        <x-card class="preferences-section" aria-labelledby="personal-preferences-heading">
            <h2 id="personal-preferences-heading">Personal Preferences</h2>
            <p class="muted">Food and activity preferences are used only to select published general education articles. They do not affect predictions or create a risk category.</p>
            <div class="field">
                <label for="food_pattern">Main food pattern</label>
                <select id="food_pattern" name="food_pattern" @if ($errors->has('food_pattern')) aria-invalid="true" aria-describedby="food-pattern-error" @endif>
                    @foreach ($foodPatterns as $value => $label)
                        <option value="{{ $value }}" @selected(old('food_pattern', $user->food_pattern ?? 'no_preference') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('food_pattern')<p class="field-error" id="food-pattern-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="movement_interest">Preferred activity</label>
                <select id="movement_interest" name="movement_interest" @if ($errors->has('movement_interest')) aria-invalid="true" aria-describedby="movement-interest-error" @endif>
                    @foreach ($movementInterests as $value => $label)
                        <option value="{{ $value }}" @selected(old('movement_interest', $user->movement_interest ?? 'no_preference') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('movement_interest')<p class="field-error" id="movement-interest-error" role="alert">{{ $message }}</p>@enderror
            </div>
        </x-card>

        <x-card class="preferences-section" aria-labelledby="health-reminders-heading">
            <h2 id="health-reminders-heading">Health Reminders</h2>
            <x-preference-toggle name="health_update_reminders_enabled" label="Health-update reminders" :value="$user->health_update_reminders_enabled" description="Notify me in-app and by email after my selected interval without a new saved health record." />
            <div class="field">
                <label for="health_update_reminder_interval_days">Reminder interval</label>
                <select id="health_update_reminder_interval_days" name="health_update_reminder_interval_days" @if ($errors->has('health_update_reminder_interval_days')) aria-invalid="true" aria-describedby="reminder-interval-error" @endif>
                    @foreach (\App\Models\User::HEALTH_UPDATE_REMINDER_INTERVALS as $days)
                        <option value="{{ $days }}" @selected((int) old('health_update_reminder_interval_days', $user->health_update_reminder_interval_days ?? 30) === $days)>{{ $days }} days</option>
                    @endforeach
                </select>
                @error('health_update_reminder_interval_days')<p class="field-error" id="reminder-interval-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <x-preference-toggle name="daily_activity_reminders_enabled" label="Daily activity reminders" :value="$user->daily_activity_reminders_enabled" description="Remind me to make time for general everyday activity." />
            <x-field name="daily_activity_reminder_time" label="Preferred daily reminder time (Malaysia time)" type="time" :value="$user->daily_activity_reminder_time" help="Use 24-hour time, such as 08:30 or 18:45. Choose a time when enabling daily reminders." step="60" />
        </x-card>

        <x-card class="preferences-section" aria-labelledby="notification-preferences-heading">
            <h2 id="notification-preferences-heading">Notification Preferences</h2>
            <x-preference-toggle name="monthly_summaries_enabled" label="Monthly health summaries" :value="$user->monthly_summaries_enabled" description="Notify me when a monthly summary of my saved health information is available." />
            <x-preference-toggle name="education_notifications_enabled" label="Health education updates" :value="$user->education_notifications_enabled" description="Notify me about published health education that matches my saved preferences." />
            @if (config('notifications.routine_delivery_enabled', false))
                <x-preference-toggle name="assessment_followups_enabled" label="Assessment follow-up notices (in app only)" :value="$user->assessment_followups_enabled" description="For future assessments with a saved higher estimated likelihood alert, remind me in CarePulse about seven days later to review the result. This is optional and does not send follow-up emails." />
            @endif
        </x-card>

        <p class="field-help" id="routine-delivery-description">Daily reminders, monthly summaries and education updates are coming in a later update. Saving preferences does not send a notification.</p>
        <div class="preferences-actions">
            <button type="submit">Save Preferences</button>
        </div>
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
</div>
@endsection
