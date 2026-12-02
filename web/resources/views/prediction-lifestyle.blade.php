@extends('layouts.experience')
@section('title', 'Detailed Lifestyle Assessment')
@section('authenticated-navigation', 'true')
@section('navigation')<x-app-navigation />@endsection
@section('content')
<div class="lifestyle-page">
    <header class="lifestyle-heading">
        <h1>Detailed Lifestyle Assessment</h1>
        <p>Complete four sections at your own pace, then review your answers before generating your assessment.</p>
    </header>
    <div class="lifestyle-intro">
        <section class="lifestyle-disclaimer" aria-labelledby="rf-disclaimer-title">
            <span class="lifestyle-info-icon"><x-icon name="shield" size="24" /></span>
            <div><h2 id="rf-disclaimer-title">A guide to understanding this assessment</h2><p>This assessment cannot diagnose diabetes or predict future disease onset. It is based on US survey data and is not clinically validated for Malaysian users. The score is not an individual disease probability.</p></div>
        </section>
        <details class="lifestyle-privacy">
            <summary><span class="lifestyle-privacy-title"><x-icon name="records" size="20" /><span>How your answers are used</span></span><x-icon name="chevron-down" size="20" class="lifestyle-privacy-chevron" /></summary>
            <div class="lifestyle-privacy-content"><p>Activity and food answers produce ten model inputs. After you review and confirm them, your account stores the original answers, coded inputs and model identity with encrypted questionnaire snapshots. The local calculation service receives these answers without your name or account ID. A draft is retained in your session for editing and retry for up to 30 minutes.</p><p>You may pause or leave and continue using your health records and education without generating a score.</p></div>
        </details>
    </div>
    @if (session('status'))<x-alert>{{ session('status') }}</x-alert>@endif
    @if (isset($apiError))<x-alert type="error">{{ $apiError }}</x-alert>@endif
    <form id="rf-assessment" class="lifestyle-form" method="POST" action="{{ route('prediction.review') }}" data-rf-assessment data-guide-protect-unsaved novalidate>
        @csrf
        <p id="rf-select-instructions" class="sr-only">Use the arrow keys to explore choices, Enter or Space to select, and Escape to close. You can type to find a choice.</p>
        @foreach (['check-circle', 'x-circle', 'male', 'female', 'clock', 'calendar', 'pulse', 'heart', 'records', 'check', 'chevron-down'] as $glyph)
            <template data-rf-select-glyph="{{ $glyph }}"><x-icon :name="$glyph" size="20" /></template>
        @endforeach
        <section class="assessment-error-summary" data-rf-summary role="alert" tabindex="-1" @if (! $errors->any()) hidden @endif>
            <h2>Please check your answers</h2><p>Choose known answers and check the highlighted fields. Unknown answers cannot be replaced with No or zero.</p>
            <ul data-rf-errors>@foreach ($errors->messages() as $field => $messages)
                @php
                    $errorSection = str_starts_with($field, 'diet') ? 'diet' : ((str_starts_with($field, 'activities') || $field === 'activity_any') ? 'activity' : (in_array($field, ['HighBP', 'HighChol', 'Smoker', 'GenHlth']) ? 'health' : 'about'));
                @endphp
                <li><a href="#rf-{{ $errorSection }}-heading" data-rf-server-section="{{ $errorSection }}">{{ $messages[0] }}</a></li>
            @endforeach</ul>
        </section>
        <aside class="lifestyle-stepper" data-rf-progress aria-label="Assessment progress" hidden>
            <div class="lifestyle-section-number" aria-hidden="true"><span>Section</span><strong data-rf-section-number>01</strong><span>of 04</span></div>
            <p class="lifestyle-current-section" data-rf-progress-label aria-live="polite" aria-atomic="true">Section 1 of 4: About you</p>
            <progress class="sr-only" max="4" value="1" aria-label="Current assessment section"></progress>
            <ol class="lifestyle-steps">
                @foreach (['About you', 'Health history', 'Physical activity', 'Fruit and vegetables'] as $stepTitle)
                    <li data-rf-progress-step data-state="{{ $loop->first ? 'current' : 'upcoming' }}" @if ($loop->first) aria-current="step" @endif>
                        <span class="lifestyle-step-marker" aria-hidden="true"><span data-rf-step-digit>{{ $loop->iteration }}</span><x-icon name="check" size="16" class="lifestyle-step-check" /></span>
                        <span class="lifestyle-step-copy"><strong data-rf-step-title>{{ $stepTitle }}</strong><span data-rf-step-status>{{ $loop->first ? 'Current section' : 'Upcoming' }}</span></span>
                    </li>
                @endforeach
            </ol>
            <p class="lifestyle-stepper-note"><x-icon name="records" size="18" /><span>You can check and edit your answers before saving.</span></p>
        </aside>
        <div class="lifestyle-form-content">
        <noscript><p>All sections are shown below. Skip activity records after a No activity answer, and skip frequency fields after Never or Less than once a month. Review Answers performs server validation.</p></noscript>
        @php
            $yesNo = [0 => 'No', 1 => 'Yes'];
            $activityOptions = collect($assessment->activities())->mapWithKeys(fn ($definition, $code) => [$code => $definition[0]])->all();
        @endphp
        <section class="assessment-step" data-rf-step="about" aria-labelledby="rf-about-heading"><x-card class="assessment-question-card">
            <h2 id="rf-about-heading" tabindex="-1" data-guide-target="assessment-questionnaire">About you</h2>
            <p class="lifestyle-section-intro">Start with your background and measurements. Answer only what you know; you can pause if information is unavailable.</p>
            @include('partials.lifestyle-input', ['field' => 'diagnosed', 'label' => 'Have you already been diagnosed with diabetes or prediabetes by a healthcare professional?', 'options' => ['no' => 'No', 'yes' => 'Yes'], 'known' => false, 'help' => 'This preliminary answer provides context and is not a model input. A known diagnosis leads to existing-care guidance.'])
            <div data-rf-existing-care hidden><x-alert>Your existing care comes first. <a href="{{ route('prediction.existing-care') }}">Continue to existing-care guidance</a>.</x-alert></div>
            <div class="assessment-review-grid">
                @include('partials.lifestyle-input', ['field' => 'Sex', 'label' => 'Which recorded sex category applies for this survey input?', 'options' => [0 => 'Female', 1 => 'Male'], 'help' => 'The source supports only these two categories. This limited input is not a judgement about gender identity; no unsupported answer is guessed.'])
                @include('partials.lifestyle-input', ['field' => 'age_years', 'label' => 'Age in completed years', 'kind' => 'number', 'min' => 18, 'max' => 99, 'help' => 'The detailed activity calculation supports ages 18–99. Your model age input is derived as the original survey age band.'])
            </div>
            <div class="assessment-review-grid">
                @include('partials.lifestyle-input', ['field' => 'height_cm', 'label' => 'Height (cm)', 'kind' => 'number', 'min' => 100, 'max' => 250, 'step' => 'any', 'help' => 'Use a height measurement you know, for example 170 cm.'])
                @include('partials.lifestyle-input', ['field' => 'weight_kg', 'label' => 'Weight (kg)', 'kind' => 'number', 'min' => 20, 'max' => 400, 'step' => 'any', 'help' => 'Use a measurement you know. BMI is calculated and rounded to match the model.'])
            </div>
            <output class="assessment-callout" data-rf-bmi aria-live="polite">Enter height and weight to see the calculated BMI.</output>
            <div class="assessment-controls" data-rf-controls hidden><span>Next: Health history</span><button type="button" data-rf-next>Continue</button></div>
        </x-card></section>
        <section class="assessment-step" data-rf-step="health" aria-labelledby="rf-health-heading"><x-card class="assessment-question-card">
            <h2 id="rf-health-heading" tabindex="-1" data-guide-target="assessment-questionnaire">Health history</h2>
            @include('partials.lifestyle-input', ['field' => 'HighBP', 'label' => 'Has a healthcare professional ever told you that you have high blood pressure?', 'options' => $yesNo, 'help' => 'Pregnancy-only and borderline/pre-high blood pressure are outside the source yes category. This does not ask for a current reading.'])
            @include('partials.lifestyle-input', ['field' => 'HighChol', 'label' => 'Has a healthcare professional ever told you that your blood cholesterol is high?', 'options' => $yesNo, 'help' => 'Use a known test history. Never-tested or unsure is not automatically No.'])
            @include('partials.lifestyle-input', ['field' => 'Smoker', 'label' => 'Have you smoked at least 100 cigarettes in your entire life?', 'options' => $yesNo, 'help' => 'About five packs of 20. Include former smoking; vaping alone is not this cigarette variable.'])
            @include('partials.lifestyle-input', ['field' => 'GenHlth', 'label' => 'In general, how would you describe your health?', 'options' => [1 => 'Excellent', 2 => 'Very good', 3 => 'Good', 4 => 'Fair', 5 => 'Poor'], 'help' => 'Choose your own overall description. It is not a clinical rating.'])
            <div class="assessment-controls" data-rf-controls hidden><button type="button" class="secondary" data-rf-back>Back</button><button type="button" data-rf-next>Continue</button></div>
        </x-card></section>
        <section class="assessment-step" data-rf-step="activity" aria-labelledby="rf-activity-heading"><x-card class="assessment-question-card">
            <h2 id="rf-activity-heading" tabindex="-1" data-guide-target="assessment-questionnaire">Physical activity</h2>
            <p>Think about the past month, excluding your regular job duties. Record actual activity types and usual frequency and duration. The survey calculation determines qualifying moderate-equivalent minutes; ordinary minutes are not automatically the same.</p>
            @include('partials.lifestyle-input', ['field' => 'activity_any', 'label' => 'Did you do any physical activity or exercise outside your regular job during the past month?', 'options' => ['yes' => 'Yes', 'no' => 'No'], 'help' => 'Include activity such as walking for exercise, gardening or sport. If you cannot answer, leave this unanswered and return later.'])
            <div data-rf-activities>
                @foreach ([0, 1] as $index)
                    <fieldset class="assessment-privacy"><legend>{{ $index === 0 ? 'Activity you spent the most time doing' : 'Other activity giving you the next most exercise' }}</legend>
                        @include('partials.lifestyle-input', ['field' => 'activities.'.$index.'.code', 'label' => $index === 0 ? 'First activity type' : 'Second activity type', 'options' => $index === 0 ? $activityOptions : ([88 => 'No other activity'] + $activityOptions), 'help' => 'Choose the closest exact activity from the survey list. Other means a known activity not listed; it does not mean Not sure.'])
                        <div data-rf-activity-details="{{ $index }}">
                            <div class="assessment-review-grid">
                                @include('partials.lifestyle-input', ['field' => 'activities.'.$index.'.frequency', 'label' => 'How many times?', 'kind' => 'number', 'min' => 1, 'max' => 99, 'help' => 'Count activity sessions, not days unless you did one session each day.'])
                                @include('partials.lifestyle-input', ['field' => 'activities.'.$index.'.period', 'label' => 'Frequency period', 'options' => ['week' => 'Per week', 'month' => 'Per month'], 'help' => 'Use your usual frequency during the past month.'])
                                @include('partials.lifestyle-input', ['field' => 'activities.'.$index.'.hours', 'label' => 'Usual hours each time', 'kind' => 'number', 'min' => 0, 'max' => 9, 'help' => 'For 45 minutes, enter 0 hours and 45 minutes.'])
                                @include('partials.lifestyle-input', ['field' => 'activities.'.$index.'.minutes', 'label' => 'Additional minutes each time', 'kind' => 'number', 'min' => 0, 'max' => 59, 'help' => 'For 1 hour 30 minutes, enter 1 hour and 30 minutes.'])
                            </div>
                        </div>
                    </fieldset>
                @endforeach
            </div>
            <p class="assessment-help">Some light, short or non-aerobic activities can produce zero qualifying minutes even when you reported activity. This is a survey definition, not a judgement about its value.</p>
            <div class="assessment-controls" data-rf-controls hidden><button type="button" class="secondary" data-rf-back>Back</button><button type="button" data-rf-next>Continue</button></div>
        </x-card></section>
        <section class="assessment-step" data-rf-step="diet" aria-labelledby="rf-diet-heading"><x-card class="assessment-question-card">
            <h2 id="rf-diet-heading" tabindex="-1" data-guide-target="assessment-questionnaire">Fruit and vegetables</h2>
            <p>For the past month, count how often you ate or drank each category, including meals and snacks at home or elsewhere. These are frequencies, not serving sizes. Use whole-number counts with a daily, weekly or monthly period.</p>
            @foreach (\App\Services\CdcLifestyleAssessment::FOODS as $field => [$label, $help])
                <fieldset class="assessment-privacy"><legend>{{ $label }}</legend>
                    @include('partials.lifestyle-input', ['field' => 'diet.'.$field.'.mode', 'label' => 'How often did you have '.$label.'?', 'options' => ['frequency' => 'Enter a frequency', 'never' => 'Never', 'less_monthly' => 'Less than once a month'], 'help' => $help])
                    <div class="assessment-review-grid" data-rf-diet-frequency="{{ $field }}">
                        @include('partials.lifestyle-input', ['field' => 'diet.'.$field.'.count', 'label' => 'Number of times', 'kind' => 'number', 'min' => 1, 'max' => 99, 'help' => 'For example, 3 times per week. Select Never separately for none.'])
                        @include('partials.lifestyle-input', ['field' => 'diet.'.$field.'.period', 'label' => 'Frequency period', 'options' => ['day' => 'Per day', 'week' => 'Per week', 'month' => 'Per month'], 'help' => 'Choose the period matching your count; do not enter grams, cups or portions.'])
                    </div>
                </fieldset>
            @endforeach
            <div class="assessment-controls"><button type="button" class="secondary" data-rf-back data-rf-controls hidden>Back</button><button type="submit" data-loading-label="Checking your answers…">Review Answers</button></div>
        </x-card></section>
        </div>
    </form>
</div>
@endsection
