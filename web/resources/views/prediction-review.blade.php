@extends('layouts.experience')
@section('title', 'Review Your Assessment')
@section('authenticated-navigation', 'true')
@section('navigation')<x-app-navigation />@endsection
@section('content')
    <x-page-header eyebrow="All 4 sections complete" title="Review your answers" description="Check your information before generating an experimental assessment. Editing a section retains your other answers. Results depend on the accuracy of the information you provide." />
    @if (isset($apiError))<x-alert type="error">{{ $apiError }}</x-alert>@endif
    @if ($errors->any())<x-alert type="error">@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach</x-alert>@endif
    <p class="assessment-callout">These answers are a snapshot for this specific risk assessment and its prediction. They are separate from ongoing My Health measurements; adding or editing those measurements will not automatically update this assessment.</p>
    <p class="assessment-callout">Previous diabetes or prediabetes diagnosis: <strong>{{ $draft['inputs']['diagnosed'] === 'unknown' ? 'Not sure' : 'No' }}</strong>. This answer provides context and is not one of the ten model inputs.</p>
    <div class="assessment-review-grid" data-guide-state="review">
        @foreach ($summary as $key => $section)
            <x-card :data-guide-target="$loop->first ? 'assessment-questionnaire' : false"><div class="section-intro"><h2>{{ $section['title'] }}</h2><a href="{{ route('prediction.create', ['section' => $key]) }}#section-{{ $key }}">Edit {{ strtolower($section['title']) }}</a></div><dl class="assessment-answer-list">@foreach ($section['answers'] as $label => $answer)<div><dt>{{ $label }}</dt><dd>{{ $answer }}</dd></div>@endforeach</dl></x-card>
        @endforeach
    </div>
    <x-card class="assessment-submit-card"><h2>Ready to generate your assessment?</h2><p>Calculated BMI: <strong>{{ number_format($draft['bmi'], 2) }} kg/m²</strong>. We round BMI to a whole number for the trained model. Age band: <strong>{{ \App\Services\CdcAssessment::AGE_BANDS[$draft['features']['Age']] }}</strong>.</p><p>This experimental model classifies patterns in a US survey. It is not a medical test, has not been clinically validated for Malaysia and does not predict future diabetes onset within a defined period. The score is not a clinically validated disease probability.</p>
        <form method="POST" action="{{ route('prediction.store') }}" data-loading-overlay data-loading-message="Preparing your assessment…">@csrf<input type="hidden" name="assessment_token" value="{{ $draft['token'] }}"><label class="assessment-confirmation"><input type="checkbox" name="confirmed" value="1" required><span>I have reviewed my answers and understand these prototype limitations. Save my answers and generate my assessment.</span></label><div class="assessment-controls"><a class="button secondary" href="{{ route('prediction.create') }}">Back to questionnaire</a><button type="submit" data-loading-label="Generating your assessment…">Generate My Assessment</button></div></form>
    </x-card>
@endsection
