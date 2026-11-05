@extends('layouts.experience')
@section('title', 'Your existing care')
@section('authenticated-navigation', 'true')
@section('navigation')<x-app-navigation />@endsection
@section('content')
    <x-page-header eyebrow="Your health information" title="Your existing care comes first" description="This model cannot confirm or reassess an existing diagnosis of diabetes or prediabetes." />
    <x-card><h2>Keep your care connected</h2><p>The CDC model classifies patterns of survey-reported status. Running it again would not be a medical test of an existing diagnosis. This interface safeguard does not mean that diagnosed respondents were excluded from the source dataset.</p><p>Continue the care agreed with your healthcare professional. You can review saved measurements, record updates and explore CarePulse education.</p><div class="experience-actions"><a class="button" href="{{ route('health-records.index') }}">My health information</a><a class="button secondary" href="{{ route('health-records.create') }}">Add a health update</a><a class="text-action" href="{{ route('education.index') }}">Explore health education</a></div></x-card>
@endsection
