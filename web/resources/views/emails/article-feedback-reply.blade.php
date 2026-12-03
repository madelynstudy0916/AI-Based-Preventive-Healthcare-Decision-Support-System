@extends('emails.layout')

@section('title', 'CarePulse replied to your article feedback')
@section('preheader', 'Sign in to read the private reply.')
@section('content')
    <h1 style="margin:0 0 16px;color:#20302E;font-size:24px;line-height:1.3;">CarePulse replied to your article feedback</h1>
    <p style="margin:0 0 16px;">An administrator has replied to your feedback on “{{ $articleTitle }}”. Sign in to read the reply privately.</p>
    <p style="margin:24px 0;">
        <a href="{{ $replyUrl }}" style="display:inline-block;padding:12px 20px;border-radius:8px;background-color:#32756F;color:#FFFFFF;font-weight:700;text-decoration:none;">View reply</a>
    </p>
    <p style="margin:0;color:#596763;font-size:14px;">If the button does not work, copy and paste this link into your browser:<br><a href="{{ $replyUrl }}" style="color:#3F6388;word-break:break-all;">{{ $replyUrl }}</a></p>
@endsection
