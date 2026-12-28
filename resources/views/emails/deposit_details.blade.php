@extends('emails.layout')

@php
    $customerName = (string) ($deposit->customer?->name ?? $deposit->lead?->name ?? 'Valued Customer');
    $customerCode = (string) ($deposit->customer?->customer_number ?? '');
    $schemeName = (string) ($deposit->scheme?->name ?? 'Deposit Scheme');
    $schemeCode = (string) ($deposit->scheme?->code ?? '');
    $depositType = (string) ($deposit->deposit_type ?? $deposit->scheme?->scheme_type ?? 'FD');
    $statusLabel = strtoupper(str_replace('_', ' ', (string) $deposit->status));
    $amountFormatted = \App\Services\CurrencyFormatter::formatIndianNumber((float) $deposit->amount, 2);
    $maturityFormatted = \App\Services\CurrencyFormatter::formatIndianNumber((float) ($deposit->maturity_amount ?? $deposit->amount), 2);
    $interestFormatted = \App\Services\CurrencyFormatter::formatIndianNumber((float) $deposit->estimated_interest, 2);
    $cleanSocietyName = rtrim((string) $societyName, '.');
    $preheader = "{$headline} — Account {$deposit->deposit_number} (₹{$amountFormatted}) with {$cleanSocietyName}.";
@endphp

@section('hero')
    <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: {{ $eventType === 'rejected' ? '#B91C1C' : '#0D7A43' }}; margin-bottom: 10px;">
        {{ $eyebrow }}
    </div>

    <h1 style="margin: 0 0 14px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 25px; line-height: 1.25; font-weight: 700; color: {{ $eventType === 'rejected' ? '#991B1B' : '#0A4D29' }}; letter-spacing: -0.02em;">
        {{ $headline }}
    </h1>

    <p style="margin: 0 auto 20px auto; max-width: 465px; font-size: 13px; line-height: 1.75; color: #4A5568;">
        Dear <strong style="color: #1E293B;">{{ $customerName }}</strong>, {{ lcfirst((string) $introText) }}
    </p>
@endsection

@section('content')
    @if(!empty($customMessage))
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin-bottom: 22px;">
        <tr>
            <td bgcolor="#F3F5FB" style="background-color: #F3F5FB; border-left: 3px solid #0D7A43; padding: 13px 16px; font-size: 12.5px; line-height: 1.6; color: #334155;">
                <strong style="color: #0D7A43;">Message from {{ $societyName }}:</strong> {{ $customMessage }}
            </td>
        </tr>
    </table>
    @endif

    @if($eventType === 'rejected' && !empty($deposit->rejection_reason))
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin-bottom: 22px;">
        <tr>
            <td bgcolor="#FEF2F2" style="background-color: #FEF2F2; border: 1px solid #FECACA; padding: 13px 16px; font-size: 12.5px; line-height: 1.6; color: #991B1B;">
                <strong>Rejection Remarks:</strong> {{ $deposit->rejection_reason }}
            </td>
        </tr>
    </table>
    @endif

    <!-- Account Header Grid -->
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#F8FAFC" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; margin-bottom: 22px;">
        <tr>
            <td style="padding: 16px 20px; border-bottom: 1px solid #E2E8F0;">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                    <tr>
                        <td width="50%" class="spec-cell" valign="top" style="padding-right: 12px;">
                            <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Deposit Account No.</div>
                            <div style="font-family: ui-monospace, Consolas, monospace; font-size: 14px; font-weight: 700; color: #0F172A;">{{ $deposit->deposit_number }}</div>
                        </td>
                        <td width="50%" class="spec-cell spec-cell-last" valign="top">
                            <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Account Status</div>
                            <div style="font-size: 13px; font-weight: 700; color: {{ $eventType === 'rejected' ? '#B91C1C' : '#0D7A43' }};">{{ $statusLabel }}</div>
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
                            <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Account Holder</div>
                            <div style="font-size: 13px; font-weight: 700; color: #0F172A;">{{ $customerName }}</div>
                            @if($customerCode !== '')
                                <div style="font-family: ui-monospace, Consolas, monospace; font-size: 11px; color: #475569; margin-top: 2px;">{{ $customerCode }}</div>
                            @endif
                        </td>
                        <td width="50%" class="spec-cell spec-cell-last" valign="top">
                            <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Scheme / Plan</div>
                            <div style="font-size: 13px; font-weight: 700; color: #0F172A;">{{ $schemeName }}</div>
                            <div style="font-size: 11px; color: #475569; margin-top: 2px;">{{ $depositType }}@if($schemeCode !== '') &bull; {{ $schemeCode }}@endif</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Terms & Financial Summary Table -->
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border: 1px solid #CBD5E1; margin-bottom: 22px; font-size: 12.5px;">
        <tbody>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">{{ !empty($kspDetails) ? 'Annual Deposit Amount' : 'Principal Amount' }}</td>
                <td align="right" style="padding: 10px 14px; font-weight: 700; color: #0F172A; border-bottom: 1px solid #E2E8F0;">₹{{ $amountFormatted }}{{ !empty($kspDetails) ? ' / yr' : '' }}</td>
            </tr>
            @if(!empty($kspDetails))
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Insurance Coverage (KSP)</td>
                <td align="right" style="padding: 10px 14px; font-weight: 700; color: #1D4ED8; border-bottom: 1px solid #E2E8F0;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $kspDetails['insurance_coverage'], 2) }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Return Window</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $kspDetails['window_label'] }} (₹{{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $kspDetails['annual_return_amount'], 2) }}/yr)</td>
            </tr>
            @else
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Interest Rate</td>
                <td align="right" style="padding: 10px 14px; font-weight: 700; color: #0D7A43; border-bottom: 1px solid #E2E8F0;">
                    @if($deposit->isDouble())
                        Maturity Doubling Plan (2x)
                    @else
                        {{ number_format((float) ($deposit->interest_rate ?? $deposit->scheme?->interest_rate ?? 0), 2) }}% p.a.{{ $deposit->isSeniorCitizen() ? ' (Senior Citizen)' : '' }}
                    @endif
                </td>
            </tr>
            @endif
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Tenure &amp; Frequency</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $deposit->getFormattedTenure() }} ({{ str_replace('_', ' ', (string) ($deposit->collection_frequency ?? 'ONE_TIME')) }})</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Start / Value Date</td>
                <td align="right" style="padding: 10px 14px; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $deposit->start_date?->format('d M Y') ?? '—' }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">Maturity Date</td>
                <td align="right" style="padding: 10px 14px; font-weight: 700; color: #0F172A; border-bottom: 1px solid #E2E8F0;">{{ $deposit->maturity_date?->format('d M Y') ?? '—' }}</td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; color: #475569; border-bottom: 1px solid #E2E8F0;">{{ !empty($kspDetails) ? 'Estimated Net Gain' : 'Estimated Accrued Interest' }}</td>
                <td align="right" style="padding: 10px 14px; font-weight: 700; color: #0D7A43; border-bottom: 1px solid #E2E8F0;">₹{{ $interestFormatted }}</td>
            </tr>
            <tr bgcolor="#F8FAFC" style="background-color: #F8FAFC;">
                <td style="padding: 12px 14px; font-weight: 700; color: #0F172A;">{{ !empty($kspDetails) ? 'Estimated Total KSP Return' : 'Estimated Maturity Payout' }}</td>
                <td align="right" style="padding: 12px 14px; font-size: 14px; font-weight: 700; color: #0D7A43;">₹{{ $maturityFormatted }}</td>
            </tr>
        </tbody>
    </table>

    @if($nextDueInstallment)
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #FFFBEB; border: 1px solid #FDE68A; margin-bottom: 20px;">
        <tr>
            <td style="padding: 12px 16px; font-size: 12px; line-height: 1.6; color: #92400E;">
                <strong>Next Due Installment (#{{ $nextDueInstallment->installment_number }}):</strong>
                ₹{{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $nextDueInstallment->outstanding_amount, 2) }}
                due on <strong>{{ $nextDueInstallment->due_date?->format('d M Y') ?? '—' }}</strong>.
            </td>
        </tr>
    </table>
    @endif

    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="font-size: 12px; line-height: 1.7; color: #475569;">
        <tr>
            <td>
                <div><strong>Payment Mode:</strong> {{ str_replace('_', ' ', (string) ($deposit->payment_mode ?? 'CASH')) }}@if($deposit->payment_reference) &bull; <strong>Ref:</strong> {{ $deposit->payment_reference }}@endif</div>
                @if($deposit->nominee_name)
                    <div><strong>Nominee:</strong> {{ $deposit->nominee_name }}@if($deposit->nominee_relation) ({{ $deposit->nominee_relation }})@endif</div>
                @endif
                <div><strong>Branch:</strong> {{ $deposit->branch?->name ?? 'Head Office' }}@if($deposit->agent) &bull; <strong>Advisor:</strong> {{ $deposit->agent->name }}@if($deposit->agent->phone) ({{ $deposit->agent->phone }})@endif @endif</div>
            </td>
        </tr>
    </table>
@endsection
