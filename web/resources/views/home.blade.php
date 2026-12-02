@extends('layouts.experience')

@section('title', 'Your Home')
@section('body-class', 'personal-home')
@section('authenticated-navigation', 'true')

@section('navigation')
    <x-app-navigation />
@endsection

@section('content')
    @php
        $localNow = \App\Support\DisplayTime::local(now());
        $hour = (int) $localNow->format('G');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    @endphp
    @if (session('status'))
        <x-alert type="success">{{ session('status') }}</x-alert>
    @endif

    <section class="home-hero" aria-labelledby="home-heading" data-reveal>
        <div class="home-hero-copy">
            <p class="eyebrow"><span class="live-dot" aria-hidden="true"></span> {{ $localNow->format('l, j F Y') }} · Malaysia time</p>
            <h1 id="home-heading">{{ $greeting }},<br><span class="gradient-text">{{ $user->name }}.</span></h1>
            <p>Your space to check in, find a little clarity and choose your next step. It's good to have you here.</p>
            <div class="experience-actions" data-guide-target="home-shortcuts" data-guide-state="{{ $latestRecord ? 'has-records' : 'empty' }}">
                <a class="button" href="{{ $latestRecord ? route('my-health', ['add' => 1]) . '#add-update' : route('prediction.create') }}"><x-icon name="plus" size="18" /> {{ $latestRecord ? 'Add a health update' : 'Start your first assessment' }}</a>
                <a class="text-action" href="{{ route('dashboard') }}">Open detailed dashboard <x-icon size="18" /></a>
            </div>
        </div>
        <div class="home-journey">
            <div class="journey-emblem" aria-hidden="true"><span></span><x-icon name="leaf" size="48" /></div>
            <p class="eyebrow">Your journey so far</p>
            <p class="journey-count">{{ $recordCount }} <span>{{ $recordCount === 1 ? 'saved health record' : 'saved health records' }}</span></p>
            @if ($latestRecord)
                <p class="journey-caption"><x-icon name="clock" size="16" /> Latest health record<br><strong>{{ \App\Support\DisplayTime::format($latestRecord->measured_at ?? $latestRecord->assessment_date) }}</strong><span>Malaysia time (UTC+08:00)</span></p>
            @else
                <p class="journey-caption">Every story starts somewhere.<br>Your first record is a good beginning.</p>
            @endif
        </div>
    </section>

    <section class="home-section" aria-labelledby="snapshot-heading">
        <div class="section-intro" data-reveal><div><p class="eyebrow">A moment to check in</p><h2 id="snapshot-heading">{{ $latestRecord ? ($latestRecordSummary['is_assessment'] ? 'Your latest assessment snapshot' : 'Your latest health record snapshot') : 'Your latest health snapshot' }}</h2></div><a class="text-action" href="{{ route('my-health') }}">View My Health <x-icon size="18" /></a></div>
        @if ($latestRecord)
            <p class="snapshot-caption" data-reveal>Values saved in your latest {{ $latestRecordSummary['is_assessment'] ? 'assessment record' : 'health record' }}, dated {{ \App\Support\DisplayTime::format($latestRecord->measured_at ?? $latestRecord->assessment_date) }} Malaysia time. Only this record is shown; separately recorded measurements are available in My Health.</p>
            <div class="health-snapshot">
                @foreach ([
                    ['Glucose', 'glucose', 'mg/dL', 'pulse', 'teal'],
                    ['Body mass index', 'bmi', 'kg/m²', 'leaf', 'blue'],
                    ['Diastolic blood pressure', 'blood_pressure', 'mm Hg', 'heart', 'lavender'],
                ] as [$label, $field, $unit, $icon, $tone])
                    <x-card as="article" class="snapshot-card snapshot-{{ $tone }}" data-reveal>
                        <div class="snapshot-card-top"><h3>{{ $label }}</h3><span class="icon-tile tone-{{ $tone }}"><x-icon :name="$icon" /></span></div>
                        @if (\App\Support\HealthRecordSummary::hasValue($latestRecord->{$field}))
                            <p class="snapshot-value">{{ $field === 'bmi' ? number_format((float) $latestRecord->{$field}, 1) : rtrim(rtrim(number_format((float) $latestRecord->{$field}, 4, '.', ''), '0'), '.') }} <span>{{ $unit }}</span></p>
                            <p class="snapshot-context">{{ $field === 'bmi' && $latestRecordSummary['bmi_calculated'] ? 'Calculated from height and weight saved with this assessment.' : ($latestRecordSummary['is_assessment'] ? 'Saved with this assessment.' : 'Saved in this record.') }}</p>
                        @else
                            <p class="snapshot-missing">Not included in this record</p>
                            <p class="snapshot-context">{{ $unit }}. No value saved in this record.</p>
                        @endif
                        <span class="snapshot-decoration" aria-hidden="true"><x-icon :name="$icon" size="88" /></span>
                    </x-card>
                @endforeach
            </div>
        @else
            <x-card class="home-empty" data-reveal><span class="icon-tile tone-teal"><x-icon name="heart" size="28" /></span><div><h3>Your health story starts here.</h3><p>No saved health records yet. Complete your first assessment to see the values saved with it here. Separately recorded measurements are available in My Health.</p></div><a class="button" href="{{ route('prediction.create') }}">Start an assessment <x-icon size="18" /></a></x-card>
        @endif
    </section>

    <section class="home-section" aria-labelledby="next-heading">
        <div class="section-intro" data-reveal><div><p class="eyebrow">A little progress, your way</p><h2 id="next-heading">What would you like to do?</h2></div><p>Pick up where you left off, or make room for something new.</p></div>
        <div class="home-next-grid">
            <a class="next-action next-action-primary" href="{{ route('prediction.create') }}" data-reveal><div class="next-action-top"><span class="icon-tile tone-teal"><x-icon name="pulse" /></span><x-icon size="20" /></div><h3>Make time for a check-in.</h3><p>Answer lifestyle questions to complete a new assessment.</p><span class="feature-link">New assessment <x-icon size="16" /></span></a>
            <a class="next-action" href="{{ route('health-reports.index') }}" data-reveal><div class="next-action-top"><span class="icon-tile tone-blue"><x-icon name="records" /></span><x-icon size="20" /></div><h3>Your story, on record.</h3><p>Revisit your assessment history and create a report from your stored information.</p><span class="feature-link">Explore your reports <x-icon size="16" /></span></a>
            <a class="next-action" href="{{ route('education.index') }}" data-reveal><div class="next-action-top"><span class="icon-tile tone-lavender"><x-icon name="book" /></span><x-icon size="20" /></div><h3>Follow your curiosity.</h3><p>Discover health education with your saved food and movement interests.</p><span class="feature-link">Explore health education <x-icon size="16" /></span></a>
        </div>
    </section>

    <div class="home-bottom-grid">
        <section class="home-history" aria-labelledby="recent-heading" data-reveal>
            <div class="home-panel-heading"><span class="icon-tile tone-blue"><x-icon name="clock" /></span><div><p class="eyebrow">The steps you've taken</p><h2 id="recent-heading">Recent health records</h2></div></div>
            @forelse ($recentRecords as $record)
                @php($recordSummary = $recordSummaries[$record->id])
                <div class="recent-record"><span class="record-timeline-dot" aria-hidden="true"></span><div><h3>{{ $recordSummary['title'] }}</h3>@if ($recordSummary['details'])<p class="recent-record-contents">{{ $recordSummary['details'] }}</p>@endif<p>{{ \App\Support\DisplayTime::format($record->measured_at ?? $record->assessment_date) }} Malaysia time</p></div><x-icon name="records" size="20" /></div>
            @empty
                <p class="muted">Saved assessment records and earlier health information records will appear here. Take your first step whenever you're ready.</p>
            @endforelse
            <a class="text-action" href="{{ route('my-health') }}">Review My Health <x-icon size="16" /></a>
        </section>
        <section class="home-interests" aria-labelledby="interests-heading" data-reveal><span class="icon-tile tone-lavender"><x-icon name="leaf" /></span><p class="eyebrow">A space that feels like you</p><h2 id="interests-heading">Your interests, your direction.</h2><p>Your saved preferences help shape the education you explore.</p><dl class="preference-list"><div><dt>Food preference</dt><dd>{{ \App\Models\User::FOOD_PATTERNS[$user->food_pattern] ?? 'No preference saved' }}</dd></div><div><dt>Movement interest</dt><dd>{{ \App\Models\User::MOVEMENT_INTERESTS[$user->movement_interest] ?? 'No preference saved' }}</dd></div></dl><a class="text-action" href="{{ route('profile.preferences.edit') }}">Make it personal <x-icon name="settings" size="18" /></a></section>
    </div>
    <aside class="prototype-note"><x-icon name="shield" size="20" /><p>CarePulse helps you organise information and explore health education. Experimental assessment outputs are not clinically validated diagnoses or a substitute for advice from a qualified healthcare professional.</p></aside>
@endsection
