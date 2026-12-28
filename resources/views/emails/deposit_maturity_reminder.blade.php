@extends('emails.layout')

@php
    $customerName = (string) ($deposit->customer?->name ?? $deposit->lead?->name ?? 'Valued Customer');
    $schemeName = (string) ($deposit->scheme?->name ?? 'Deposit Scheme');
    $principalFormatted = \App\Services\CurrencyFormatter::formatIndianNumber((float) $deposit->amount, 2);
    $interestFormatted = \App\Services\CurrencyFormatter::formatIndianNumber((float) $deposit->estimated_interest, 2);
    $maturityFormatted = \App\Services\CurrencyFormatter::formatIndianNumber((float) ($deposit->maturity_amount ?? $deposit->amount), 2);
    $preheader = "{$headline} — Deposit {$deposit->deposit_number} matures on " . ($deposit->maturity_date?->format('d M Y') ?? '—') . " (₹{$maturityFormatted}).";
@endphp

@section('hero')
    <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #0D7A43; margin-bottom: 10px;">
        {{ $eyebrow }}
    </div>

    <h1 style="margin: 0 0 14px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 25px; line-height: 1.25; font-weight: 700; color: #0A4D29; letter-spacing: -0.02em;">
        {{ $headline }}
    </h1>

    <p style="margin: 0 auto 18px auto; max-width: 465px; font-size: 13px; line-height: 1.75; color: #4A5568;">
        Dear <strong style="color: #1E293B;">{{ $customerName }}</strong>,
        @if($daysToMaturity === 0)
            your deposit account <strong style="color: #1E293B;">{{ $deposit->deposit_number }}</strong> reaches maturity today.
        @elseif($daysToMaturity !== null && $daysToMaturity < 0)
            your deposit account <strong style="color: #1E293B;">{{ $deposit->deposit_number }}</strong> matured {{ abs($daysToMaturity) }} day(s) ago and is ready for settlement or renewal.
        @elseif($daysToMaturity !== null)
            your deposit account <strong style="color: #1E293B;">{{ $deposit->deposit_number }}</strong> is scheduled to mature in <strong style="color: #0D7A43;">{{ $daysToMaturity }} day(s)</strong>.
        @else
            here is a maturity summary for your deposit account <strong style="color: #1E293B;">{{ $deposit->deposit_number }}</strong>.
        @endif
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

    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#ECFDF5" style="background-color: #ECFDF5; border: 1px solid #A7F3D0; margin-bottom: 22px;">
        <tr>
            <td style="padding: 16px 20px;">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                    <tr>
                        <td width="50%" class="spec-cell" valign="top" style="padding-right: 12px;">
                            <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #065F46; margin-bottom: 4px;">Estimated Maturity Payout</div>
                            <div style="font-size: 20px; font-weight: 800; color: #065F46;">₹{{ $maturityFormatted }}</div>
                        </td>
                        <td width="50%" class="spec-cell spec-cell-last" valign="top">
                            <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Maturity Date</div>
                            <div style="font-size: 14px; font-weight: 700; color: #0F172A;">{{ $deposit->maturity_date?->format('d M Y') ?? '—' }}</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border: 1px solid #CBD5E1; margin-bottom: 20px; font-size: 12.5px;">
        <tbody>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Deposit Account No.</td>
                <td align="right" style="padding: 10px 14px; font-weight: 700; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $deposit->deposit_number }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Scheme</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $schemeName }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Principal Amount</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">₹{{ $principalFormatted }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Estimated Interest / Gain</td>
                <td align="right" style="padding: 10px 14px; font-weight: 700; color: #0D7A43; border-bottom: 1px solid #E2E8F0;">₹{{ $interestFormatted }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Auto-Renewal Instruction</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ str_replace('_', ' ', (string) ($deposit->auto_renewal ?? 'NONE')) }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569;">Nominee</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A;">{{ $deposit->nominee_name ?: 'Not Registered' }}</td>
            </tr>
        </tbody>
    </table>

    <p style="margin: 0; font-size: 12px; line-height: 1.7; color: #475569;">
        Please visit <strong>{{ $deposit->branch?->name ?? 'your branch' }}</strong> or contact your advisor to arrange payout or renewal instructions.
        @if($deposit->agent)
            <br /><strong>Servicing Advisor:</strong> {{ $deposit->agent->name }}@if($deposit->agent->phone) ({{ $deposit->agent->phone }})@endif
        @endif
    </p>
@endsection
