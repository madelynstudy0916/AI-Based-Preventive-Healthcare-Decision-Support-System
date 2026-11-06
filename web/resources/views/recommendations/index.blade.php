<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Recommendations | {{ config('app.name', 'Laravel') }}</title>
    @include('layouts.partials.assets')
</head>
<body>
<main>
    <x-app-navigation :unread-notification-count="$unreadNotificationCount" />

    <x-page-header
        eyebrow="Preventive support"
        title="My Recommendations"
        description="Simple, explainable lifestyle guidance based on your saved preferences and your latest saved prototype estimate."
    />

    @if (! $recommendation)
        <x-empty-state
            id="recommendations-empty-heading"
            title="No personalised recommendations yet"
            description="Complete a health assessment first so CarePulse can use your estimated result together with your saved preferences."
        >
            <a class="button" href="{{ route('prediction.create') }}">Start a health assessment</a>
        </x-empty-state>
    @else
        @php
            $snapshot = $recommendation->preferences_snapshot;
            $hasConfiguredPreferences = $snapshot['health_goal'] !== 'no_preference'
                || $snapshot['food_pattern'] !== 'no_preference'
                || $snapshot['movement_interest'] !== 'no_preference'
                || $snapshot['exercise_ability'] !== 'no_preference'
                || $snapshot['dietary_restrictions'] !== ['none'];
            $categoryLabels = [
                'nutrition' => 'Nutrition',
                'physical_activity' => 'Physical Activity',
                'follow_up' => 'Follow-Up',
                'general_wellbeing' => 'General Wellbeing',
            ];
        @endphp

        <section class="panel" aria-labelledby="guidance-heading">
            <div class="section-heading">
                <h2 id="guidance-heading">Personalised Health Guidance</h2>
                <span class="tag">Prototype support · not a diagnosis</span>
            </div>
            <p>Based on your latest assessment from <strong>{{ $prediction->assessment_date->format('j F Y') }}</strong>.</p>
            <p><strong>Saved estimated result:</strong> {{ $prediction->predicted_outcome === 1 ? 'Higher estimated likelihood (1)' : 'Lower estimated likelihood (0)' }}</p>
            <p><strong>Estimated probability of dataset outcome class 1:</strong> {{ number_format($prediction->probability_of_outcome_1 * 100, 1) }}%</p>
            <p class="field-help">This page reuses the existing saved selected-model result. It does not calculate risk independently or create a new risk category.</p>
        </section>

        @if (! $hasConfiguredPreferences)
            <aside class="notice" role="note">
            You have not configured personalisation preferences yet. Update <a href="{{ route('profile.preferences.edit') }}">My Preferences</a> for more tailored guidance. Dietary restrictions and exercise ability are self-reported preferences, not confirmed medical conditions.
            </aside>
        @endif

        @if ($recommendation->items->isEmpty())
            <x-empty-state title="No matching guidance is available yet" description="CarePulse could not find an active rule for this saved result and preference snapshot." />
        @else
            <section class="cards" aria-label="Personalised recommendation cards">
                @foreach ($recommendation->items as $item)
                    <article class="card">
                        <div class="eyebrow">{{ $categoryLabels[$item->category] ?? 'Guidance' }}</div>
                        <h3>{{ $item->title }}</h3>
                        <p>{{ $item->recommendation_text }}</p>
                        <h4>Why this was suggested</h4>
                        <p>{{ $item->explanation }}</p>
                        @if ($item->educationArticle)
                            <a href="{{ route('education.show', $item->educationArticle) }}">Learn more</a>
                        @endif
                    </article>
                @endforeach
            </section>
        @endif

        <p class="notice" role="note">CarePulse provides general preventive health guidance based on your saved preferences and estimated risk result. These suggestions are for health-awareness and educational purposes only and do not constitute a medical diagnosis, treatment plan or substitute for advice from a qualified healthcare professional.</p>
    @endif
</main>
</body>
</html>
