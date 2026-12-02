@extends('layouts.experience')
@section('title', 'Review Detailed Lifestyle Assessment')
@section('authenticated-navigation', 'true')
@section('navigation')<x-app-navigation />@endsection
@section('content')
    <x-page-header eyebrow="All four sections complete" title="Review your detailed assessment" description="Check the original answers and the calculated survey features before confirming. No model prediction has been made yet." />
    @if (isset($apiError))<x-alert type="error">{{ $apiError }}</x-alert>@endif
    @if ($errors->any())<x-alert type="error">@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach</x-alert>@endif
    @foreach ($draft['warnings'] ?? [] as $warning)<x-alert type="warning">{{ $warning }} Return to the questionnaire if a count or period needs correction.</x-alert>@endforeach
    <p class="assessment-callout">Previous diabetes or prediabetes diagnosis: <strong>{{ $draft['inputs']['diagnosed'] === 'unknown' ? 'Not sure' : 'No' }}</strong>. This context is not a model input. Your answers describe the past month and are separate from ongoing My Health measurements.</p>
    <div class="assessment-review-grid" data-guide-state="review">
        @foreach ($summary as $key => $section)<x-card :data-guide-target="$loop->first ? 'assessment-questionnaire' : false"><div class="section-intro"><h2>{{ $section['title'] }}</h2><a href="{{ route('prediction.create', ['section' => $key]) }}#rf-{{ $key }}-heading">Edit this section</a></div><dl class="assessment-answer-list">@foreach ($section['answers'] as $label => $answer)<div><dt>{{ $label }}</dt><dd>{{ $answer }}</dd></div>@endforeach</dl></x-card>@endforeach
    </div>
    <x-card><h2>Confirm your assessment</h2><p>The Random Forest classifies patterns associated with reported diabetes status in a US survey. Class 1 represents reported diabetes; class 0 includes other statuses such as prediabetes and pregnancy-only diabetes. Neither class confirms or excludes a diagnosis.</p><p>This is a controlled FYP prototype. Scores are not calibrated personal disease probabilities, and do not predict future onset. The model has not been clinically validated for Malaysian users.</p>
        <form method="POST" action="{{ route('prediction.store') }}" data-loading-overlay data-loading-message="Preparing your assessment…">@csrf<input type="hidden" name="assessment_token" value="{{ $draft['token'] }}"><label class="assessment-confirmation"><input type="checkbox" name="confirmed" value="1" required><span>I have checked my answers and understand these limitations. Save my answers and generate my experimental assessment.</span></label><div class="assessment-controls"><a class="button secondary" href="{{ route('prediction.create') }}">Back to questionnaire</a><button type="submit" data-loading-label="Generating your assessment…">Generate My Assessment</button></div></form>
    </x-card>
@endsection
