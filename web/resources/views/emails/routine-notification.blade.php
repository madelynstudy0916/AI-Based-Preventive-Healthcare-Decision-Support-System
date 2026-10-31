@extends('emails.layout')

@section('title', 'An update from CarePulse')
@section('preheader', 'Sign in to review your notifications.')
@section('content')
    <h1>An update from CarePulse</h1>
    <p>You have an update in CarePulse. Sign in to review your notifications.</p>
    <p><a href="{{ $notificationUrl }}">Open CarePulse notifications</a></p>
@endsection
