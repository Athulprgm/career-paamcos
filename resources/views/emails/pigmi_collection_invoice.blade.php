@extends('emails.layout')

@php
    $customerName = (string) ($collection->customer?->name ?? 'Valued Customer');
    $receiptNo = (string) ($collection->receipt_number ?: $collection->collection_number);
    $amountFormatted = number_format((float) $collection->amount, 2);
    $preheader = "Pigmi collection receipt {$receiptNo} for ₹{$amountFormatted}.";
@endphp

@section('hero')
    <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #0D7A43; margin-bottom: 10px;">
        PIGMI RECEIPT &nbsp;&bull;&nbsp; PAYMENT CONFIRMED
    </div>

    <h1 style="margin: 0 0 14px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 25px; line-height: 1.25; font-weight: 700; color: #0A4D29; letter-spacing: -0.02em;">
        Pigmi Collection Receipt &amp; Invoice
    </h1>

    <p style="margin: 0 auto 18px auto; max-width: 465px; font-size: 13px; line-height: 1.75; color: #4A5568;">
        Dear <strong style="color: #1E293B;">{{ $customerName }}</strong>, thank you for your Pigmi deposit payment.
    </p>
@endsection

@section('content')
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border: 1px solid #CBD5E1; margin-bottom: 20px; font-size: 12.5px;">
        <tbody>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Receipt Number</td>
                <td align="right" style="padding: 10px 14px; font-family: ui-monospace, Consolas, monospace; font-weight: 700; color: #0D7A43; border-bottom: 1px solid #E2E8F0;">{{ $collection->receipt_number ?? 'N/A' }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Collection Number</td>
                <td align="right" style="padding: 10px 14px; font-family: ui-monospace, Consolas, monospace; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $collection->collection_number }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Collection Date</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $collection->collection_date?->format('d M Y') ?? now()->format('d M Y') }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">UTR / Reference</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $collection->utr_number ?? 'N/A' }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Collected By</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $collection->agent?->name ?? 'Agent' }}</td>
            </tr>
            <tr bgcolor="#ECFDF5" style="background-color: #ECFDF5;">
                <td style="padding: 12px 14px; font-weight: 700; color: #065F46; border-bottom: 1px solid #A7F3D0;">Amount Paid</td>
                <td align="right" style="padding: 12px 14px; font-size: 15px; font-weight: 700; color: #065F46; border-bottom: 1px solid #A7F3D0;">₹{{ $amountFormatted }}</td>
            </tr>
            <tr bgcolor="#F8FAFC" style="background-color: #F8FAFC;">
                <td style="padding: 12px 14px; font-weight: 700; color: #0F172A;">Remaining Balance</td>
                <td align="right" style="padding: 12px 14px; font-size: 14px; font-weight: 700; color: #0F172A;">₹{{ number_format((float) $collection->ledger_after_balance, 2) }}</td>
            </tr>
        </tbody>
    </table>
@endsection
