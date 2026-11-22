@extends('layouts.experience')

@section('title', 'CarePulse')
@section('body-class', 'landing-page')
@section('description', 'Bring your health measurements, experimental assessments and health education together with CarePulse.')

@section('navigation')
    <nav class="experience-nav" aria-label="Main navigation">
        <x-brand-link />
        <div class="site-nav-links landing-links">
            <a href="#features">Explore CarePulse</a>
            <a href="#how-it-works">How it works</a>
            @auth
                <a class="button" href="{{ auth()->user()->role === 'admin' ? route('admin.dashboard') : route('home') }}">{{ auth()->user()->role === 'admin' ? 'Administration' : 'My home' }} <x-icon size="16" /></a>
            @else
                <a href="{{ route('login') }}">Sign in</a>
                <a class="button" href="{{ route('register') }}">Get started <x-icon size="16" /></a>
            @endauth
        </div>
    </nav>
@endsection

@section('content')
    @if (session('account_deleted'))
        <p class="account-deletion-confirmation" role="status">Your CarePulse account and associated personal data have been deleted.</p>
    @endif
    <section class="landing-hero" aria-labelledby="hero-heading">
        <div class="hero-ambient" aria-hidden="true"></div>
        <div class="hero-copy">
            <p class="eyebrow" data-reveal><span class="live-dot" aria-hidden="true"></span> A thoughtful approach to wellbeing</p>
            <h1 id="hero-heading" data-reveal class="reveal-delay-1">A little clarity.<br>A <span class="gradient-text">healthier</span><br>perspective.</h1>
            <p class="hero-description reveal-delay-2" data-reveal>Your health is a story, not a single number. Bring your measurements, assessments and everyday learning into one clearer picture.</p>
            <div class="experience-actions reveal-delay-3" data-reveal>
                @auth
                    <a class="button" href="{{ auth()->user()->role === 'admin' ? route('admin.dashboard') : route('home') }}">Return to your space <x-icon size="18" /></a>
                @else
                    <a class="button" href="{{ route('register') }}">Start your CarePulse journey <x-icon size="18" /></a>
                @endauth
                <a class="text-action" href="#preview">Take a closer look <span aria-hidden="true">↗</span></a>
            </div>
            <div class="hero-principles reveal-delay-3" data-reveal><span><x-icon name="shield" size="16" /> Your own health records</span><span><x-icon name="leaf" size="16" /> Small steps, lasting perspective</span></div>
        </div>
        <div class="hero-visual" data-reveal>
            <div class="orbit orbit-one" aria-hidden="true"></div><div class="orbit orbit-two" aria-hidden="true"></div>
            <div class="floating-label floating-label-top"><span class="icon-tile tone-teal"><x-icon name="heart" /></span><div><strong>A more connected view</strong><span>Measurements · history · learning</span></div></div>
            <div class="monitor-panel">
                <div class="monitor-heading"><span class="monitor-mark"><x-icon name="pulse" size="20" /> CarePulse</span><span class="preview-tag">Interface illustration</span></div>
                <div class="monitor-intro"><span class="eyebrow">Your wellbeing, in focus</span><h2>A clearer picture starts here.</h2><p>A place for the details that matter to you.</p></div>
                <div class="pulse-display" aria-hidden="true">
                    <div class="pulse-grid"></div>
                    <svg viewBox="0 0 440 135" fill="none"><path class="pulse-shadow" d="M0 75H75l17-17 20 32 27-65 34 94 30-58 20 14h217" /><path class="pulse-trace" d="M0 75H75l17-17 20 32 27-65 34 94 30-58 20 14h217" /></svg>
                    <span class="pulse-caption">Every detail is part of your story</span>
                </div>
                <div class="monitor-modules"><div><x-icon name="records" /><span>Record</span></div><div><x-icon name="chart" /><span>Reflect</span></div><div><x-icon name="book" /><span>Learn</span></div></div>
                <p class="illustration-note">Illustrative interface · no patient data displayed</p>
            </div>
            <div class="floating-label floating-label-bottom"><span class="icon-tile tone-lavender"><x-icon name="book" /></span><div><strong>Knowledge, close at hand</strong><span>Make room for a little learning.</span></div><span class="small-arrow" aria-hidden="true">↗</span></div>
        </div>
    </section>

    <div class="principle-strip" data-reveal><span>Built around your journey</span><p><x-icon name="records" size="18" /> Keep the details</p><p><x-icon name="chart" size="18" /> See the bigger picture</p><p><x-icon name="book" size="18" /> Keep learning</p></div>

    <section id="features" class="experience-section" aria-labelledby="features-heading">
        <div class="section-intro" data-reveal><div><p class="eyebrow">Less scattered. More connected.</p><h2 id="features-heading">A home for your<br>health perspective.</h2></div><p>From your first measurement to your next question, CarePulse helps you keep the pieces together.</p></div>
        <div class="feature-grid">
            <a class="feature-card feature-card-wide" href="{{ route('health-records.index') }}" data-reveal><div class="feature-card-top"><span class="icon-tile tone-teal"><x-icon name="records" /></span><span class="feature-number">01 / RECORD</span><x-icon name="arrow" /></div><h3>The details, beautifully organised.</h3><p>Keep your measured values and assessment history in one place, with dates that help you put them in context.</p><div class="record-illustration" aria-hidden="true"><div><span>Health records</span><span class="mini-dot"></span></div><i></i><i></i><i></i><span class="record-illustration-label">Your story, over time <x-icon name="clock" size="16" /></span></div><span class="feature-link">Explore your health records <x-icon size="16" /></span></a>
            <a class="feature-card feature-card-blue reveal-delay-1" href="{{ route('dashboard') }}" data-reveal><div class="feature-card-top"><span class="icon-tile tone-blue"><x-icon name="chart" /></span><span class="feature-number">02 / REFLECT</span><x-icon name="arrow" /></div><h3>Make space for perspective.</h3><p>Review your saved measurements over time and explore experimental assessment outputs.</p><div class="mini-chart" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span><span></span><span></span></div><span class="feature-link">Discover your dashboard <x-icon size="16" /></span></a>
            <a class="feature-card feature-card-lavender reveal-delay-2" href="{{ route('education.index') }}" data-reveal><div class="feature-card-top"><span class="icon-tile tone-lavender"><x-icon name="book" /></span><span class="feature-number">03 / LEARN</span><x-icon name="arrow" /></div><h3>A little learning goes a long way.</h3><p>Explore health education and find topics that fit your food and movement interests.</p><div class="learning-tags" aria-hidden="true"><span><x-icon name="leaf" size="16" /> Everyday nutrition</span><span><x-icon name="heart" size="16" /> Movement & wellbeing</span></div><span class="feature-link">Find something to learn <x-icon size="16" /></span></a>
        </div>
    </section>

    <section id="preview" class="system-preview experience-section" aria-labelledby="preview-heading" data-reveal>
        <div class="preview-copy"><p class="eyebrow">Everything has its place</p><h2 id="preview-heading">One thoughtful space.<br>More room for you.</h2><p>A welcoming home for everyday actions. A detailed dashboard when you want to look closer. Connected records when you need to look back.</p><ul class="check-list"><li><x-icon name="check" size="18" /> Measurements with their original context</li><li><x-icon name="check" size="18" /> History and reports, together</li><li><x-icon name="check" size="18" /> Education shaped by your interests</li></ul><a class="text-action" href="{{ auth()->check() ? (auth()->user()->role === 'admin' ? route('admin.dashboard') : route('home')) : route('register') }}">Make yourself at home <x-icon size="18" /></a></div>
        <div class="workspace-preview" aria-label="Illustrative CarePulse workspace, without patient data"><div class="workspace-toolbar"><span class="window-dots" aria-hidden="true"><i></i><i></i><i></i></span><span>YOUR CAREPULSE SPACE</span><x-icon name="shield" size="16" /></div><div class="workspace-body"><div class="workspace-sidebar" aria-hidden="true"><x-icon name="pulse" /><span class="active"><x-icon name="heart" size="18" /></span><span><x-icon name="chart" size="18" /></span><span><x-icon name="records" size="18" /></span><span><x-icon name="book" size="18" /></span></div><div class="workspace-content"><p class="eyebrow">Your next chapter</p><h3>Welcome to your space.</h3><p>Start with a measurement. Build a clearer picture.</p><div class="workspace-welcome"><span class="icon-tile tone-teal"><x-icon name="plus" /></span><div><strong>Small steps start here</strong><span>Add your first health assessment</span></div><x-icon size="18" /></div><div class="workspace-tiles"><div><x-icon name="records" /><strong>Your records</strong><span>Ready when you are</span></div><div><x-icon name="book" /><strong>Something to learn</strong><span>Follow your curiosity</span></div></div></div></div><p class="illustration-note">Interface preview · your account starts with your own information</p></div>
    </section>

    <section id="how-it-works" class="experience-section" aria-labelledby="steps-heading">
        <div class="section-intro" data-reveal><div><p class="eyebrow">A simple beginning</p><h2 id="steps-heading">Your pace. Your next step.</h2></div><p>You don't need the whole picture to begin. Start with what you know, and build from there.</p></div>
        <ol class="journey-steps"><li data-reveal><span class="step-number">01</span><h3>Create your space</h3><p>Set up your account and verify your email to get started.</p></li><li data-reveal><span class="step-number">02</span><h3>Bring the details together</h3><p>Record actual health measurements and keep a history of your updates.</p></li><li data-reveal><span class="step-number">03</span><h3>Reflect and explore</h3><p>Review your records, open your reports and discover health education.</p></li></ol>
    </section>

    <section class="closing-invitation" aria-labelledby="closing-heading" data-reveal><span class="closing-orbit" aria-hidden="true"></span><p class="eyebrow">A little more clarity, starting today</p><h2 id="closing-heading">Your health story.<br>Thoughtfully connected.</h2><p>Give your records, questions and next steps a place to belong.</p><a class="button" href="{{ auth()->check() ? (auth()->user()->role === 'admin' ? route('admin.dashboard') : route('home')) : route('register') }}">{{ auth()->check() ? 'Return to your space' : 'Begin with CarePulse' }} <x-icon size="18" /></a></section>
    <aside class="prototype-note"><x-icon name="shield" size="20" /><p><strong>A tool for perspective, with clear limits.</strong> CarePulse uses an experimental machine-learning assessment developed for academic research. The final selected model, dataset population and evaluation details are presented on the <a href="{{ route('public.ai') }}">How Our AI Works</a> page once verified. CarePulse does not diagnose or replace advice from a qualified healthcare professional.</p></aside>
@endsection
