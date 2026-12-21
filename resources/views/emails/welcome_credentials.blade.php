@extends('emails.layout', ['preheader' => 'Your ' . ($accountType ?? 'Portal') . ' login credentials for ' . config('app.name', 'Pristine Agro')])

@section('hero')
<div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #0D7A43; margin-bottom: 10px;">
    OFFICIAL ONBOARDING &nbsp;&bull;&nbsp; PORTAL ACCESS GRANTED
</div>

<h1 style="margin: 0 0 14px 0; font-family: 'Manrope', 'Google Sans', 'SF Pro Display', 'Segoe UI', 'Helvetica Neue', Arial, sans-serif; font-size: 27px; font-weight: 800; line-height: 1.24; letter-spacing: -0.03em; color: #0D7A43;">
    Welcome, {{ $recipientName }}<br />
    {{ $accountType }} Portal
</h1>

<p style="margin: 0 auto 24px auto; max-width: 455px; font-size: 13px; line-height: 1.75; color: #4A5568;">
    Your <strong style="color: #1E293B;">{{ $accountType }}</strong> account has been provisioned. Review your official system credentials below to sign in to your dedicated banking workspace.
</p>

<table role="presentation" border="0" cellpadding="0" cellspacing="0" align="center" style="margin: 0 auto;">
    <tr>
        <td align="center" bgcolor="#24352D" style="background-color: #24352D; border-radius: 2px;">
            <a href="{{ $magicLoginUrl ?: $loginUrl }}" target="_blank" class="cta-btn" style="display: inline-block; background-color: #24352D; color: #FFFFFF; font-size: 12.5px; font-weight: 700; text-decoration: none; padding: 12px 28px; border-radius: 2px;">
                {{ !empty($magicLoginUrl) ? 'Sign In to Portal (Instant Access)' : 'Sign In to Portal' }}
            </a>
        </td>
    </tr>
</table>
@endsection

@section('content')
@if(!empty($customMessage))
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin-bottom: 24px;">
    <tr>
        <td bgcolor="#F3F5FB" style="background-color: #F3F5FB; border-left: 3px solid #0D7A43; padding: 14px 18px; font-size: 12.5px; line-height: 1.6; color: #334155;">
            <strong style="color: #0D7A43;">Official Notice:</strong> {{ $customMessage }}
        </td>
    </tr>
</table>
@endif

<!-- CREDENTIALS SPECIFICATIONS CARD -->
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#F8FAFC" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; margin-bottom: 24px;">
    <tr>
        <td style="padding: 20px 22px;">
            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                <!-- ROW 1: Login Email & Temporary Password -->
                <tr>
                    <td width="48%" class="spec-cell" valign="top" style="vertical-align: top; padding-bottom: 16px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 5px;">
                            Login Email / Username
                        </div>
                        <div style="font-size: 13.5px; font-weight: 600; color: #1E293B; word-break: break-all;">
                            {{ $loginEmail }}
                        </div>
                    </td>
                    <td width="4%" class="spec-spacer">&nbsp;</td>
                    <td width="48%" class="spec-cell" valign="top" style="vertical-align: top; padding-bottom: 16px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 5px;">
                            Temporary Password
                        </div>
                        <div style="font-family: 'IBM Plex Mono', ui-monospace, 'SF Mono', Menlo, Consolas, monospace; font-size: 14px; font-weight: 700; letter-spacing: 0.04em; color: #111827; word-break: break-all;">
                            {{ $rawPassword }}
                        </div>
                    </td>
                </tr>

                <tr>
                    <td colspan="3" style="border-top: 1px solid #E2E8F0; font-size: 1px; line-height: 1px; height: 1px;">&nbsp;</td>
                </tr>

                <!-- ROW 2: Account Role & Branch -->
                <tr>
                    <td width="48%" class="spec-cell" valign="top" style="vertical-align: top; padding-top: 16px; @if(!empty($identifier)) padding-bottom: 16px; @endif">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 5px;">
                            Account Role / Designation
                        </div>
                        <div style="font-size: 13px; font-weight: 600; color: #1E293B;">
                            {{ $accountType }}@if(!empty($roleOrRank)) &bull; {{ $roleOrRank }}@endif
                        </div>
                    </td>
                    <td width="4%" class="spec-spacer">&nbsp;</td>
                    <td width="48%" class="spec-cell @if(empty($identifier)) spec-cell-last @endif" valign="top" style="vertical-align: top; padding-top: 16px; @if(!empty($identifier)) padding-bottom: 16px; @endif">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 5px;">
                            Assigned Branch
                        </div>
                        <div style="font-size: 13px; font-weight: 600; color: #1E293B;">
                            {{ $branchName ?: 'Central Administration' }}
                        </div>
                    </td>
                </tr>

                @if(!empty($identifier))
                <tr>
                    <td colspan="3" style="border-top: 1px solid #E2E8F0; font-size: 1px; line-height: 1px; height: 1px;">&nbsp;</td>
                </tr>

                <!-- ROW 3: Official Reference Identifier -->
                <tr>
                    <td colspan="3" class="spec-cell spec-cell-last" valign="top" style="vertical-align: top; padding-top: 16px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 5px;">
                            Official Reference Identifier
                        </div>
                        <div style="font-family: 'IBM Plex Mono', ui-monospace, 'SF Mono', Menlo, Consolas, monospace; font-size: 13.5px; font-weight: 700; color: #0D7A43;">
                            {{ $identifier }}
                        </div>
                    </td>
                </tr>
                @endif
            </table>
        </td>
    </tr>
</table>

<!-- SECURITY GUIDELINES -->
<div style="border-top: 1px solid #E2E8F0; padding-top: 16px; font-size: 12px; line-height: 1.75; color: #4A5568;">
    <strong style="color: #1E293B;">Security guidelines:</strong><br />
    1. Sign in using the temporary credentials above and update your password in Profile Settings immediately.<br />
    2. Never share your login details, temporary password, or OTP with anyone.<br />
    3. Verify you are signing in only on the official domain: <strong style="color: #1E293B;">{{ parse_url($loginUrl, PHP_URL_HOST) ?? url('/') }}</strong>.
</div>
@endsection
