@extends('emails.layout')

@section('title', 'A reminder from CarePulse')
@section('preheader', 'Sign in to CarePulse when you are ready to update your information.')

@section('content')
    <h1 style="margin:0 0 16px;color:#20302E;font-size:24px;line-height:1.3;">A reminder from CarePulse</h1>
    <p style="margin:0 0 16px;">When you are ready, sign in to CarePulse to update your health information. You can add an update whenever appropriate.</p>
    <p style="margin:24px 0;">
        <a href="{{ $signInUrl }}" style="display:inline-block;padding:12px 20px;border-radius:8px;background-color:#32756F;color:#FFFFFF;font-weight:700;text-decoration:none;">Sign in to CarePulse</a>
    </p>
    <p style="margin:0;color:#596763;font-size:14px;">If the button does not work, copy and paste this link into your browser:<br><a href="{{ $signInUrl }}" style="color:#3F6388;word-break:break-all;">{{ $signInUrl }}</a></p>
@endsection
