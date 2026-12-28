@extends('emails.layout')

@php
    $tx = $transaction;
    $invoiceNumber = (string) ($tx->receipt_number ?: $tx->transaction_number);
    $accountNumber = (string) ($tx->shareAccount?->share_account_number ?? '—');
    $holderName = (string) $tx->holder_name;
    $holderCode = (string) $tx->holder_code;
    $holderType = (string) $tx->holder_type;
    $approvedDate = $tx->approved_at?->format('d M Y, h:i A') ?? now()->format('d M Y, h:i A');
    $paymentDate = $tx->payment_date?->format('d M Y') ?? '—';
    $preheader = "Official Share Purchase Invoice {$invoiceNumber} for {$tx->shares_count} shares (₹" . number_format((float) $tx->amount, 2) . ") — Approved.";
@endphp

@section('hero')
    <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #0D7A43; margin-bottom: 10px;">
        OFFICIAL SHARE INVOICE &nbsp;&bull;&nbsp; ALLOTMENT APPROVED
    </div>

    <h1 style="margin: 0 0 14px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 25px; line-height: 1.25; font-weight: 700; color: #0A4D29; letter-spacing: -0.02em;">
        Share Allotment Confirmed
    </h1>

    <p style="margin: 0 auto 22px auto; max-width: 465px; font-size: 13px; line-height: 1.75; color: #4A5568;">
        Dear <strong style="color: #1E293B;">{{ $holderName }}</strong>, your equity share purchase has been verified and approved. Please find your official share invoice and allotment summary below.
    </p>

    <table role="presentation" border="0" cellpadding="0" cellspacing="0" align="center" style="margin: 0 auto;">
        <tr>
            <td align="center" bgcolor="#24352D" style="background-color: #24352D; border-radius: 2px;">
                <a href="{{ $invoiceUrl }}" target="_blank" class="cta-btn" style="display: inline-block; background-color: #24352D; color: #FFFFFF; font-size: 12px; font-weight: 700; text-decoration: none; padding: 11px 22px; border-radius: 2px;">
                    View Printable Invoice
                </a>
            </td>
            <td style="width: 10px;">&nbsp;</td>
            <td align="center" bgcolor="#0D7A43" style="background-color: #0D7A43; border-radius: 2px;">
                <a href="{{ $certificateUrl }}" target="_blank" style="display: inline-block; background-color: #0D7A43; color: #FFFFFF; font-size: 12px; font-weight: 700; text-decoration: none; padding: 11px 22px; border-radius: 2px;">
                    Share Certificate
                </a>
            </td>
        </tr>
    </table>
@endsection

@section('content')
    <!-- Invoice Identity Header Grid -->
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#F8FAFC" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; margin-bottom: 24px;">
        <tr>
            <td style="padding: 16px 20px; border-bottom: 1px solid #E2E8F0;">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                    <tr>
                        <td width="50%" class="spec-cell" valign="top" style="padding-right: 12px;">
                            <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Invoice / Receipt No.</div>
                            <div style="font-family: 'IBM Plex Mono', monospace; font-size: 13.5px; font-weight: 700; color: #0F172A;">{{ $invoiceNumber }}</div>
                        </td>
                        <td width="50%" class="spec-cell spec-cell-last" valign="top">
                            <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Certificate Number</div>
                            <div style="font-family: 'IBM Plex Mono', monospace; font-size: 13.5px; font-weight: 700; color: #0D7A43;">{{ $tx->certificate_number }}</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td style="padding: 16px 20px;">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                    <tr>
                        <td width="50%" class="spec-cell" valign="top" style="padding-right: 12px;">
                            <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Shareholder &amp; Code</div>
                            <div style="font-size: 13px; font-weight: 700; color: #0F172A;">{{ $holderName }}</div>
                            <div style="font-family: 'IBM Plex Mono', monospace; font-size: 11px; color: #475569; margin-top: 2px;">{{ $holderCode }} &bull; {{ $holderType }}</div>
                        </td>
                        <td width="50%" class="spec-cell spec-cell-last" valign="top">
                            <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Share Account &amp; Date</div>
                            <div style="font-family: 'IBM Plex Mono', monospace; font-size: 13px; font-weight: 700; color: #0F172A;">{{ $accountNumber }}</div>
                            <div style="font-size: 11px; color: #475569; margin-top: 2px;">Approved: {{ $approvedDate }}</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Itemized Invoice Breakdown Table -->
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border: 1px solid #CBD5E1; margin-bottom: 20px;">
        <thead>
            <tr bgcolor="#F1F5F9" style="background-color: #F1F5F9;">
                <th align="left" style="padding: 10px 14px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #334155; border-bottom: 1px solid #CBD5E1;">Particulars</th>
                <th align="right" style="padding: 10px 14px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #334155; border-bottom: 1px solid #CBD5E1;">Shares</th>
                <th align="right" style="padding: 10px 14px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #334155; border-bottom: 1px solid #CBD5E1;">Rate</th>
                <th align="right" style="padding: 10px 14px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #334155; border-bottom: 1px solid #CBD5E1;">Amount</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td style="padding: 12px 14px; font-size: 12.5px; color: #1E293B; border-bottom: 1px solid #E2E8F0;">
                    <strong>Equity Share Allotment ({{ $tx->purchase_type }})</strong><br />
                    <span style="font-size: 11px; color: #64748B;">
                        Txn: {{ $tx->transaction_number }} &bull; Distinctive Nos: {{ $tx->distinctive_range_label ?? '—' }}
                    </span>
                </td>
                <td align="right" style="padding: 12px 14px; font-size: 12.5px; font-weight: 700; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ number_format($tx->shares_count) }}</td>
                <td align="right" style="padding: 12px 14px; font-size: 12.5px; color: #475569; border-bottom: 1px solid #E2E8F0;">₹{{ number_format((float) $tx->share_price, 2) }}</td>
                <td align="right" style="padding: 12px 14px; font-size: 12.5px; font-weight: 700; color: #0F172A; border-bottom: 1px solid #E2E8F0;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($tx->amount, 2) }}</td>
            </tr>
            <tr bgcolor="#F8FAFC" style="background-color: #F8FAFC;">
                <td colspan="3" align="right" style="padding: 12px 14px; font-size: 12.5px; font-weight: 700; color: #0F172A;">Total Invoice Amount Paid</td>
                <td align="right" style="padding: 12px 14px; font-size: 14px; font-weight: 800; color: #0D7A43;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($tx->amount, 2) }}</td>
            </tr>
        </tbody>
    </table>

    <!-- Payment & Balance Metadata -->
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #ECFDF5; border: 1px solid #A7F3D0; margin-bottom: 22px;">
        <tr>
            <td style="padding: 14px 18px; font-size: 12px; line-height: 1.7; color: #065F46;">
                <div><strong>Amount in Words:</strong> {{ $amountInWords }} Only</div>
                <div>
                    <strong>Payment Mode:</strong> {{ str_replace('_', ' ', $tx->payment_mode) }}
                    @if($tx->payment_reference)
                        &bull; <strong>Reference:</strong> {{ $tx->payment_reference }}
                    @endif
                    &bull; <strong>Payment Date:</strong> {{ $paymentDate }}
                </div>
                <div>
                    <strong>Cumulative Shareholding Balance:</strong> {{ number_format((int) $tx->balance_after_shares) }} Shares
                    (₹{{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $tx->balance_after_shares * (float) $tx->share_price, 2) }})
                </div>
            </td>
        </tr>
    </table>

    @if(!empty($shareCardUrl))
    <p style="margin: 0 0 12px 0; font-size: 12.5px; line-height: 1.65; color: #475569;">
        Your updated <strong>Digital Share Card</strong> and complete invoice history are now available in your <strong>Agent Profile</strong> on both the web portal and mobile app.
        <a href="{{ $shareCardUrl }}" target="_blank" style="color: #0D7A43; font-weight: 700; text-decoration: underline;">Open Digital Share Card</a>
    </p>
    @else
    <p style="margin: 0 0 12px 0; font-size: 12.5px; line-height: 1.65; color: #475569;">
        This official invoice and certificate record are also available inside the Agent Profile and Share Management portal on both web and mobile app.
    </p>
    @endif
@endsection
