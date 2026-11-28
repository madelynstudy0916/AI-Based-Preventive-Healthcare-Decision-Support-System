@extends('emails.layout')

@section('title', $headingText)
@section('preheader', $bodyText)
@section('content')
    <h1 style="margin:0 0 16px;color:#20302E;font-size:24px;line-height:1.3;">{{ $headingText }}</h1>
    <p style="margin:0 0 16px;">{{ $bodyText }}</p>
    <p style="margin:24px 0;">
        <a href="{{ $notificationUrl }}" style="display:inline-block;padding:12px 20px;border-radius:8px;background-color:#32756F;color:#FFFFFF;font-weight:700;text-decoration:none;">{{ $buttonText }}</a>
    </p>
    <p style="margin:0;color:#596763;font-size:14px;">If the button does not work, copy and paste this link into your browser:<br><a href="{{ $notificationUrl }}" style="color:#3F6388;word-break:break-all;">{{ $notificationUrl }}</a></p>
    @if ($preferenceUrl)
        <p style="margin:16px 0 0;color:#596763;font-size:14px;"><a href="{{ $preferenceUrl }}" style="color:#3F6388;">Manage notification preferences</a></p>
    @endif
@endsection
