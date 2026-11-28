@extends('emails.layout')

@section('title', 'A reminder to update your health information')
@section('preheader', 'Your selected CarePulse health-update reminder is due.')

@section('content')
    <h1 style="margin:0 0 16px;color:#20302E;font-size:24px;line-height:1.3;">A reminder to update your health information</h1>
    <p style="margin:0 0 16px;">Your selected health-update reminder is due. Add any new measurements or notes to keep your CarePulse records current.</p>
    <p style="margin:24px 0;">
        <a href="{{ $recordEntryUrl }}" style="display:inline-block;padding:12px 20px;border-radius:8px;background-color:#32756F;color:#FFFFFF;font-weight:700;text-decoration:none;">Add health update</a>
    </p>
    <p style="margin:0;color:#596763;font-size:14px;">If the button does not work, copy and paste this link into your browser:<br><a href="{{ $recordEntryUrl }}" style="color:#3F6388;word-break:break-all;">{{ $recordEntryUrl }}</a></p>
    @if ($preferenceUrl)
        <p style="margin:16px 0 0;color:#596763;font-size:14px;"><a href="{{ $preferenceUrl }}" style="color:#3F6388;">Manage notification preferences</a></p>
    @endif
@endsection
