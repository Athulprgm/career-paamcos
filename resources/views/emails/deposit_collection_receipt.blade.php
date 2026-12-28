@extends('emails.layout')

@php
    $customerName = (string) ($submission->customer?->name ?? 'Valued Customer');
    $receiptNo = (string) ($submission->receipt_number ?: $submission->collection_number);
    $amountFormatted = \App\Services\CurrencyFormatter::formatIndianNumber((float) $submission->amount, 2);
    $preheader = "Deposit payment receipt {$receiptNo} for ₹{$amountFormatted} — Account {$submission->deposit?->deposit_number}.";
@endphp

@section('hero')
    <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #0D7A43; margin-bottom: 10px;">
        PAYMENT RECEIPT &nbsp;&bull;&nbsp; VERIFIED &amp; CREDITED
    </div>

    <h1 style="margin: 0 0 14px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 25px; line-height: 1.25; font-weight: 700; color: #0A4D29; letter-spacing: -0.02em;">
        Deposit Payment Received
    </h1>

    <p style="margin: 0 auto 18px auto; max-width: 465px; font-size: 13px; line-height: 1.75; color: #4A5568;">
        Dear <strong style="color: #1E293B;">{{ $customerName }}</strong>, thank you for your deposit payment. Your transaction has been verified and credited to your account.
    </p>
@endsection

@section('content')
    @if(!empty($customMessage))
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin-bottom: 20px;">
        <tr>
            <td bgcolor="#F3F5FB" style="background-color: #F3F5FB; border-left: 3px solid #0D7A43; padding: 13px 16px; font-size: 12.5px; line-height: 1.6; color: #334155;">
                <strong style="color: #0D7A43;">Note:</strong> {{ $customMessage }}
            </td>
        </tr>
    </table>
    @endif

    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border: 1px solid #CBD5E1; margin-bottom: 20px; font-size: 12.5px;">
        <tbody>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Receipt Number</td>
                <td align="right" style="padding: 10px 14px; font-family: ui-monospace, Consolas, monospace; font-weight: 700; color: #0D7A43; border-bottom: 1px solid #E2E8F0;">{{ $receiptNo }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Collection Number</td>
                <td align="right" style="padding: 10px 14px; font-family: ui-monospace, Consolas, monospace; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $submission->collection_number }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Deposit Account &amp; Scheme</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $submission->deposit?->deposit_number ?? '—' }} &bull; {{ $submission->scheme?->name ?? 'Deposit' }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Collection Date</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $submission->collection_date?->format('d M Y') ?? now()->format('d M Y') }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Payment Method &amp; Reference</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ str_replace('_', ' ', (string) $submission->payment_method) }}@if($submission->utr_number) &bull; {{ $submission->utr_number }}@endif</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Collected By</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $submission->agent?->name ?? 'Branch Office' }}</td>
            </tr>
            <tr bgcolor="#ECFDF5" style="background-color: #ECFDF5;">
                <td style="padding: 12px 14px; font-weight: 700; color: #065F46;">Amount Paid &amp; Verified</td>
                <td align="right" style="padding: 12px 14px; font-size: 15px; font-weight: 800; color: #065F46;">₹{{ $amountFormatted }}</td>
            </tr>
        </tbody>
    </table>

    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#F8FAFC" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; font-size: 12px; color: #334155;">
        <tr>
            <td style="padding: 12px 16px; line-height: 1.7;">
                <div><strong>Amount in Words:</strong> {{ $amountInWords }} Only</div>
                <div><strong>Total Paid Balance After Verification:</strong> ₹{{ \App\Services\CurrencyFormatter::formatIndianNumber((float) ($submission->ledger_after_balance ?? 0), 2) }}</div>
                @if($submission->verified_at)
                    <div><strong>Verified On:</strong> {{ $submission->verified_at->format('d M Y, h:i A') }}</div>
                @endif
            </td>
        </tr>
    </table>
@endsection
