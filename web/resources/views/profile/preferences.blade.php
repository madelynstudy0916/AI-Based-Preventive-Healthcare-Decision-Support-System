<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="My Preferences" />
    @include('layouts.partials.assets')
</head>
<body class="carepulse-authenticated">
<x-app-navigation />
<main class="profile-preferences">
    <header class="page-header">
        <div class="eyebrow">Personal preferences</div>
        <h1>My Preferences</h1>
        <p>Your answers are self-reported preferences that can help CarePulse prepare personalised education and support. They are not medical diagnoses.</p>
    </header>

    @if (session('status'))
        <p class="flash" role="status">{{ session('status') }}</p>
    @endif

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
                $selectedOtherRestriction = in_array('other', $selectedDietaryRestrictions, true);
            @endphp
            <fieldset class="form-field checkbox-fieldset" data-dietary-restrictions @if ($errors->has('dietary_restrictions') || $errors->has('dietary_restrictions.*')) aria-invalid="true" @endif>
                <legend>Dietary restrictions</legend>
                <p class="field-help">Choose any that apply.</p>
                <div class="checkbox-list">
                    <input type="hidden" name="dietary_restrictions[]" value="none">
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

                <div class="form-field dietary-other-field" data-dietary-other-field @if (! $selectedOtherRestriction) hidden @endif>
                    <label for="dietary_restriction_other">Please specify</label>
                    <input
                        id="dietary_restriction_other"
                        name="dietary_restriction_other"
                        type="text"
                        value="{{ old('dietary_restriction_other', $user->dietary_restriction_other) }}"
                        maxlength="255"
                        aria-describedby="dietary-restriction-other-help"
                        data-dietary-other-input
                        @if ($errors->has('dietary_restriction_other')) aria-invalid="true" @endif
                    >
                    <span class="field-help" id="dietary-restriction-other-help">This is saved as a self-reported preference/restriction and is not interpreted as a medical condition.</span>
                    @error('dietary_restriction_other') <p class="field-error" id="dietary_restriction_other-error">{{ $message }}</p> @enderror
                </div>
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
                <p id="reminder-description" class="field-help">Send an in-app reminder after your selected number of days without a new saved health record. You can turn this off at any time.</p>
                @error('health_update_reminders_enabled') <p class="field-error" id="health_update_reminders_enabled-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="health_update_reminder_interval_days">Reminder interval</label>
                <select id="health_update_reminder_interval_days" name="health_update_reminder_interval_days" aria-describedby="reminder-description">
                    @foreach (\App\Models\User::HEALTH_UPDATE_REMINDER_INTERVALS as $days)
                        <option value="{{ $days }}" @selected((int) old('health_update_reminder_interval_days', $user->health_update_reminder_interval_days ?? 30) === $days)>{{ $days }} days</option>
                    @endforeach
                </select>
                @error('health_update_reminder_interval_days') <p class="field-error" id="health_update_reminder_interval_days-error">{{ $message }}</p> @enderror
            </div>

            <x-preference-toggle
                name="daily_activity_reminders_enabled"
                label="Daily activity reminders"
                :value="$user->daily_activity_reminders_enabled"
                description="Remind me to make time for general everyday activity."
            />

            <div class="form-field">
                <label for="daily_activity_reminder_time">Preferred daily reminder time (Malaysia time)</label>
                <input id="daily_activity_reminder_time" name="daily_activity_reminder_time" type="time" step="60"
                    value="{{ old('daily_activity_reminder_time', $user->daily_activity_reminder_time) }}"
                    aria-describedby="daily_activity_reminder_time-help{{ $errors->has('daily_activity_reminder_time') ? ' daily_activity_reminder_time-error' : '' }}"
                    @if ($errors->has('daily_activity_reminder_time')) aria-invalid="true" @endif>
                <span class="field-help" id="daily_activity_reminder_time-help">Choose a time when enabling daily reminders. Use 24-hour time, such as 08:30 or 18:45.</span>
                @error('daily_activity_reminder_time') <p class="field-error" id="daily_activity_reminder_time-error" role="alert">{{ $message }}</p> @enderror
            </div>

            <x-preference-toggle
                name="monthly_summaries_enabled"
                label="Monthly health summaries"
                :value="$user->monthly_summaries_enabled"
                description="Notify me when a monthly summary of my saved health information is available."
            />
            <x-preference-toggle
                name="education_notifications_enabled"
                label="Health education updates"
                :value="$user->education_notifications_enabled"
                description="Notify me about published health education that matches my saved preferences."
            />
            @if (config('notifications.routine_delivery_enabled', false))
                <x-preference-toggle
                    name="assessment_followups_enabled"
                    label="Assessment follow-up notices (in app only)"
                    :value="$user->assessment_followups_enabled"
                    description="For future assessments with a saved higher estimated likelihood alert, remind me in CarePulse about seven days later to review the result. This is optional and does not send follow-up emails."
                />
            @endif
        </section>

        <p class="field-help" id="routine-delivery-description">Daily reminders, monthly summaries and education updates are not active yet. Saving preferences does not send a notification.</p>

        <button type="submit">Save preferences</button>
    </form>

</main>
<x-footer />
</body>
</html>
