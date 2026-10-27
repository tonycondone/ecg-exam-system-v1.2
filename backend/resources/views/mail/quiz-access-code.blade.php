<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Your access code for {{ $quizTitle }}</title>
</head>
<body style="margin:0;padding:0;background:#eef2f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f9;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:8px;border:1px solid #dbe3f0;">
<tr><td style="padding:20px 28px;border-bottom:4px solid #0d4fc4;">
    <p style="margin:0;font-size:13px;color:#6b7280;">ECG Training Centre</p>
    <h1 style="margin:4px 0 0;font-size:20px;color:#111827;">{{ $quizTitle }}</h1>
</td></tr>
<tr><td style="padding:24px 28px;font-size:15px;line-height:1.6;">
    <p style="margin:0 0 16px;">Hello {{ $name }},</p>
    <p style="margin:0 0 16px;">You have been invited to take this quiz{{ $jobRole ? ' for the '.$jobRole.' role' : '' }}.</p>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 20px;font-size:15px;">
        <tr><td style="padding:2px 16px 2px 0;color:#6b7280;">Opens</td><td>{{ $opens }}</td></tr>
        <tr><td style="padding:2px 16px 2px 0;color:#6b7280;">Closes</td><td>{{ $closes }}</td></tr>
        <tr><td style="padding:2px 16px 2px 0;color:#6b7280;">Time allowed</td><td>{{ $duration }}, from when you start</td></tr>
    </table>

    <p style="margin:0 0 8px;">Your access code:</p>
    <p style="margin:0 0 20px;font-size:28px;font-weight:bold;letter-spacing:4px;font-family:Consolas,'Courier New',monospace;color:#0d4fc4;">{{ $code }}</p>

    <p style="margin:0 0 8px;">To start, go to <a href="{{ $link }}" style="color:#0d4fc4;">{{ $link }}</a> and enter:</p>
    <ul style="margin:0 0 20px;padding-left:20px;">
        <li>your email: <strong>{{ $email }}</strong></li>
        <li>the access code above</li>
    </ul>

    @if ($instructions)
    <p style="margin:0 0 4px;font-weight:bold;">Instructions</p>
    <p style="margin:0 0 20px;white-space:pre-line;">{{ $instructions }}</p>
    @endif

    <p style="margin:0;font-size:13px;color:#6b7280;">The code only works while the quiz is open, and only for you. Keep it private. If you get more than one of these emails, use the code in the latest one.</p>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
