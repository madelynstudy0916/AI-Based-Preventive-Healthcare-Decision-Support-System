@extends('emails.layout')

@section('title', 'Your CarePulse assessment report is ready')
@section('preheader', 'Your assessment has been saved and your report is ready to view.')

@section('content')
    <h1 style="margin:0 0 16px;color:#20302E;font-size:24px;line-height:1.3;">Your assessment report is ready</h1>
    <p style="margin:0 0 16px;">Your assessment has been saved. Sign in to CarePulse to review the model-based outcome classification result in your report. This result is not a confirmed diagnosis or a future disease probability.</p>

    @if ($includesAlert)
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:20px 0;background-color:#FFF8E8;border-left:4px solid #DEAC4C;">
            <tr>
                <td style="padding:14px 16px;">
                    <h2 style="margin:0 0 8px;color:#20302E;font-size:17px;">An alert is available in your report</h2>
                    <p style="margin:0;">A non-diagnostic alert was generated because the model score met the project's training-selected threshold. This is not a diagnosis or a clinically validated risk category. Sign in to read the explanation and report.</p>
                </td>
            </tr>
        </table>
    @endif

    <p style="margin:24px 0;">
        <a href="{{ $reportUrl }}" style="display:inline-block;padding:12px 20px;border-radius:8px;background-color:#32756F;color:#FFFFFF;font-weight:700;text-decoration:none;">Open your report</a>
    </p>
    <p style="margin:0;color:#596763;font-size:14px;">If the button does not work, copy and paste this link into your browser:<br><a href="{{ $reportUrl }}" style="color:#3F6388;word-break:break-all;">{{ $reportUrl }}</a></p>
@endsection
