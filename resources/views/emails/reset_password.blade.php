@extends('emails.layout', ['preheader' => 'Password reset request for your account', 'showAppBadges' => str_contains(strtolower($accountType ?? ''), 'agent')])

@section('hero')
<div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #B45309; margin-bottom: 10px;">
    Security Notification &nbsp;&bull;&nbsp; Password Reset
</div>

<h1 style="margin: 0 0 14px 0; font-family: 'Manrope', 'Google Sans', 'SF Pro Display', 'Segoe UI', 'Helvetica Neue', Arial, sans-serif; font-size: 27px; font-weight: 800; line-height: 1.24; letter-spacing: -0.03em; color: #0D7A43;">
    Reset Your Password
</h1>

<p style="margin: 0 auto 24px auto; max-width: 455px; font-size: 13px; line-height: 1.75; color: #4A5568;">
    Hello <strong style="color: #1E293B;">{{ $recipientName }}</strong>, we received a request to reset the password for your <strong style="color: #1E293B;">{{ $accountType }}</strong> account associated with <strong style="color: #1E293B;">{{ $loginEmail }}</strong>.
</p>

<table role="presentation" border="0" cellpadding="0" cellspacing="0" align="center" style="margin: 0 auto;">
    <tr>
        <td align="center" bgcolor="#24352D" style="background-color: #24352D; border-radius: 2px;">
            <a href="{{ $resetUrl }}" target="_blank" class="cta-btn" style="display: inline-block; background-color: #24352D; color: #FFFFFF; font-size: 12.5px; font-weight: 700; text-decoration: none; padding: 12px 28px; border-radius: 2px;">
                Reset Password
            </a>
        </td>
    </tr>
</table>
@endsection

@section('content')
<!-- REQUEST SPECIFICATIONS CARD -->
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#F8FAFC" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; margin-bottom: 24px;">
    <tr>
        <td style="padding: 20px 22px;">
            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                <tr>
                    <td width="48%" class="spec-cell" valign="top" style="vertical-align: top; padding-bottom: 14px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 4px;">Account Email</div>
                        <div style="font-size: 13px; font-weight: 600; color: #1E293B; word-break: break-all;">{{ $loginEmail }}</div>
                    </td>
                    <td width="4%" class="spec-spacer">&nbsp;</td>
                    <td width="48%" class="spec-cell" valign="top" style="vertical-align: top; padding-bottom: 14px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 4px;">Link Validity</div>
                        <div style="font-family: 'IBM Plex Mono', ui-monospace, 'SF Mono', Menlo, Consolas, monospace; font-size: 13.5px; font-weight: 700; color: #0D7A43;">
                            {{ $expireMinutes }} Minutes
                        </div>
                    </td>
                </tr>
                <tr>
                    <td colspan="3" style="border-top: 1px solid #E2E8F0; font-size: 1px; line-height: 1px; height: 1px;">&nbsp;</td>
                </tr>
                <tr>
                    <td colspan="3" class="spec-cell spec-cell-last" valign="top" style="vertical-align: top; padding-top: 14px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 4px;">Portal Access Level</div>
                        <div style="font-size: 13px; font-weight: 600; color: #1E293B;">{{ $accountType }}</div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<!-- FALLBACK DIRECT URL -->
<div style="font-size: 12px; line-height: 1.7; color: #4A5568; margin-bottom: 18px;">
    <strong style="color: #1E293B;">Direct Reset Link:</strong>
    <a href="{{ $resetUrl }}" target="_blank" style="color: #0D7A43; text-decoration: underline; word-break: break-all;">{{ $resetUrl }}</a>
</div>

<!-- SECURITY GUIDELINES -->
<div style="border-top: 1px solid #E2E8F0; padding-top: 16px; font-size: 12px; line-height: 1.75; color: #4A5568;">
    <strong style="color: #1E293B;">Security guidelines:</strong><br />
    1. This password reset link is single-use and expires automatically in <strong>{{ $expireMinutes }} minutes</strong>.<br />
    2. If you did not request a password reset, no action is needed — your existing password remains secure.<br />
    3. Never share your password or reset link with anyone.
</div>
@endsection
