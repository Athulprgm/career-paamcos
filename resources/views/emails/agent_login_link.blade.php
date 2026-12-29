@extends('emails.layout', ['preheader' => 'Your direct 1-click Agent Portal sign-in link', 'showAppBadges' => true])

@section('hero')
<div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #0D7A43; margin-bottom: 10px;">
    DIRECT ACCESS &nbsp;&bull;&nbsp; FREE FIELD AGENT
</div>

<h1 style="margin: 0 0 14px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 27px; font-weight: 700; line-height: 1.24; letter-spacing: -0.02em; color: #0D7A43;">
    Sign in to your Agent Portal.
</h1>

<p style="margin: 0 auto 24px auto; max-width: 445px; font-size: 13px; line-height: 1.75; color: #4A5568;">
    Hello <strong style="color: #1E293B;">{{ $agent->name }}</strong>, use your cryptographically signed link below to enter your Free Field agent workspace directly without typing your password.
</p>

<table role="presentation" border="0" cellpadding="0" cellspacing="0" align="center" style="margin: 0 auto;">
    <tr>
        <td align="center" bgcolor="#24352D" style="background-color: #24352D; border-radius: 2px;">
            <a href="{{ $loginLink }}" target="_blank" class="cta-btn" style="display: inline-block; background-color: #24352D; color: #FFFFFF; font-size: 12.5px; font-weight: 700; text-decoration: none; padding: 12px 28px; border-radius: 2px;">
                Sign in to Agent Portal
            </a>
        </td>
    </tr>
</table>
@endsection

@section('content')
<!-- ACCOUNT DETAILS SUMMARY (FREE FIELD — ZERO BRANCH ASSIGNMENT) -->
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#F8FAFC" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; margin-bottom: 24px;">
    <tr>
        <td style="padding: 20px 22px;">
            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                <tr>
                    <td width="48%" class="spec-cell" valign="top" style="vertical-align: top; padding-bottom: 14px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 4px;">Agent ID</div>
                        <div style="font-family: 'IBM Plex Mono', ui-monospace, 'SF Mono', Menlo, Consolas, monospace; font-size: 13.5px; font-weight: 700; color: #1E293B;">
                            {{ $agent->member_code ?? $agent->agent_id }}
                        </div>
                    </td>
                    <td width="4%" class="spec-spacer">&nbsp;</td>
                    <td width="48%" class="spec-cell" valign="top" style="vertical-align: top; padding-bottom: 14px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 4px;">Registered Email</div>
                        <div style="font-size: 13px; font-weight: 600; color: #1E293B; word-break: break-all;">{{ $agent->email }}</div>
                    </td>
                </tr>
                <tr>
                    <td colspan="3" style="border-top: 1px solid #E2E8F0; font-size: 1px; line-height: 1px; height: 1px;">&nbsp;</td>
                </tr>
                <tr>
                    <td width="48%" class="spec-cell" valign="top" style="vertical-align: top; padding-top: 14px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 4px;">Designation &bull; Mode</div>
                        <div style="font-size: 13px; font-weight: 600; color: #1E293B;">
                            {{ $agent->rank?->name ?? 'Associate' }} &bull; <span style="color: #0D7A43; font-weight: 700;">Free Field</span>
                        </div>
                    </td>
                    <td width="4%" class="spec-spacer">&nbsp;</td>
                    <td width="48%" class="spec-cell spec-cell-last" valign="top" style="vertical-align: top; padding-top: 14px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 4px;">Valid Until</div>
                        <div style="font-size: 13px; font-weight: 700; color: #0D7A43;">
                            {{ $expiresAt ? $expiresAt->format('d M Y, h:i A') : 'Valid for 7 days' }}
                        </div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<!-- FALLBACK LINK & SECURITY GUIDELINES -->
<div style="font-size: 12px; line-height: 1.7; color: #4A5568; margin-bottom: 14px;">
    <strong style="color: #1E293B;">Direct Link:</strong>
    <a href="{{ $loginLink }}" target="_blank" style="color: #0D7A43; text-decoration: underline; word-break: break-all;">{{ $loginLink }}</a>
</div>

<div style="font-size: 12px; line-height: 1.7; color: #4A5568; margin-bottom: 18px;">
    <strong style="color: #1E293B;">Mobile App:</strong>
    <a href="{{ route('app.download') }}" target="_blank" style="color: #0D7A43; text-decoration: underline; font-weight: 600;">Open Official Download Page (APK / Google Play)</a>
</div>

<div style="border-top: 1px solid #E2E8F0; padding-top: 16px; font-size: 12px; line-height: 1.7; color: #4A5568;">
    <strong style="color: #1E293B;">Security guidelines:</strong> This sign-in link carries an encrypted signature exclusive to your account and expires after 7 days. Never share or forward this message.
</div>
@endsection
