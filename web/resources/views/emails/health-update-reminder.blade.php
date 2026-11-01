@extends('emails.layout')

@section('title', 'A reminder from CarePulse')
@section('preheader', 'Review your saved health information when convenient.')

@section('content')
    <h1 style="margin:0 0 16px;color:#20302E;font-size:24px;line-height:1.3;">A reminder from CarePulse</h1>
    <p style="margin:0 0 16px;">When convenient, review your saved health information and add any updates available to you. You do not need to obtain new tests to respond to this reminder.</p>
    <p style="margin:24px 0;">
        <a href="{{ $recordEntryUrl }}" style="display:inline-block;padding:12px 20px;border-radius:8px;background-color:#32756F;color:#FFFFFF;font-weight:700;text-decoration:none;">Review or update health information</a>
    </p>
    <p style="margin:0;color:#596763;font-size:14px;">If the button does not work, copy and paste this link into your browser:<br><a href="{{ $recordEntryUrl }}" style="color:#3F6388;word-break:break-all;">{{ $recordEntryUrl }}</a></p>
@endsection
