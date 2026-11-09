@extends('layouts.experience')

@section('title', 'Privacy & My Health Data | CarePulse')
@section('body-class', 'information-page')
@section('description', 'Understand the health information CarePulse stores in your account, how application access works and which controls are available in this academic prototype.')

@section('navigation')
    <nav class="experience-nav" aria-label="Main navigation">
        <x-brand-link />
        <div class="site-nav-links landing-links">
            <a href="{{ route('about') }}">About CarePulse</a>
            @auth
                <a class="button" href="{{ auth()->user()->role === 'admin' ? route('admin.dashboard') : route('home') }}">My CarePulse <x-icon size="16" /></a>
            @else
                <a href="{{ route('login') }}">Sign in</a>
                <a class="button" href="{{ route('register') }}">Get started <x-icon size="16" /></a>
            @endauth
        </div>
    </nav>
@endsection

@section('content')
    <article class="information-content experience-container" aria-labelledby="information-title">
        <header class="information-hero">
            <p class="eyebrow" data-reveal><span class="live-dot" aria-hidden="true"></span> Your information, explained</p>
            <h1 id="information-title" class="reveal-delay-1" data-reveal>Privacy &amp; My Health Data</h1>
            <p class="information-lead reveal-delay-2" data-reveal>Understand what CarePulse stores, why it is used and how your health information is kept within your account.</p>
            <p class="information-disclaimer reveal-delay-3" data-reveal><x-icon name="shield" size="20" /><span>This page describes the current academic prototype. It is informational and does not make a legal or healthcare certification claim.</span></p>
        </header>

        <section class="information-section" aria-labelledby="stores-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">01</span><div><p class="eyebrow">Information in your account</p><h2 id="stores-heading">What CarePulse stores</h2></div></div>
            <div class="information-grid">
                <article class="information-card information-card-soft" data-reveal><h3>Account and preferences</h3><p>Your account includes your name, email address and password credential. You can also save recommendation preferences, appearance settings and health-update reminder preferences.</p></article>
                <article class="information-card information-card-blue reveal-delay-1" data-reveal><h3>Health information</h3><p>CarePulse stores health measurements you add, supported assessment responses and resulting prediction records. Prediction input, feature and explanation snapshots are encrypted by Laravel's encrypted model fields.</p></article>
                <article class="information-card information-card-lavender reveal-delay-2" data-reveal><h3>Guidance, history and reports</h3><p>Personalised guidance and in-app notifications are saved to your account. Reports are generated from your saved records when requested; CarePulse does not describe those report downloads as a separate saved report archive.</p></article>
            </div>
        </section>

        <section class="information-section" aria-labelledby="use-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">02</span><div><p class="eyebrow">Why it is used</p><h2 id="use-heading">How the information is used</h2></div></div>
            <div class="information-card" data-reveal><p>Your information supports the CarePulse functions you choose to use: generating an assessment, keeping measurement and assessment history, showing trends, matching preventive guidance to your saved preferences, preparing reports and delivering reminders or notifications where configured.</p><p>CarePulse's current prototype does not describe these data as being used for unrelated commercial purposes.</p></div>
        </section>

        <section class="information-section" aria-labelledby="access-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">03</span><div><p class="eyebrow">Account-based access</p><h2 id="access-heading">Who can access the information</h2></div></div>
            <div class="information-card information-card-soft" data-reveal><p>Authenticated application functions retrieve health records, measurements, assessments, preferences and reports through the signed-in user's account. These controls are intended to keep each user's personal health data within their own authorised application flows.</p><p>CarePulse also has separate administrative functionality for application operations and content management. This page does not claim that privileged system access is impossible.</p></div>
        </section>

        <section class="information-section" aria-labelledby="protection-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">04</span><div><p class="eyebrow">Current prototype controls</p><h2 id="protection-heading">How CarePulse protects data</h2></div></div>
            <ul class="information-limitations" data-reveal>
                <li>Sign-in is required for personal health records and account features, with email verification required for the authenticated application.</li>
                <li>Health record and measurement operations are scoped to the signed-in user's records.</li>
                <li>Account passwords use Laravel's hashed password cast.</li>
                <li>Prediction input, feature and explanation snapshots use Laravel encrypted fields.</li>
                <li>Laravel's web middleware provides CSRF protection for state-changing forms, and report access uses authenticated routes.</li>
            </ul>
            <p class="information-note" data-reveal>CarePulse applies security and access-control measures appropriate to an academic prototype. No software system can guarantee absolute security.</p>
        </section>

        <section class="information-section" aria-labelledby="manage-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">05</span><div><p class="eyebrow">Your available controls</p><h2 id="manage-heading">Managing my health data</h2></div></div>
            <div class="information-card information-card-blue" data-reveal><p>You can add health measurements, edit or delete supported measurements in your account, manage recommendation and reminder preferences, update account settings and access generated reports where supported.</p><p>Full personal-data export and complete account-data erasure are not part of the current prototype and may be considered as future enhancements.</p></div>
        </section>

        <section class="information-section" aria-labelledby="prototype-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">06</span><div><p class="eyebrow">Know the limits</p><h2 id="prototype-heading">Prototype limitations</h2></div></div>
            <ul class="information-limitations" data-reveal><li>CarePulse is an academic prototype, not a hospital electronic health record.</li><li>It is not a clinically certified system.</li><li>Only enter information needed for the feature you are using; avoid unnecessary sensitive information.</li><li>Assessment outputs depend on the information provided and are not diagnoses or personal medical advice.</li></ul>
        </section>
    </article>
@endsection
