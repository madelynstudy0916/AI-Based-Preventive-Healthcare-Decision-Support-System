@extends('emails.layout')

@section('title', 'Your CarePulse assessment is ready')
@section('preheader', 'Your assessment has been saved. Sign in to view your result and available preventive guidance.')

@section('content')
    <h1 style="margin:0 0 16px;color:#20302E;font-size:24px;line-height:1.3;">Your CarePulse assessment is ready</h1>
    <p style="margin:0 0 16px;">Your assessment has been saved. Sign in to view your result and the preventive guidance available in CarePulse.</p>

    <p style="margin:24px 0;">
        <a href="{{ $reportUrl }}" style="display:inline-block;padding:12px 20px;border-radius:8px;background-color:#32756F;color:#FFFFFF;font-weight:700;text-decoration:none;">View assessment</a>
    </p>
    <p style="margin:0;color:#596763;font-size:14px;">If the button does not work, copy and paste this link into your browser:<br><a href="{{ $reportUrl }}" style="color:#3F6388;word-break:break-all;">{{ $reportUrl }}</a></p>
@endsection
