@extends('layouts.experience')

@php($ai = config('carepulse_ai'))

@section('title', 'How Our AI Works | CarePulse')
@section('body-class', 'information-page')
@section('description', 'Learn how CarePulse assessment information is used, how model evaluation is planned and what the results can and cannot tell you.')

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
            <p class="eyebrow" data-reveal><span class="live-dot" aria-hidden="true"></span> Model transparency</p>
            <h1 id="information-title" class="reveal-delay-1" data-reveal>How Our AI Works</h1>
            <p class="information-lead reveal-delay-2" data-reveal>A clearer look at how CarePulse turns assessment information into an experimental survey-status classification for preventive health awareness.</p>
            <p class="information-disclaimer reveal-delay-3" data-reveal><x-icon name="shield" size="20" /><span>CarePulse provides experimental decision support for an academic prototype. It does not diagnose diabetes or replace advice from a qualified healthcare professional.</span></p>
        </header>

        <section class="information-section" aria-labelledby="assessment-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">01</span><div><p class="eyebrow">The assessment</p><h2 id="assessment-heading">What the assessment does</h2></div></div>
            <div class="information-card information-card-soft" data-reveal><p>CarePulse collects the supported information entered in an assessment and sends those inputs to the model configured for that assessment flow. The model returns a classification score and class output, which CarePulse stores with the assessment history for review and reporting.</p><p>For the current CDC assessment, class 1 means reported diabetes in the source survey. Class 0 contains other included statuses: no diabetes, prediabetes/borderline and pregnancy-only diabetes. This cross-sectional classification does not diagnose diabetes or predict future disease onset.</p></div>
        </section>

        <section class="information-section" aria-labelledby="data-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">02</span><div><p class="eyebrow">The evidence</p><h2 id="data-heading">Data behind the model</h2></div></div>
            <div class="information-grid">
                <article class="information-card information-card-blue" data-reveal><h3>Selected model</h3>@if ($ai['model_name'])<p>{{ $ai['model_name'] }}@if ($ai['model_version']) · {{ $ai['model_version'] }}@endif</p>@else<p>{{ $ai['model_pending_message'] }}</p>@endif</article>
                <article class="information-card reveal-delay-1" data-reveal><h3>Dataset and population</h3>@php($datasetDetails = array_filter(['Dataset' => $ai['dataset_name'], 'Source' => $ai['dataset_source'], 'Population' => $ai['dataset_population'], 'Sample size' => $ai['sample_size']], fn ($value) => $value !== null && $value !== ''))@if ($datasetDetails !== [])<dl class="information-metrics">@foreach ($datasetDetails as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>@else<p>{{ $ai['dataset_pending_message'] }}</p>@endif</article>
                <article class="information-card information-card-lavender reveal-delay-2" data-reveal><h3>What the model considers</h3>@if (is_array($ai['feature_list']) && $ai['feature_list'] !== [])<ul class="information-list">@foreach ($ai['feature_list'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>@else<p>{{ $ai['features_pending_message'] }}</p>@endif</article>
            </div>
        </section>

        <section class="information-section" aria-labelledby="selection-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">03</span><div><p class="eyebrow">The selection process</p><h2 id="selection-heading">How the model is selected</h2></div></div>
            <div class="information-card" data-reveal><p>Suitable supervised-learning models may be evaluated as candidates. Selection should consider predictive performance, performance across classes, interpretability, dataset suitability and whether the model can be implemented reliably in CarePulse.</p><p>The selected model and its supporting evidence will be published here once the assessment work has been finalised and verified.</p></div>
        </section>

        <section class="information-section" aria-labelledby="evaluation-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">04</span><div><p class="eyebrow">The evidence in context</p><h2 id="evaluation-heading">How performance is evaluated</h2></div></div>
            <div class="information-card information-card-soft" data-reveal>
                <p>Evaluation may use appropriate held-out measures such as sensitivity (recall), specificity, precision, F1-score, ROC-AUC and a confusion matrix. Which measures are appropriate depends on the final task and evaluation design.</p>
                @if (is_array($ai['metrics']) && $ai['metrics'] !== [])
                    <dl class="information-metrics">@foreach ($ai['metrics'] as $name => $value)<div><dt>{{ $name }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
                @else
                    <p class="information-pending"><strong>Evaluation results pending verification</strong>{{ $ai['evaluation_pending_message'] }}</p>
                @endif
            </div>
        </section>

        <section class="information-section" aria-labelledby="use-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">05</span><div><p class="eyebrow">From input to next step</p><h2 id="use-heading">How the result is used</h2></div></div>
            <ol class="information-flow" aria-label="Assessment result flow"><li data-reveal><span class="step-number">1</span><strong>Assessment inputs</strong></li><li aria-hidden="true" class="information-flow-arrow">→</li><li class="reveal-delay-1" data-reveal><span class="step-number">2</span><strong>Selected prediction model</strong></li><li aria-hidden="true" class="information-flow-arrow">→</li><li class="reveal-delay-2" data-reveal><span class="step-number">3</span><strong>Classification score and class</strong></li><li aria-hidden="true" class="information-flow-arrow">→</li><li class="reveal-delay-3" data-reveal><span class="step-number">4</span><strong>Monitoring, preventive guidance and reports</strong></li></ol>
            <p class="information-note" data-reveal>Where enabled, the recommendation module uses an authorised risk result together with the user's preferences to select preventive guidance. It is separate from the prediction model.</p>
        </section>

        <section class="information-section" aria-labelledby="limitations-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">06</span><div><p class="eyebrow">Important context</p><h2 id="limitations-heading">Limitations</h2></div></div>
            <ul class="information-limitations" data-reveal>@foreach ($ai['limitations'] as $limitation)<li>{{ $limitation }}</li>@endforeach</ul>
        </section>
    </article>
@endsection
