<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Profile &amp; Preferences | {{ config('app.name', 'Laravel') }}</title>
    @include('layouts.partials.assets')
</head>
<body>
<main class="profile-preferences">
    <x-app-navigation />

    <header class="page-header">
        <div class="eyebrow">Account settings</div>
        <h1>My Profile &amp; Preferences</h1>
        <p>Your answers are self-reported preferences that can help CarePulse prepare personalised education and support. They are not medical diagnoses.</p>
    </header>

    @if (session('status'))
        <p class="flash" role="status">{{ session('status') }}</p>
    @endif

    <section class="profile-section panel" aria-labelledby="account-profile-heading">
        <h2 id="account-profile-heading">Account Profile</h2>
        <dl class="profile-details">
            <div>
                <dt>Name</dt>
                <dd>{{ $user->name }}</dd>
            </div>
            <div>
                <dt>Email</dt>
                <dd>{{ $user->email }}</dd>
            </div>
        </dl>
        <p class="field-help">Your email is used for signing in to CarePulse.</p>
    </section>

    <aside class="notice" role="note">
        Food and activity preferences are used only to select published general education articles and general preventive recommendations in the current prototype.
        Dietary restrictions are user-declared preferences or restrictions. They are not treated as confirmed allergies or medical conditions. Exercise ability is self-reported.
    </aside>

    <form class="profile-form panel" method="POST" action="{{ route('profile.preferences.update') }}">
        @csrf
        @method('PUT')

        <section class="profile-section" aria-labelledby="recommendation-preferences-heading">
            <h2 id="recommendation-preferences-heading">Recommendation Preferences</h2>
            <p class="section-intro">Choose the options that best describe what you prefer today.</p>

            <div class="form-field">
                <label for="health_goal">Primary health goal</label>
                <select id="health_goal" name="health_goal" @if ($errors->has('health_goal')) aria-invalid="true" @endif>
                    @foreach ($healthGoals as $value => $label)
                        <option value="{{ $value }}" @selected(old('health_goal', $user->health_goal ?? 'no_preference') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('health_goal') <p class="field-error" id="health_goal-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="food_pattern">Main food pattern</label>
                <select id="food_pattern" name="food_pattern" @if ($errors->has('food_pattern')) aria-invalid="true" @endif>
                    @foreach ($foodPatterns as $value => $label)
                        <option value="{{ $value }}" @selected(old('food_pattern', $user->food_pattern ?? 'no_preference') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('food_pattern') <p class="field-error" id="food_pattern-error">{{ $message }}</p> @enderror
            </div>

            @php
                $selectedDietaryRestrictions = old('dietary_restrictions', $user->dietary_restrictions ?? ['none']);
                $selectedDietaryRestrictions = is_array($selectedDietaryRestrictions) ? $selectedDietaryRestrictions : ['none'];
            @endphp
            <fieldset class="form-field checkbox-fieldset" @if ($errors->has('dietary_restrictions') || $errors->has('dietary_restrictions.*')) aria-invalid="true" @endif>
                <legend>Dietary restrictions</legend>
                <p class="field-help">Choose any that apply.</p>
                <div class="checkbox-list">
                    @foreach ($dietaryRestrictions as $value => $label)
                        <label class="checkbox-option" for="dietary_restriction_{{ $value }}">
                            <input
                                id="dietary_restriction_{{ $value }}"
                                name="dietary_restrictions[]"
                                type="checkbox"
                                value="{{ $value }}"
                                @checked(in_array($value, $selectedDietaryRestrictions, true))
                            >
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                @error('dietary_restrictions') <p class="field-error" id="dietary_restrictions-error">{{ $message }}</p> @enderror
                @error('dietary_restrictions.*') <p class="field-error" id="dietary_restrictions-item-error">{{ $message }}</p> @enderror
            </fieldset>

            <div class="form-field">
                <label for="movement_interest">Activity you prefer most</label>
                <select id="movement_interest" name="movement_interest" @if ($errors->has('movement_interest')) aria-invalid="true" @endif>
                    @foreach ($movementInterests as $value => $label)
                        <option value="{{ $value }}" @selected(old('movement_interest', $user->movement_interest ?? 'no_preference') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('movement_interest') <p class="field-error" id="movement_interest-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="exercise_ability">Exercise ability / activity level</label>
                <select id="exercise_ability" name="exercise_ability" @if ($errors->has('exercise_ability')) aria-invalid="true" @endif>
                    @foreach ($exerciseAbilities as $value => $label)
                        <option value="{{ $value }}" @selected(old('exercise_ability', $user->exercise_ability ?? 'no_preference') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('exercise_ability') <p class="field-error" id="exercise_ability-error">{{ $message }}</p> @enderror
            </div>
        </section>

        <section class="profile-section" aria-labelledby="reminder-preferences-heading">
            <h2 id="reminder-preferences-heading">Reminder Preferences</h2>
            <div class="reminder-option">
                <input type="hidden" name="health_update_reminders_enabled" value="0">
                <label class="checkbox-option" for="health_update_reminders_enabled">
                    <input
                        id="health_update_reminders_enabled"
                        name="health_update_reminders_enabled"
                        type="checkbox"
                        value="1"
                        @checked(old('health_update_reminders_enabled', $user->health_update_reminders_enabled))
                        aria-describedby="reminder-description"
                    >
                    <span>Health-update reminders</span>
                </label>
                <p id="reminder-description" class="field-help">Send an in-app reminder after {{ config('health_reminders.interval_days') }} days without a new saved health record. You can turn this off at any time.</p>
                @error('health_update_reminders_enabled') <p class="field-error" id="health_update_reminders_enabled-error">{{ $message }}</p> @enderror
            </div>
        </section>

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