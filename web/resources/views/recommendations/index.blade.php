<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Personalised Recommendations" />
    @include('layouts.partials.assets')
    <style>
        .recommendations-page { --rec-ink: var(--cp-text, #20302e); --rec-muted: var(--cp-muted, #596763); --rec-border: var(--cp-border, #dce5e1); --rec-surface: var(--cp-surface, #fff); --rec-soft: var(--cp-surface-alt, #f4f8f5); --rec-teal: var(--cp-primary, #32756f); width: min(calc(100% - 2rem), 75rem); margin: 0 auto; padding: 2rem 0 3rem; color: var(--rec-ink); }
        .recommendations-page *, .recommendations-page *::before, .recommendations-page *::after { box-sizing: border-box; }
        .recommendations-page a { color: var(--rec-teal); }
        .recommendations-page a:focus-visible, .recommendations-page button:focus-visible, .recommendations-page summary:focus-visible { outline: 3px solid var(--cp-focus, #5580ac); outline-offset: 3px; }
        .rec-intro { display: flex; justify-content: space-between; align-items: end; gap: 1.5rem; margin-bottom: 1.5rem; }
        .rec-intro-copy { max-width: 48rem; }
        .rec-eyebrow { margin: 0 0 .5rem; color: var(--rec-teal); font-size: .75rem; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
        .rec-intro h1 { margin: 0; font-size: clamp(2rem, 4vw, 2.65rem) !important; line-height: 1.12 !important; letter-spacing: -.035em !important; }
        .rec-intro .rec-lead { margin: .65rem 0 0; color: var(--rec-muted); font-size: 1.05rem; line-height: 1.55; }
        .rec-intro .rec-editorial { margin: .3rem 0 0; color: var(--rec-teal); font-weight: 700; }
        .rec-link-button, .rec-primary-link { display: inline-flex; min-height: 2.75rem; align-items: center; justify-content: center; gap: .4rem; border: 1px solid var(--rec-teal); border-radius: .6rem; padding: .65rem 1rem; background: var(--rec-surface); color: var(--rec-teal) !important; font-weight: 750; text-align: center; text-decoration: none; }
        .rec-primary-link { background: var(--rec-teal); color: #fff !important; }
        .rec-overview { display: grid; grid-template-columns: minmax(0, 1.8fr) minmax(16rem, .72fr); gap: 1rem; margin-bottom: .8rem; }
        .rec-panel { min-width: 0; border: 1px solid var(--rec-border); border-radius: 1rem; padding: clamp(1rem, 2.2vw, 1.5rem); background: var(--rec-surface); box-shadow: 0 .25rem 1rem rgb(32 48 46 / 5%); }
        .rec-feature { display: flex; flex-direction: column; justify-content: center; align-items: flex-start; min-height: 12rem; background: linear-gradient(115deg, color-mix(in srgb, var(--cp-success-bg, #e8f3f0) 75%, white), var(--rec-surface)); }
        .rec-feature h2 { margin: .4rem 0; font-size: clamp(1.3rem, 2.5vw, 1.9rem) !important; line-height: 1.2 !important; }
        .rec-feature p { max-width: none; margin: .35rem 0 1rem; color: var(--rec-muted); line-height: 1.55; }
        .rec-kicker { display: inline-flex; border-radius: 999px; padding: .3rem .65rem; background: var(--rec-surface); color: var(--rec-teal); font-size: .8rem; font-weight: 750; }
        .rec-context h2 { margin: 0 0 .75rem; font-size: 1.2rem; }
        .rec-context-date { margin: 0 0 .7rem; border-radius: .6rem; padding: .75rem; background: var(--rec-soft); font-weight: 750; }
        .rec-context > p, .rec-context details p { color: var(--rec-muted); line-height: 1.5; }
        .rec-context .rec-link-button { width: 100%; }
        .rec-model-details { margin-top: .75rem; border-top: 1px solid var(--rec-border); padding-top: .7rem; }
        .rec-model-details summary, .rec-why summary { min-height: 2.5rem; padding: .55rem 0; color: var(--rec-teal); font-weight: 750; cursor: pointer; }
        .rec-model-details p { margin: .45rem 0; font-size: .9rem; }
        .rec-prototype-note { margin: .7rem 0 0; color: var(--rec-muted); font-size: .85rem; line-height: 1.45; }
        .rec-layout { display: grid; grid-template-columns: minmax(0, 2fr) minmax(14rem, .78fr); align-items: start; gap: 1.25rem; margin-top: 2rem; }
        .rec-main-column { min-width: 0; }
        .rec-section-heading { display: flex; justify-content: space-between; align-items: end; gap: 1rem; margin-bottom: 1rem; }
        .rec-section-heading h2, .rec-education-heading h2 { margin: 0; font-size: clamp(1.5rem, 3vw, 1.9rem) !important; line-height: 1.2 !important; }
        .rec-section-heading p { flex: 1 1 20rem; min-width: 0; max-width: none; margin: .35rem 0 0; color: var(--rec-muted); }
        .rec-count { color: var(--rec-muted); font-size: .9rem; white-space: nowrap; }
        .rec-filters { display: flex; flex-wrap: wrap; gap: .5rem; margin: 0 0 1rem; }
        button.rec-filter { min-height: 2.75rem !important; border: 1px solid var(--rec-border) !important; border-radius: .6rem !important; padding: .55rem .85rem !important; background: var(--rec-surface) !important; color: var(--rec-ink) !important; font: inherit !important; font-size: .875rem !important; cursor: pointer; }
        button.rec-filter[aria-pressed="true"] { border-color: var(--rec-teal) !important; background: var(--rec-teal) !important; color: #fff !important; }
        .rec-filter-count { margin-left: .25rem; opacity: .85; }
        .rec-results-status { min-height: 1.25rem; margin: -.5rem 0 .8rem; color: var(--rec-muted); font-size: .85rem; }
        .rec-card-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .8rem; }
        .rec-card { --rec-accent: #6c9b85; min-width: 0; border: 1px solid var(--rec-border); border-top: 3px solid var(--rec-accent); border-radius: .9rem; padding: 1rem; background: var(--rec-surface); box-shadow: 0 .2rem .8rem rgb(32 48 46 / 4%); }
        .rec-card[data-category="nutrition"] { --rec-accent: #c57b50; }
        .rec-card[data-category="physical_activity"] { --rec-accent: #4b927a; }
        .rec-card[data-category="general_wellbeing"] { --rec-accent: #5580ac; }
        .rec-card[data-category="follow_up"] { --rec-accent: #74828a; }
        .rec-card--feature { grid-column: 1 / -1; background: linear-gradient(145deg, color-mix(in srgb, var(--rec-accent) 6%, white), var(--rec-surface) 65%); }
        .rec-card-topline { display: flex; align-items: center; gap: .55rem; margin-bottom: .55rem; }
        .rec-category-icon { display: grid; width: 2.25rem; height: 2.25rem; flex: 0 0 auto; place-items: center; border-radius: .65rem; background: color-mix(in srgb, var(--rec-accent) 15%, white); color: var(--rec-accent); font-weight: 850; }
        .rec-category-label { color: var(--rec-ink); font-size: .74rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
        .rec-card h3 { margin: .35rem 0; font-size: 1.12rem !important; line-height: 1.32 !important; overflow-wrap: anywhere; }
        .rec-card--feature h3 { font-size: 1.3rem !important; }
        .rec-guidance { margin: .45rem 0 .7rem; line-height: 1.6; overflow-wrap: anywhere; white-space: pre-line; }
        .rec-card .rec-article-link { display: inline-block; margin: .2rem 0 .45rem; font-weight: 700; }
        .rec-why { border-top: 1px solid var(--rec-border); margin-top: .55rem; }
        .rec-why summary { color: var(--rec-ink); }
        .rec-why p { margin: .1rem 0 0; color: var(--rec-muted); line-height: 1.55; white-space: pre-line; overflow-wrap: anywhere; }
        .rec-sidebar { display: grid; gap: .8rem; }
        .rec-sidebar-card { border: 1px solid var(--rec-border); border-radius: .9rem; padding: 1rem; background: var(--rec-soft); }
        .rec-sidebar-card h3, .rec-education-panel h3 { margin: 0 0 .5rem; font-size: 1.15rem !important; line-height: 1.3 !important; }
        .rec-sidebar-card p { margin: .4rem 0; color: var(--rec-muted); line-height: 1.55; }
        .rec-preference-chips { display: flex; flex-wrap: wrap; gap: .4rem; margin: .7rem 0; padding: 0; list-style: none; }
        .rec-preference-chips li { border: 1px solid var(--rec-border); border-radius: 999px; padding: .3rem .6rem; background: var(--rec-surface); font-size: .8rem; }
        .rec-education { margin-top: 2rem; border-top: 1px solid var(--rec-border); padding-top: 1.5rem; }
        .rec-education-heading { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: .8rem; }
        .rec-education-heading p { flex: 1 1 20rem; min-width: 0; max-width: none; margin: .25rem 0 0; color: var(--rec-muted); }
        .rec-education-panel { display: flex; align-items: center; justify-content: space-between; gap: 1rem; border: 1px solid var(--rec-border); border-radius: .9rem; padding: 1.2rem; background: linear-gradient(110deg, var(--rec-soft), var(--rec-surface)); }
        .rec-education-panel > div { flex: 1 1 auto; min-width: 0; }
        .rec-education-panel h3 { margin-bottom: .35rem; }
        .rec-education-panel p { margin: 0; color: var(--rec-muted); line-height: 1.5; }
        .recommendations-page .rec-education-panel .rec-primary-link { flex: 0 0 auto; white-space: nowrap; }
        .rec-safety-notice { width: 100%; margin: 1.2rem 0 0; border-left: 4px solid var(--rec-teal); border-radius: .25rem .7rem .7rem .25rem; padding: .85rem 1rem; background: var(--rec-soft); color: var(--rec-muted); }
        .rec-safety-notice p { max-width: none; margin: 0; color: inherit; line-height: 1.55; }
        .rec-empty-overview { background: linear-gradient(120deg, var(--rec-soft), var(--rec-surface)); }
        .rec-empty-recommendations { margin-top: 1.2rem; }
        @media (max-width: 58rem) { .rec-layout { grid-template-columns: minmax(0, 1fr); } .rec-sidebar { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 46rem) { .rec-intro { align-items: flex-start; flex-direction: column; } .rec-overview { grid-template-columns: minmax(0, 1fr); } .rec-context { order: 2; } .rec-card-grid { grid-template-columns: minmax(0, 1fr); } .rec-card--feature { grid-column: auto; } .rec-sidebar { grid-template-columns: minmax(0, 1fr); } .rec-section-heading, .rec-education-heading, .rec-education-panel { align-items: flex-start; flex-direction: column; } .rec-section-heading p, .rec-education-heading p { flex: 0 1 auto; } .recommendations-page .rec-education-panel .rec-primary-link { align-self: flex-start; } .rec-count { white-space: normal; } }
        @media (max-width: 22rem) { .recommendations-page { width: min(calc(100% - 1.25rem), 75rem); } .rec-panel, .rec-card, .rec-sidebar-card { padding: .85rem; } .rec-link-button, .rec-primary-link { width: 100%; } }
        @media (prefers-reduced-motion: no-preference) { .rec-card, .rec-filter { transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease; } .rec-card:hover { box-shadow: 0 .35rem 1rem rgb(32 48 46 / 8%); } }
        @media print { .recommendations-page { width: 100%; padding: 0; } .rec-intro .rec-link-button, .rec-filters, .rec-results-status, .rec-sidebar, .rec-education-panel a { display: none !important; } .rec-layout, .rec-overview { display: block; } .rec-panel, .rec-card, .rec-education-panel { break-inside: avoid; box-shadow: none; margin-bottom: .6rem; } .rec-model-details > *, .rec-why > * { display: block !important; } .rec-model-details summary, .rec-why summary { list-style: none; } [data-rec-cards] > [hidden] { display: block !important; } .rec-safety-notice { break-inside: avoid; } }
    </style>
</head>
<body class="carepulse-experience carepulse-authenticated">
<a class="skip-link" href="#main-content">Skip to content</a>
<x-app-navigation :unread-notification-count="$unreadNotificationCount" />
<main id="main-content" class="experience-main">

    @php
        $items = $recommendation?->items ?? collect();
        $snapshot = $recommendation?->preferences_snapshot ?? [];
        $categoryLabels = [
            'nutrition' => 'Nutrition',
            'physical_activity' => 'Physical activity',
            'follow_up' => 'Follow-up',
            'general_wellbeing' => 'General wellbeing',
        ];
        $categories = $items->filter(fn ($item) => is_string($item->category) && trim($item->category) !== '')
            ->groupBy(fn ($item) => $item->category)
            ->map(fn ($categoryItems, $category) => [
                'key' => $category,
                'label' => $categoryLabels[$category] ?? \Illuminate\Support\Str::headline($category),
                'count' => $categoryItems->count(),
            ])->values();
        $hasConfiguredPreferences = ($snapshot['health_goal'] ?? 'no_preference') !== 'no_preference'
            || ($snapshot['food_pattern'] ?? 'no_preference') !== 'no_preference'
            || ($snapshot['movement_interest'] ?? 'no_preference') !== 'no_preference'
            || ($snapshot['exercise_ability'] ?? 'no_preference') !== 'no_preference'
            || ($snapshot['dietary_restrictions'] ?? ['none']) !== ['none'];
        $preferenceChips = [];
        foreach ([
            'health_goal' => \App\Models\User::HEALTH_GOALS,
            'food_pattern' => \App\Models\User::FOOD_PATTERNS,
            'movement_interest' => \App\Models\User::MOVEMENT_INTERESTS,
            'exercise_ability' => \App\Models\User::EXERCISE_ABILITIES,
        ] as $preferenceKey => $options) {
            $value = $snapshot[$preferenceKey] ?? null;
            if (is_string($value) && $value !== 'no_preference' && isset($options[$value])) {
                $preferenceChips[] = $options[$value];
            }
        }
        foreach (($snapshot['dietary_restrictions'] ?? []) as $restriction) {
            if (is_string($restriction) && $restriction !== 'none' && isset(\App\Models\User::DIETARY_RESTRICTIONS[$restriction])) {
                $label = \App\Models\User::DIETARY_RESTRICTIONS[$restriction];
                if ($restriction === 'other' && filled($snapshot['dietary_restriction_other'] ?? null)) {
                    $label .= ': '.$snapshot['dietary_restriction_other'];
                }
                $preferenceChips[] = $label;
            }
        }
    @endphp

    <div class="recommendations-page" data-recommendations-page>
        <header class="rec-intro">
            <div class="rec-intro-copy">
                <p class="rec-eyebrow">Your personalised guidance</p>
                <h1>My Recommendations</h1>
                <p class="rec-lead">Explore practical guidance from your saved assessment and preferences.</p>
                <p class="rec-editorial">Small steps. Personal to you.</p>
            </div>
            <a class="rec-link-button" href="{{ route('profile.preferences.edit') }}">My Preferences <span aria-hidden="true">↗</span></a>
        </header>

        <section class="rec-overview" aria-label="Recommendation overview">
            @if ($recommendation && $items->isNotEmpty())
                @php
                    $firstItem = $items->first();
                @endphp
                <article class="rec-panel rec-feature">
                    <span class="rec-kicker">A place to begin</span>
                    <h2>{{ $firstItem->title }}</h2>
                    <p>Explore this suggestion and the rest of your guidance at your own pace.</p>
                    <a class="rec-primary-link" href="#recommendations-list">Explore your guidance <span aria-hidden="true">↓</span></a>
                </article>
                <aside class="rec-panel rec-context" aria-labelledby="rec-assessment-heading">
                    <h2 id="rec-assessment-heading">Your saved assessment</h2>
                    @if ($prediction)
                        <p class="rec-context-date">{{ $prediction->assessment_date ? $prediction->assessment_date->format('j M Y') : 'Assessment date not available' }}</p>
                        <a class="rec-link-button" href="{{ route('prediction.show', $prediction->id) }}">View assessment <span aria-hidden="true">↗</span></a>
                        <details class="rec-model-details">
                            <summary>Model details</summary>
                            @if ($prediction->predicted_outcome !== null)
                                <p><strong>Saved model classification:</strong> {{ $prediction->predicted_outcome === 1 ? 'Positive model classification (1)' : 'Negative model classification (0)' }}</p>
                            @endif
                            @if ($prediction->model_name === 'cdc_random_forest')
                                @if ($prediction->model_score !== null)<p><strong>Saved model score:</strong> {{ number_format($prediction->model_score, 4) }}</p>@endif
                                @if ($prediction->classification_threshold !== null)<p><strong>Decision threshold:</strong> {{ number_format($prediction->classification_threshold, 4) }}</p>@endif
                                <p>This page reuses the saved Random Forest classification and model score. The score is not a calibrated clinical probability and does not represent an individual's probability of developing diabetes.</p>
                            @else
                                @if ($prediction->probability_of_outcome_1 !== null)<p><strong>Saved model probability for dataset outcome class 1:</strong> {{ number_format($prediction->probability_of_outcome_1 * 100, 1) }}%</p>@endif
                                <p>This page reuses the existing saved model result. It does not calculate risk independently or create a new diagnosis.</p>
                            @endif
                            <p><a href="{{ route('prediction.show', $prediction->id) }}">Read the saved assessment and its interpretation</a></p>
                        </details>
                    @else
                        <p>Saved assessment details are unavailable.</p>
                    @endif
                    <p class="rec-prototype-note">CarePulse is a preventive-health research prototype. This guidance is not a diagnosis.</p>
                </aside>
            @elseif (! $recommendation)
                <section class="rec-panel rec-feature rec-empty-overview" data-guide-target="recommendation-cards" data-guide-state="no-result">
                    <span class="rec-kicker">Getting started</span>
                    <h2>No saved assessment yet</h2>
                    <p>Complete a health assessment first so CarePulse can use your saved result together with your preferences.</p>
                    <a class="rec-primary-link" href="{{ route('prediction.create') }}">Start a health assessment</a>
                </section>
                <aside class="rec-panel rec-context"><h2>Your assessment</h2><p>Assessment details will appear here when a saved result is available.</p></aside>
            @else
                <section class="rec-panel rec-feature rec-empty-overview" data-guide-target="recommendation-cards" data-guide-state="no-matches">
                    <span class="rec-kicker">A place to begin</span>
                    <h2>No matching guidance is available yet</h2>
                    <p>CarePulse could not find an active rule for this saved result and preference snapshot.</p>
                </section>
                <aside class="rec-panel rec-context"><h2>Your saved assessment</h2><p class="rec-context-date">{{ $prediction?->assessment_date ? $prediction->assessment_date->format('j M Y') : 'Assessment date not available' }}</p>@if ($prediction)<a class="rec-link-button" href="{{ route('prediction.show', $prediction->id) }}">View assessment <span aria-hidden="true">↗</span></a>@endif<p class="rec-prototype-note">CarePulse is a preventive-health research prototype. This guidance is not a diagnosis.</p></aside>
            @endif
        </section>

        @if ($recommendation && $items->isNotEmpty())
            <div class="rec-layout">
                <section class="rec-main-column" id="recommendations-list" aria-labelledby="recommendations-heading">
                    <div class="rec-section-heading">
                        <div><h2 id="recommendations-heading">Your recommendations</h2><p>Browse each suggestion at your own pace.</p></div>
                        <span class="rec-count">{{ $items->count() }} {{ \Illuminate\Support\Str::plural('suggestion', $items->count()) }}</span>
                    </div>

                    @if ($categories->isNotEmpty())
                        <div class="rec-filters" role="group" aria-label="Filter recommendations by category" data-rec-filters hidden>
                            <button class="rec-filter" type="button" data-rec-filter="all" aria-pressed="true">All <span class="rec-filter-count">{{ $items->count() }}</span></button>
                            @foreach ($categories as $category)
                                <button class="rec-filter" type="button" data-rec-filter="{{ $category['key'] }}" aria-pressed="false">{{ $category['label'] }} <span class="rec-filter-count">{{ $category['count'] }}</span></button>
                            @endforeach
                        </div>
                        <p class="rec-results-status" aria-live="polite" data-rec-status></p>
                    @endif

                    <div class="rec-card-grid" data-rec-cards>
                        @foreach ($items as $item)
                            @php
                                $categoryKey = is_string($item->category) ? $item->category : '';
                                $categoryLabel = $categoryLabels[$categoryKey] ?? ($categoryKey !== '' ? \Illuminate\Support\Str::headline($categoryKey) : 'Guidance');
                            @endphp
                            <article class="rec-card{{ $loop->first ? ' rec-card--feature' : '' }}" data-guide-target="recommendation-cards" @if ($categoryKey !== '') data-category="{{ $categoryKey }}" @endif>
                                <div class="rec-card-topline"><span class="rec-category-icon" aria-hidden="true">✦</span><span class="rec-category-label">{{ $categoryLabel }}</span></div>
                                <h3>{{ $item->title }}</h3>
                                <p class="rec-guidance">{{ $item->recommendation_text }}</p>
                                @if ($item->educationArticle)
                                    <a class="rec-article-link" href="{{ route('education.show', $item->educationArticle) }}">Learn more</a>
                                @endif
                                <details class="rec-why">
                                    <summary>Why this was suggested</summary>
                                    <p>{{ $item->explanation }}</p>
                                </details>
                            </article>
                        @endforeach
                    </div>
                </section>

                <aside class="rec-sidebar" aria-label="About your recommendations">
                    <section class="rec-sidebar-card">
                        <h3>Made around your choices</h3>
                        @if ($hasConfiguredPreferences && $preferenceChips !== [])
                            <p>These saved preferences are part of the inputs used to select general guidance.</p>
                            <ul class="rec-preference-chips">@foreach ($preferenceChips as $chip)<li>{{ $chip }}</li>@endforeach</ul>
                        @elseif ($hasConfiguredPreferences)
                            <p>Your saved choices are included in the selection process for general guidance.</p>
                        @else
                            <p>No preferences are set yet. Review My Preferences if you want to save choices for future recommendations.</p>
                        @endif
                        <p><a href="{{ route('profile.preferences.edit') }}">Review My Preferences ↗</a></p>
                        @if ($hasConfiguredPreferences)<p class="rec-prototype-note">Dietary restrictions and exercise ability are self-reported preferences, not confirmed medical conditions.</p>@endif
                    </section>
                    <section class="rec-sidebar-card">
                        <h3>Understand the why</h3>
                        <p>Open “Why this was suggested” on a card to read the explanation provided with that suggestion.</p>
                    </section>
                </aside>
            </div>
        @elseif ($recommendation)
            <section class="rec-panel rec-empty-recommendations" aria-label="No matching guidance" data-guide-target="recommendation-cards" data-guide-state="no-matches"><h2>No matching guidance is available yet</h2><p>CarePulse could not find an active rule for this saved result and preference snapshot.</p></section>
        @endif

        <section class="rec-education" aria-labelledby="rec-education-heading">
            <div class="rec-education-heading"><div><h2 id="rec-education-heading">Keep learning, in your own way</h2><p>Explore supporting health education.</p></div></div>
            <article class="rec-education-panel"><div><h3>Explore Health Education</h3><p>Browse the existing collection of published general health education articles.</p></div><a class="rec-primary-link" href="{{ route('education.index') }}">Browse articles <span aria-hidden="true">↗</span></a></article>
        </section>

        @if ($recommendation)
            <aside class="rec-safety-notice" role="note"><p>CarePulse provides general preventive health guidance based on your saved preferences and model classification. These suggestions are for health-awareness and educational purposes only and do not constitute a medical diagnosis, treatment plan or substitute for advice from a qualified healthcare professional.</p></aside>
        @endif
    </div>
</main>
<x-footer />
<script>
    (() => {
        const page = document.querySelector('[data-recommendations-page]');
        const filters = page?.querySelector('[data-rec-filters]');
        const cards = [...(page?.querySelectorAll('[data-rec-cards] > .rec-card') ?? [])];
        const status = page?.querySelector('[data-rec-status]');
        const explanationDetails = [...(page?.querySelectorAll('details') ?? [])];
        window.addEventListener('beforeprint', () => explanationDetails.forEach((detail) => {
            detail.dataset.wasOpenForPrint = String(detail.open);
            detail.open = true;
        }));
        window.addEventListener('afterprint', () => explanationDetails.forEach((detail) => {
            detail.open = detail.dataset.wasOpenForPrint === 'true';
            delete detail.dataset.wasOpenForPrint;
        }));
        if (!(filters instanceof HTMLElement) || cards.length === 0) return;

        const buttons = [...filters.querySelectorAll('[data-rec-filter]')];
        filters.hidden = false;
        buttons.forEach((button) => button.addEventListener('click', () => {
            const category = button.dataset.recFilter;
            const visibleCount = cards.reduce((count, card) => {
                const visible = category === 'all' || card.dataset.category === category;
                card.hidden = !visible;
                return count + Number(visible);
            }, 0);
            buttons.forEach((option) => option.setAttribute('aria-pressed', String(option === button)));
            if (status) status.textContent = `Showing ${visibleCount} of ${cards.length} recommendations.`;
        }));
        if (status) status.textContent = `Showing all ${cards.length} recommendations.`;
    })();
</script>
</body>
</html>
