@extends('emails.layout')

@php
    $totalCount = $upcomingInstallments->count() + $overdueInstallments->count();
    $preheader = "Daily Collection Digest ({$reportDate}): {$overdueInstallments->count()} overdue, {$upcomingInstallments->count()} upcoming.";
@endphp

@section('hero')
    <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #0D7A43; margin-bottom: 10px;">
        AGENT COLLECTION DIGEST &nbsp;&bull;&nbsp; {{ strtoupper($reportDate) }}
    </div>

    <h1 style="margin: 0 0 14px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 24px; line-height: 1.25; font-weight: 700; color: #0A4D29; letter-spacing: -0.02em;">
        Assigned Due &amp; Overdue Summary
    </h1>

    <p style="margin: 0 auto 18px auto; max-width: 465px; font-size: 13px; line-height: 1.75; color: #4A5568;">
        Dear <strong style="color: #1E293B;">{{ $agent->name }}</strong>, you have <strong>{{ $totalCount }}</strong> pending deposit installment(s) requiring follow-up.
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

    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="#F8FAFC" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; margin-bottom: 22px;">
        <tr>
            <td width="50%" class="spec-cell" style="padding: 14px 18px; border-right: 1px solid #E2E8F0;">
                <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #B91C1C; margin-bottom: 3px;">Overdue ({{ $overdueInstallments->count() }})</div>
                <div style="font-size: 18px; font-weight: 800; color: #B91C1C;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($totalOverdue, 2) }}</div>
            </td>
            <td width="50%" class="spec-cell spec-cell-last" style="padding: 14px 18px;">
                <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #0D7A43; margin-bottom: 3px;">Upcoming Due ({{ $upcomingInstallments->count() }})</div>
                <div style="font-size: 18px; font-weight: 800; color: #0D7A43;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($totalUpcoming, 2) }}</div>
            </td>
        </tr>
    </table>

    @if($overdueInstallments->isNotEmpty())
    <div style="font-size: 12px; font-weight: 700; color: #B91C1C; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.05em;">Overdue Installments</div>
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border: 1px solid #FECACA; margin-bottom: 20px; font-size: 11.5px;">
        <thead>
            <tr bgcolor="#FEF2F2" style="background-color: #FEF2F2;">
                <th align="left" style="padding: 8px 10px; color: #991B1B; border-bottom: 1px solid #FECACA;">Customer / Account</th>
                <th align="left" style="padding: 8px 10px; color: #991B1B; border-bottom: 1px solid #FECACA;">Due Date</th>
                <th align="right" style="padding: 8px 10px; color: #991B1B; border-bottom: 1px solid #FECACA;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($overdueInstallments->take(20) as $inst)
            <tr>
                <td style="padding: 8px 10px; border-bottom: 1px solid #FEE2E2; color: #1E293B;">
                    <strong>{{ $inst->customer?->name ?? 'Customer' }}</strong><br />
                    <span style="color: #64748B;">{{ $inst->deposit?->deposit_number ?? '—' }} (#{{ $inst->installment_number }})</span>
                </td>
                <td style="padding: 8px 10px; border-bottom: 1px solid #FEE2E2; color: #B91C1C;">{{ $inst->due_date?->format('d M Y') ?? '—' }}</td>
                <td align="right" style="padding: 8px 10px; border-bottom: 1px solid #FEE2E2; font-weight: 700; color: #B91C1C;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($inst->outstanding_amount, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    @if($upcomingInstallments->isNotEmpty())
    <div style="font-size: 12px; font-weight: 700; color: #0D7A43; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.05em;">Upcoming Due Installments</div>
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border: 1px solid #CBD5E1; margin-bottom: 16px; font-size: 11.5px;">
        <thead>
            <tr bgcolor="#F1F5F9" style="background-color: #F1F5F9;">
                <th align="left" style="padding: 8px 10px; color: #334155; border-bottom: 1px solid #CBD5E1;">Customer / Account</th>
                <th align="left" style="padding: 8px 10px; color: #334155; border-bottom: 1px solid #CBD5E1;">Due Date</th>
                <th align="right" style="padding: 8px 10px; color: #334155; border-bottom: 1px solid #CBD5E1;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($upcomingInstallments->take(20) as $inst)
            <tr>
                <td style="padding: 8px 10px; border-bottom: 1px solid #E2E8F0; color: #1E293B;">
                    <strong>{{ $inst->customer?->name ?? 'Customer' }}</strong><br />
                    <span style="color: #64748B;">{{ $inst->deposit?->deposit_number ?? '—' }} (#{{ $inst->installment_number }})</span>
                </td>
                <td style="padding: 8px 10px; border-bottom: 1px solid #E2E8F0; color: #475569;">{{ $inst->due_date?->format('d M Y') ?? '—' }}</td>
                <td align="right" style="padding: 8px 10px; border-bottom: 1px solid #E2E8F0; font-weight: 700; color: #0D7A43;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($inst->outstanding_amount, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    <p style="margin: 0; font-size: 12px; color: #475569;">
        Please log in to the Agent Portal or mobile app to follow up and submit verified collections.
    </p>
@endsection
