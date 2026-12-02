@extends('layouts.experience')
@section('title', 'Health Risk Assessment')
@section('authenticated-navigation', 'true')
@section('navigation')<x-app-navigation />@endsection

@section('content')
    <x-page-header eyebrow="A thoughtful check-in" title="Health Risk Assessment" description="Answer four sections about your health indicators, then review your answers before generating an experimental assessment." />
    <div class="assessment-intro">
        <p class="assessment-callout">CarePulse uses patterns from a US health survey. This assessment cannot diagnose diabetes or predict when it might develop, and has not been clinically validated for Malaysia.</p>
        <details class="assessment-privacy">
            <summary>How your information is used</summary>
            <p>Your answers, age, height and weight produce ten coded model inputs. After successful inference and saving, your signed-in account holds the answers, exact inputs, model version, score and explanation. Questionnaire snapshots are encrypted at rest. The local Python service receives the model inputs without your name or account ID. Your reviewed draft stays in your session for editing or retry and is cleared after saving.</p>
            <p>You can pause or leave at any point and continue using your health records and education without a score.</p>
        </details>
    </div>
    @if (session('status'))<x-alert>{{ session('status') }}</x-alert>@endif
    @if (isset($apiError))<x-alert type="error" role="alert">{{ $apiError }}</x-alert>@endif
    <noscript><p>All four sections are shown together without JavaScript. Select Review Answers to validate them before any model request.</p></noscript>

    <form method="POST" action="{{ route('prediction.review') }}" data-cdc-assessment data-start-section="{{ request('section', '') }}" data-guide-protect-unsaved novalidate>
        @csrf
        <section class="assessment-error-summary" id="assessment-error-summary" data-error-summary role="alert" tabindex="-1" @if (! $errors->any()) hidden @endif>
            <div class="assessment-error-heading">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3 2 21h20L12 3Z M12 9v5 M12 17v1" /></svg>
                <h2>Please complete the required questions</h2>
            </div>
            <p data-error-count>{{ count($errors->keys()) }} question(s) still need your attention. Review the highlighted questions before continuing.</p>
            <ul data-error-links>
                @foreach ($errors->messages() as $field => $messages)
                    <li><a href="#question-{{ $field }}" data-error-target="{{ $field }}">{{ $messages[0] }}</a></li>
                @endforeach
            </ul>
        </section>
        <div class="assessment-progress" data-assessment-progress hidden>
            <div><strong data-progress-label aria-live="polite">Before you begin</strong><span class="muted">4 sections · then review</span></div>
            <progress value="0" max="4" aria-label="Questionnaire sections reached" data-progress-bar></progress>
            <ol class="assessment-step-list">
                @foreach ($sections as $key => $section)<li data-step-label="{{ $key }}">{{ $section['title'] }}</li>@endforeach
            </ol>
        </div>
        <section class="assessment-step" data-assessment-step="intro" aria-labelledby="assessment-intro-heading">
            <div class="assessment-layout">
                <x-card class="assessment-question-card">
                    <p class="eyebrow">Before you begin</p>
                    <h2 id="assessment-intro-heading" tabindex="-1" data-guide-target="assessment-questionnaire">A quick check before we start</h2>
                    <div id="question-diagnosed" data-question="diagnosed" data-label="Previous diagnosis" tabindex="-1" @class(['assessment-question', 'assessment-question-invalid' => $errors->has('diagnosed')])>
                        <fieldset>
                            <legend>Have you already been diagnosed with diabetes or prediabetes by a healthcare professional? <span class="assessment-required">Required</span></legend>
                            <div class="assessment-options">
                                @foreach (['no' => 'No', 'yes' => 'Yes', 'unknown' => 'Not sure'] as $value => $label)
                                    <label class="assessment-option"><input type="radio" name="diagnosed" value="{{ $value }}" @checked((string) old('diagnosed', $answers['diagnosed'] ?? '') === $value) required aria-describedby="error-diagnosed"><span>{{ $label }}</span></label>
                                @endforeach
                            </div>
                        </fieldset>
                        <p class="assessment-field-error" id="error-diagnosed" data-input-error @if (! $errors->has('diagnosed')) hidden @endif>@error('diagnosed'){{ $message }}@enderror</p>
                    </div>
                    <div data-diagnosed-guidance hidden>
                        <h3>Your existing care comes first</h3>
                        <p>This classifier cannot confirm an existing diagnosis or replace professional care. Continue your agreed care and use your existing health information and education.</p>
                        <a href="{{ route('my-health') }}">My health information</a> · <a href="{{ route('education.index') }}">Health education</a>
                    </div>
                    <p class="assessment-help" data-unknown-guidance hidden>You can continue if you are unsure. This assessment cannot confirm whether you have diabetes; a healthcare professional may recommend appropriate testing.</p>
                    <a class="button secondary" href="{{ route('prediction.existing-care') }}" data-existing-care>Already diagnosed? View existing-care guidance</a>
                    <div class="assessment-controls" data-step-controls hidden><button type="button" data-continue>Begin questionnaire <x-icon size="16" /></button></div>
                </x-card>
                <aside class="assessment-guidance"><span class="icon-tile tone-teal"><x-icon name="shield" /></span><h3>Before your check-in</h3><p>Choose No or Not sure to begin. If you already have a diagnosis, your existing care and health information are the appropriate next step.</p><p>This preliminary answer provides context and is not a model input.</p></aside>
            </div>
        </section>
        @foreach ($sections as $key => $section)
            <section class="assessment-step" id="section-{{ $key }}" data-assessment-step="{{ $key }}" aria-labelledby="heading-{{ $key }}">
                <div class="assessment-layout">
                    <x-card class="assessment-question-card">
                        <p class="eyebrow">Section {{ $loop->iteration }} of {{ count($sections) }}</p>
                        <h2 id="heading-{{ $key }}" tabindex="-1" data-guide-target="assessment-questionnaire">{{ $section['title'] }}</h2>
                        @foreach ($section['questions'] as $name => $question)
                            <div id="question-{{ $name }}" data-question="{{ $name }}" data-label="{{ $question['label'] }}" data-guidance="{{ $question['help'] }}" tabindex="-1" @class(['assessment-question', 'assessment-question-invalid' => $errors->has($name)])>
                                @if (isset($question['options']) && count($question['options']) === 2)
                                    <fieldset>
                                        <legend>{{ $question['label'] }} <span class="assessment-required">Required</span></legend>
                                        <div class="assessment-options">
                                            @foreach ($question['options'] as $value => $label)
                                                <label class="assessment-option"><input id="input-{{ $name }}-{{ $value }}" type="radio" name="{{ $name }}" value="{{ $value }}" @checked((string) old($name, $answers[$name] ?? '') === (string) $value) required aria-describedby="help-{{ $name }} error-{{ $name }}" @if ($errors->has($name)) aria-invalid="true" @endif><span>{{ $label }}</span></label>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                @elseif (isset($question['options']))
                                    <label for="input-{{ $name }}">{{ $question['label'] }} <span class="assessment-required">Required</span></label>
                                    <select id="input-{{ $name }}" name="{{ $name }}" required aria-describedby="help-{{ $name }} error-{{ $name }}" @if ($errors->has($name)) aria-invalid="true" @endif>
                                        <option value="">Select an answer</option>
                                        @foreach ($question['options'] as $value => $label)<option value="{{ $value }}" @selected((string) old($name, $answers[$name] ?? '') === (string) $value)>{{ $label }}</option>@endforeach
                                    </select>
                                @else
                                    <label for="input-{{ $name }}">{{ $question['label'] }} ({{ $question['unit'] }}) <span class="assessment-required">Required</span></label>
                                    <input id="input-{{ $name }}" name="{{ $name }}" type="number" inputmode="{{ $question['step'] === 1 ? 'numeric' : 'decimal' }}" min="{{ $question['min'] }}" max="{{ $question['max'] }}" step="{{ $question['step'] }}" value="{{ old($name, $answers[$name] ?? '') }}" required aria-describedby="help-{{ $name }} error-{{ $name }}" @if ($errors->has($name)) aria-invalid="true" @endif>
                                @endif
                                <p class="assessment-help" id="help-{{ $name }}">{{ $question['help'] }}</p>
                                <details class="assessment-question-help"><summary>{{ $name === 'Sex' ? 'Prefer not to share this information?' : 'Not sure what to answer?' }}</summary><p>Check the definition above or your available records. You do not have to guess: you can <a href="{{ route('my-health') }}">pause and view My Health</a> or <a href="{{ route('education.index') }}">explore education</a> without generating a score. Keep this page open to retain answers while you check.</p></details>
                                <p class="assessment-field-error" id="error-{{ $name }}" data-input-error @if (! $errors->has($name)) hidden @endif>@error($name){{ $message }}@enderror</p>
                            </div>
                        @endforeach
                        @if ($key === 'about')<output class="assessment-callout" data-bmi-output aria-live="polite">Enter height and weight to see your calculated BMI.</output>@endif
                        <div class="assessment-controls" data-step-controls hidden>
                            <button type="button" class="secondary" data-back>Back</button>
                            @if (! $loop->last)<button type="button" data-continue>Continue <x-icon size="16" /></button>@endif
                        </div>
                        @if ($loop->last)<button class="assessment-review-button" type="submit" data-review-submit>Review Answers <x-icon size="16" /></button>@endif
                    </x-card>
                    <aside class="assessment-guidance"><span class="icon-tile tone-blue"><x-icon name="book" /></span><h3>Why we ask</h3><p>{{ $section['guidance'] }}</p><div class="assessment-context"><h4>How to answer</h4><p data-context-text>Focus on a question to see its specific guidance here.</p></div></aside>
                </div>
            </section>
        @endforeach
    </form>
@endsection
