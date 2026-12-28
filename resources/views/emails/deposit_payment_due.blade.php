@extends('emails.layout')

@php
    $customerName = (string) ($deposit->customer?->name ?? $deposit->lead?->name ?? 'Valued Customer');
    $schemeName = (string) ($deposit->scheme?->name ?? 'Deposit Scheme');
    $totalFormatted = \App\Services\CurrencyFormatter::formatIndianNumber((float) $totalOutstanding, 2);
    $dueContext = match (true) {
        $reminderMode === 'overdue' => 'is overdue. Please arrange payment at the earliest to keep your deposit account in good standing.',
        $reminderMode === 'due_today' => 'is due today. Kindly complete your payment to avoid any delay.',
        default => 'is coming up for payment. Please find the installment schedule below.',
    };
    $preheader = "{$headline} for Deposit {$deposit->deposit_number} — Outstanding ₹{$totalFormatted}.";
@endphp

@section('hero')
    <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: {{ $urgencyColor }}; margin-bottom: 10px;">
        {{ $eyebrow }}
    </div>

    <h1 style="margin: 0 0 14px 0; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif; font-size: 25px; line-height: 1.25; font-weight: 700; color: {{ $urgencyColor }}; letter-spacing: -0.02em;">
        {{ $headline }}
    </h1>

    <p style="margin: 0 auto 18px auto; max-width: 465px; font-size: 13px; line-height: 1.75; color: #4A5568;">
        Dear <strong style="color: #1E293B;">{{ $customerName }}</strong>, your payment for deposit account <strong style="color: #1E293B;">{{ $deposit->deposit_number }}</strong> ({{ $schemeName }}) {{ $dueContext }}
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

    <!-- Highlight Summary Banner -->
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" bgcolor="{{ $urgencyBg }}" style="background-color: {{ $urgencyBg }}; border: 1px solid {{ $urgencyBorder }}; margin-bottom: 22px;">
        <tr>
            <td style="padding: 16px 20px;">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                    <tr>
                        <td width="50%" class="spec-cell" valign="top" style="padding-right: 12px;">
                            <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: {{ $urgencyColor }}; margin-bottom: 4px;">Total Outstanding Due</div>
                            <div style="font-size: 20px; font-weight: 800; color: {{ $urgencyColor }};">₹{{ $totalFormatted }}</div>
                        </td>
                        <td width="50%" class="spec-cell spec-cell-last" valign="top">
                            <div style="font-size: 9.5px; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #64748B; margin-bottom: 4px;">Nearest Due Date</div>
                            <div style="font-size: 14px; font-weight: 700; color: #0F172A;">{{ $nearestDueDate?->format('d M Y') ?? '—' }}</div>
                            @if($nearestDueDate)
                                <div style="font-size: 11px; color: {{ $urgencyColor }}; margin-top: 2px;">
                                    @if($daysDifference < 0)
                                        {{ abs($daysDifference) }} day(s) overdue
                                    @elseif($daysDifference === 0)
                                        Due today
                                    @else
                                        Due in {{ $daysDifference }} day(s)
                                    @endif
                                </div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Installment Breakdown -->
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border: 1px solid #CBD5E1; margin-bottom: 20px;">
        <thead>
            <tr bgcolor="#F1F5F9" style="background-color: #F1F5F9;">
                <th align="left" style="padding: 9px 12px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #334155; border-bottom: 1px solid #CBD5E1;">Inst. #</th>
                <th align="left" style="padding: 9px 12px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #334155; border-bottom: 1px solid #CBD5E1;">Due Date</th>
                <th align="right" style="padding: 9px 12px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #334155; border-bottom: 1px solid #CBD5E1;">Due (₹)</th>
                <th align="right" style="padding: 9px 12px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #334155; border-bottom: 1px solid #CBD5E1;">Outstanding</th>
            </tr>
        </thead>
        <tbody>
            @foreach($installments->take(12) as $inst)
            <tr>
                <td style="padding: 9px 12px; font-size: 12px; color: #1E293B; border-bottom: 1px solid #E2E8F0;">#{{ $inst->installment_number }}</td>
                <td style="padding: 9px 12px; font-size: 12px; color: #475569; border-bottom: 1px solid #E2E8F0;">{{ $inst->due_date?->format('d M Y') ?? '—' }}</td>
                <td align="right" style="padding: 9px 12px; font-size: 12px; color: #475569; border-bottom: 1px solid #E2E8F0;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $inst->due_amount, 2) }}</td>
                <td align="right" style="padding: 9px 12px; font-size: 12px; font-weight: 700; color: {{ $urgencyColor }}; border-bottom: 1px solid #E2E8F0;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $inst->outstanding_amount, 2) }}</td>
            </tr>
            @endforeach
            @if($installments->count() > 12)
            <tr>
                <td colspan="4" style="padding: 8px 12px; font-size: 11px; color: #64748B; text-align: center; border-bottom: 1px solid #E2E8F0;">
                    + {{ $installments->count() - 12 }} additional pending installment(s) included in total outstanding amount.
                </td>
            </tr>
            @endif
            <tr bgcolor="#F8FAFC" style="background-color: #F8FAFC;">
                <td colspan="3" align="right" style="padding: 10px 12px; font-size: 12px; font-weight: 700; color: #0F172A;">Total Amount Payable</td>
                <td align="right" style="padding: 10px 12px; font-size: 13.5px; font-weight: 800; color: {{ $urgencyColor }};">₹{{ $totalFormatted }}</td>
            </tr>
        </tbody>
    </table>

    <p style="margin: 0; font-size: 12px; line-height: 1.7; color: #475569;">
        Please make your payment through your assigned collection advisor or at <strong>{{ $deposit->branch?->name ?? 'your nearest branch' }}</strong>.
        @if($deposit->agent)
            <br /><strong>Servicing Advisor:</strong> {{ $deposit->agent->name }}@if($deposit->agent->phone) ({{ $deposit->agent->phone }})@endif
        @endif
        <br />If you have already made this payment recently, kindly disregard this reminder.
    </p>
@endsection
