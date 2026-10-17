<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>@yield('title', 'CarePulse')</title>
</head>
<body style="margin:0;padding:0;background-color:#FAF7F5;color:#20302E;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">@yield('preheader')</div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#FAF7F5;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="width:100%;max-width:600px;background-color:#FFFFFF;border:1px solid #DCE5E1;border-radius:12px;">
                    <tr>
                        <td style="padding:24px 28px 12px;border-bottom:1px solid #DCE5E1;">
                            <span style="color:#32756F;font-size:22px;font-weight:700;">CarePulse</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px 28px;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px 24px;border-top:1px solid #DCE5E1;color:#596763;font-size:13px;">
                            This message relates to your CarePulse account. It does not replace advice from a qualified healthcare professional.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
