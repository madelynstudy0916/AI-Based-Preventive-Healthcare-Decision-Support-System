@extends('emails.layout')

@section('title', 'Reset your CarePulse password')
@section('preheader', 'Use this link to choose a new CarePulse password.')

@section('content')
    <h1 style="margin:0 0 16px;color:#20302E;font-size:24px;line-height:1.3;">Reset your password</h1>
    <p style="margin:0 0 16px;">We received a request to reset the password for your CarePulse account. Use the button below to choose a new password. This link expires in {{ $expireMinutes }} minutes and can be used only once.</p>
    <p style="margin:24px 0;">
        <a href="{{ $resetUrl }}" style="display:inline-block;padding:12px 20px;border-radius:8px;background-color:#32756F;color:#FFFFFF;font-weight:700;text-decoration:none;">Choose a new password</a>
    </p>
    <p style="margin:0;color:#596763;font-size:14px;">If the button does not work, copy and paste this link into your browser:<br><a href="{{ $resetUrl }}" style="color:#3F6388;word-break:break-all;">{{ $resetUrl }}</a></p>
    <p style="margin:16px 0 0;">If you did not request a password reset, you can ignore this email.</p>
@endsection
