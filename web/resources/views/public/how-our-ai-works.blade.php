@extends('layouts.experience')

@php($ai = config('carepulse_ai'))

@section('title', 'How Our AI Works | CarePulse')
@section('body-class', 'information-page')
@section('description', 'Learn how the CarePulse CDC Random Forest assessment uses survey data, how its performance was evaluated and what the results can and cannot tell you.')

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
            <div class="information-card information-card-soft" data-reveal>
                <p>The current CDC lifestyle assessment processes the supported answers you enter with its Random Forest model. It returns a diabetes-related survey-status classification for health-awareness support. This is a cross-sectional classification, not a diagnosis or a prediction of future disease onset.</p>
                <p><strong>Class 1 (“Diabetes predicted”)</strong> represents respondents who reported diabetes. <strong>Class 0 (“Diabetes not predicted”)</strong> groups respondents who reported no diabetes, prediabetes or borderline status, or diabetes only during pregnancy. Respondents with unknown, refused or missing target responses were excluded from the model dataset.</p>
                <p>A class 0 result does not confirm that you do not have diabetes, and a class 1 result does not mean you have diabetes. The returned score is an uncalibrated model score, not a clinically established probability.</p>
            </div>
        </section>

        <section class="information-section" aria-labelledby="data-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">02</span><div><p class="eyebrow">The evidence</p><h2 id="data-heading">Data behind the model</h2></div></div>
            <div class="information-grid">
                <article class="information-card information-card-blue" data-reveal>
                    <h3>Selected model</h3>
                    <p><strong>{{ $ai['model_name'] }}</strong></p>
                    <p>Random Forest combines the outputs of multiple decision trees to assign a classification. The current assessment uses a detailed lifestyle input configuration.</p>
                </article>
                <article class="information-card reveal-delay-1" data-reveal>
                    <h3>Data and population</h3>
                    <p>The model uses the {{ $ai['dataset_name'] }}. {{ $ai['dataset_source'] }}</p>
                    <dl class="information-metrics">
                        <div><dt>Raw survey records</dt><dd>{{ $ai['source_record_count'] }}</dd></div>
                        <div><dt>Eligible processed cohort</dt><dd>{{ $ai['cohort_record_count'] }}</dd></div>
                        <div><dt>Model training subset</dt><dd>{{ $ai['training_record_count'] }}</dd></div>
                    </dl>
                    <p>After filtering for an eligible target and supported inputs, the processed cohort was divided for model development and evaluation. {{ $ai['dataset_population'] }}</p>
                </article>
                <article class="information-card information-card-lavender reveal-delay-2" data-reveal>
                    <h3>What the model considers</h3>
                    <p>Only these ten inputs are used for this prediction:</p>
                    <ul class="information-list">@foreach ($ai['feature_list'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>
                    <p>Height and weight are used to calculate BMI; they are not separate model inputs. Other measurements stored in CarePulse are not automatically used by this model.</p>
                </article>
            </div>
        </section>

        <section class="information-section" aria-labelledby="selection-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">03</span><div><p class="eyebrow">The selection process</p><h2 id="selection-heading">Why Random Forest was selected</h2></div></div>
            <div class="information-card" data-reveal>
                <p>For this CDC assessment, the detailed Random Forest was selected after validation showed that an operating cutoff could meet the project’s precision and sensitivity requirements. The cutoff was chosen to maximize the positive-class F1 score among eligible options. This reflects a task-specific balance between identifying more respondents in class 1 and limiting false positives; it does not mean Random Forest leads on every metric or is universally superior.</p>
                <p>Using multiple decision trees also provides a way to combine the assessment’s coded health-history answers with its numeric activity and diet inputs. The choice is specific to this dataset, input configuration and non-clinical prototype.</p>
            </div>
        </section>

        <section class="information-section" aria-labelledby="evaluation-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">04</span><div><p class="eyebrow">The evidence in context</p><h2 id="evaluation-heading">How performance is evaluated</h2></div></div>
            <div class="information-card information-card-soft" data-reveal>
                <p>The operating cutoff was selected on a separate validation subset of {{ $ai['validation_record_count'] }} respondents. The figures below come from a held-out test subset of {{ $ai['test_record_count'] }} respondents, not cross-validation. That test subset had been inspected in prior research, so these are post-hoc results rather than independent confirmation.</p>
                <dl class="information-metrics">@foreach ($ai['metrics'] as $name => $value)<div><dt>{{ $name }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
                <p>Sensitivity (recall) is the share of class 1 respondents identified; specificity is the share of class 0 respondents identified; precision is the share of class 1 predictions that match class 1 in the survey; and F1 summarizes precision and sensitivity. ROC-AUC measures how well scores rank the two survey classes across cutoffs. None of these figures makes an individual score a clinical probability.</p>
            </div>
        </section>

        <section class="information-section" aria-labelledby="use-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">05</span><div><p class="eyebrow">From input to next step</p><h2 id="use-heading">How the result is used</h2></div></div>
            <ol class="information-flow" aria-label="Assessment result flow"><li data-reveal><span class="step-number">1</span><strong>CDC lifestyle answers</strong></li><li aria-hidden="true" class="information-flow-arrow">→</li><li class="reveal-delay-1" data-reveal><span class="step-number">2</span><strong>Random Forest classification</strong></li><li aria-hidden="true" class="information-flow-arrow">→</li><li class="reveal-delay-2" data-reveal><span class="step-number">3</span><strong>Saved result and history</strong></li><li aria-hidden="true" class="information-flow-arrow">→</li><li class="reveal-delay-3" data-reveal><span class="step-number">4</span><strong>Monitoring, reports and guidance</strong></li></ol>
            <p class="information-note" data-reveal>CarePulse saves the result with the assessment record. Assessment history and health reports can show saved results for review. Personalised guidance is selected by a separate rule-based service using an authorised assessment result and saved preferences; the Random Forest does not create recommendations or educational articles.</p>
        </section>

        <section class="information-section" aria-labelledby="limitations-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">06</span><div><p class="eyebrow">Important context</p><h2 id="limitations-heading">Limitations</h2></div></div>
            <ul class="information-limitations" data-reveal>@foreach ($ai['limitations'] as $limitation)<li>{{ $limitation }}</li>@endforeach</ul>
        </section>

        <section class="information-section" aria-labelledby="references-heading">
            <div class="information-section-heading" data-reveal><span class="step-number">07</span><div><p class="eyebrow">Further reading</p><h2 id="references-heading">References</h2></div></div>
            <ul class="information-list" data-reveal>
                <li><a href="https://www.cdc.gov/brfss/about/index.htm" target="_blank" rel="noopener noreferrer">CDC: About the Behavioral Risk Factor Surveillance System</a></li>
                <li><a href="https://scikit-learn.org/stable/modules/ensemble.html#forest" target="_blank" rel="noopener noreferrer">scikit-learn: Random Forests</a></li>
            </ul>
        </section>
    </article>
@endsection
