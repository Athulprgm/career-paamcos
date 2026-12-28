@extends('emails.layout')

@php
    $agentName = (string) ($commission->agent?->name ?? 'Advisor');
    $amount = (float) ($commission->calculated_amount ?? $commission->commission_amount ?? 0);
    $amountFormatted = \App\Services\CurrencyFormatter::formatIndianNumber($amount, 2);
    $cleanSocietyName = rtrim((string) $societyName, '.');
    $preheader = "{$headline}: {$commission->commission_number} (₹{$amountFormatted}) — {$cleanSocietyName}.";
@endphp

@section('hero')
    <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: {{ $eventType === 'rejected' ? '#B91C1C' : '#0D7A43' }}; margin-bottom: 10px;">
        {{ $eyebrow }}
    </div>

    <h1 style="margin: 0 0 14px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 25px; line-height: 1.25; font-weight: 700; color: {{ $eventType === 'rejected' ? '#991B1B' : '#0A4D29' }}; letter-spacing: -0.02em;">
        {{ $headline }}
    </h1>

    <p style="margin: 0 auto 18px auto; max-width: 465px; font-size: 13px; line-height: 1.75; color: #4A5568;">
        Dear <strong style="color: #1E293B;">{{ $agentName }}</strong>, {{ lcfirst((string) $introText) }}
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

    @if($eventType === 'rejected' && !empty($commission->rejection_reason))
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin-bottom: 20px;">
        <tr>
            <td bgcolor="#FEF2F2" style="background-color: #FEF2F2; border: 1px solid #FECACA; padding: 13px 16px; font-size: 12.5px; color: #991B1B;">
                <strong>Rejection Reason:</strong> {{ $commission->rejection_reason }}
            </td>
        </tr>
    </table>
    @endif

    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border: 1px solid #CBD5E1; margin-bottom: 18px; font-size: 12.5px;">
        <tbody>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Commission Number</td>
                <td align="right" style="padding: 10px 14px; font-family: ui-monospace, Consolas, monospace; font-weight: 700; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $commission->commission_number }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Status</td>
                <td align="right" style="padding: 10px 14px; font-weight: 700; color: {{ $eventType === 'rejected' ? '#B91C1C' : '#0D7A43' }}; border-bottom: 1px solid #E2E8F0;">{{ strtoupper(str_replace('_', ' ', (string) $commission->status)) }}</td>
            </tr>
            @if($commission->deposit)
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Deposit Account</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $commission->deposit->deposit_number }} ({{ $commission->deposit->scheme?->name ?? 'Scheme' }})</td>
            </tr>
            @endif
            @if($commission->customer)
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Customer</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $commission->customer->name }}</td>
            </tr>
            @endif
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Base Amount / Rate</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $commission->base_amount, 2) }} @ {{ number_format((float) $commission->rate, 2) }}%</td>
            </tr>
            <tr bgcolor="#ECFDF5" style="background-color: #ECFDF5;">
                <td style="padding: 12px 14px; font-weight: 700; color: #065F46;">Commission Amount</td>
                <td align="right" style="padding: 12px 14px; font-size: 15px; font-weight: 700; color: #065F46;">₹{{ $amountFormatted }}</td>
            </tr>
            @if((float) $commission->clawback_deducted_amount > 0)
            <tr>
                <td style="padding: 10px 14px; color: #475569;">Clawback Recovered</td>
                <td align="right" style="padding: 10px 14px; color: #B91C1C;">− ₹{{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $commission->clawback_deducted_amount, 2) }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; font-weight: 700; color: #0F172A;">Net Paid</td>
                <td align="right" style="padding: 10px 14px; font-weight: 700; color: #0F172A;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($commission->net_payable_amount, 2) }}</td>
            </tr>
            @endif
        </tbody>
    </table>

    @if($eventType === 'paid' || $commission->isPaid())
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#F8FAFC" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; font-size: 12px; color: #334155;">
        <tr>
            <td style="padding: 12px 16px; line-height: 1.7;">
                <div><strong>Payment Date:</strong> {{ $commission->payment_date?->format('d M Y') ?? now()->format('d M Y') }}</div>
                <div><strong>Method:</strong> {{ str_replace('_', ' ', (string) ($commission->payment_method ?? 'BANK_TRANSFER')) }}</div>
                @if($commission->payment_reference || $commission->reference_number)
                    <div><strong>Reference:</strong> {{ $commission->payment_reference ?: $commission->reference_number }}</div>
                @endif
            </td>
        </tr>
    </table>
    @endif
@endsection
