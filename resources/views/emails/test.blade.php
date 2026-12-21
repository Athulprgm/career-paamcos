@extends('emails.layout', ['preheader' => 'Operational verification notification from ' . config('app.name')])

@section('hero')
<div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #0D7A43; margin-bottom: 10px;">
    SMTP DIAGNOSTIC &nbsp;&bull;&nbsp; DELIVERY VERIFIED
</div>

<h1 style="margin: 0 0 14px 0; font-family: 'Manrope', 'Google Sans', 'SF Pro Display', 'Segoe UI', 'Helvetica Neue', Arial, sans-serif; font-size: 27px; font-weight: 800; line-height: 1.24; letter-spacing: -0.03em; color: #0D7A43;">
    Mail Delivery System Verified
</h1>

<p style="margin: 0 auto 24px auto; max-width: 455px; font-size: 13px; line-height: 1.75; color: #4A5568;">
    This automated transmission confirms that outbound SMTP delivery for <strong style="color: #1E293B;">{{ config('app.name', 'Pristine Agro') }}</strong> is configured, verified, and ready for production notifications.
</p>

<table role="presentation" border="0" cellpadding="0" cellspacing="0" align="center" style="margin: 0 auto;">
    <tr>
        <td align="center" bgcolor="#24352D" style="background-color: #24352D; border-radius: 2px;">
            <a href="{{ config('app.url', 'http://localhost:8000') }}" target="_blank" class="cta-btn" style="display: inline-block; background-color: #24352D; color: #FFFFFF; font-size: 12.5px; font-weight: 700; text-decoration: none; padding: 12px 28px; border-radius: 2px;">
                Open Platform
            </a>
        </td>
    </tr>
</table>
@endsection

@section('content')
@if(!empty($note))
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin-bottom: 24px;">
    <tr>
        <td bgcolor="#F3F5FB" style="background-color: #F3F5FB; border-left: 3px solid #0D7A43; padding: 14px 18px; font-size: 12.5px; line-height: 1.6; color: #334155;">
            <strong style="color: #0D7A43;">Notice:</strong> {{ $note }}
        </td>
    </tr>
</table>
@endif

<!-- TECHNICAL SPECIFICATIONS CARD -->
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#F8FAFC" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; margin-bottom: 20px;">
    <tr>
        <td style="padding: 20px 22px;">
            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                <tr>
                    <td width="48%" class="spec-cell" valign="top" style="vertical-align: top; padding-bottom: 14px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 4px;">Protocol</div>
                        <div style="font-family: 'IBM Plex Mono', ui-monospace, 'SF Mono', Menlo, Consolas, monospace; font-size: 13px; font-weight: 700; color: #1E293B;">
                            SMTP &bull; Port {{ config('mail.mailers.smtp.port', 587) }}
                        </div>
                    </td>
                    <td width="4%" class="spec-spacer">&nbsp;</td>
                    <td width="48%" class="spec-cell" valign="top" style="vertical-align: top; padding-bottom: 14px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 4px;">Host</div>
                        <div style="font-family: 'IBM Plex Mono', ui-monospace, 'SF Mono', Menlo, Consolas, monospace; font-size: 13px; font-weight: 700; color: #1E293B;">
                            {{ config('mail.mailers.smtp.host') }}
                        </div>
                    </td>
                </tr>
                <tr>
                    <td colspan="3" style="border-top: 1px solid #E2E8F0; font-size: 1px; line-height: 1px; height: 1px;">&nbsp;</td>
                </tr>
                <tr>
                    <td width="48%" class="spec-cell" valign="top" style="vertical-align: top; padding-top: 14px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 4px;">Sender</div>
                        <div style="font-size: 13px; font-weight: 600; color: #1E293B; word-break: break-all;">{{ config('mail.from.address') }}</div>
                    </td>
                    <td width="4%" class="spec-spacer">&nbsp;</td>
                    <td width="48%" class="spec-cell spec-cell-last" valign="top" style="vertical-align: top; padding-top: 14px;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: #64748B; margin-bottom: 4px;">Dispatched At</div>
                        <div style="font-size: 13px; font-weight: 600; color: #1E293B;">{{ now()->format('d M Y') }} &bull; {{ now()->format('H:i:s T') }}</div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<div style="border-top: 1px solid #E2E8F0; padding-top: 16px; font-size: 12px; line-height: 1.65; color: #64748B;">
    Authenticated ESMTP transmission &bull; TLS 1.3 encrypted &bull; RFC 5321 verified
</div>
@endsection
