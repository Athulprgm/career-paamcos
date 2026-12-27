@php
    $customerName = (string) ($deposit->customer?->name ?? $deposit->lead?->name ?? 'Valued Customer');
    $schemeName = (string) ($deposit->scheme?->name ?? 'Deposit Scheme');
    $depositType = (string) ($deposit->deposit_type ?? $deposit->scheme?->scheme_type ?? 'FD');
@endphp
{{ $headline }} — {{ $societyName }}

Dear {{ $customerName }},

{{ $introText }}
@if(!empty($customMessage))

Message from {{ $societyName }}:
{{ $customMessage }}
@endif
@if($eventType === 'rejected' && !empty($deposit->rejection_reason))

Rejection Remarks: {{ $deposit->rejection_reason }}
@endif

Deposit Account Summary:
- Account Number: {{ $deposit->deposit_number }}
- Status: {{ str_replace('_', ' ', (string) $deposit->status) }}
- Scheme: {{ $schemeName }} ({{ $depositType }})
- {{ !empty($kspDetails) ? 'Annual Deposit Amount' : 'Principal Amount' }}: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $deposit->amount, 2) }}
@if(!empty($kspDetails))
- Insurance Coverage: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $kspDetails['insurance_coverage'], 2) }}
- Return Window: {{ $kspDetails['window_label'] }} (INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $kspDetails['annual_return_amount'], 2) }}/yr)
@else
- Interest Rate: {{ $deposit->isDouble() ? 'Maturity Doubling Plan (2x)' : number_format((float) ($deposit->interest_rate ?? $deposit->scheme?->interest_rate ?? 0), 2).'% p.a.' }}
@endif
- Tenure & Frequency: {{ $deposit->getFormattedTenure() }} ({{ str_replace('_', ' ', (string) ($deposit->collection_frequency ?? 'ONE_TIME')) }})
- Start Date: {{ $deposit->start_date?->format('d M Y') ?? '—' }}
- Maturity Date: {{ $deposit->maturity_date?->format('d M Y') ?? '—' }}
- Estimated Interest / Gain: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $deposit->estimated_interest, 2) }}
- Estimated Maturity Payout: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) ($deposit->maturity_amount ?? $deposit->amount), 2) }}
- Payment Mode: {{ str_replace('_', ' ', (string) ($deposit->payment_mode ?? 'CASH')) }}@if($deposit->payment_reference) (Ref: {{ $deposit->payment_reference }})@endif
@if($deposit->nominee_name)
- Nominee: {{ $deposit->nominee_name }}@if($deposit->nominee_relation) ({{ $deposit->nominee_relation }})@endif
@endif
@if($nextDueInstallment)

Next Due Installment (#{{ $nextDueInstallment->installment_number }}):
INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $nextDueInstallment->outstanding_amount, 2) }} due on {{ $nextDueInstallment->due_date?->format('d M Y') ?? '—' }}.
@endif

Branch: {{ $deposit->branch?->name ?? 'Head Office' }}
@if($deposit->agent)
Servicing Advisor: {{ $deposit->agent->name }}@if($deposit->agent->phone) ({{ $deposit->agent->phone }})@endif
@endif

This is an automated message from {{ $societyName }}.
