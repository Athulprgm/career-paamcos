@php
    $agentName = (string) ($commission->agent?->name ?? 'Advisor');
    $amount = (float) ($commission->calculated_amount ?? $commission->commission_amount ?? 0);
@endphp
{{ $headline }} — {{ $societyName }}

Dear {{ $agentName }},

{{ $introText }}
@if(!empty($customMessage))

Note: {{ $customMessage }}
@endif
@if($eventType === 'rejected' && !empty($commission->rejection_reason))

Rejection Reason: {{ $commission->rejection_reason }}
@endif

Commission Summary:
- Commission Number: {{ $commission->commission_number }}
- Status: {{ $commission->status }}
@if($commission->deposit)
- Deposit Account: {{ $commission->deposit->deposit_number }} ({{ $commission->deposit->scheme?->name ?? 'Scheme' }})
@endif
@if($commission->customer)
- Customer: {{ $commission->customer->name }}
@endif
- Base Amount: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $commission->base_amount, 2) }} ({{ number_format((float) $commission->rate, 2) }}%)
- Commission Amount: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber($amount, 2) }}
@if((float) $commission->clawback_deducted_amount > 0)
- Clawback Recovered: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $commission->clawback_deducted_amount, 2) }}
- Net Paid: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber($commission->net_payable_amount, 2) }}
@endif
@if($eventType === 'paid' || $commission->isPaid())
- Payment Date: {{ $commission->payment_date?->format('d M Y') ?? now()->format('d M Y') }}
- Payment Method: {{ str_replace('_', ' ', (string) ($commission->payment_method ?? 'BANK_TRANSFER')) }}
@if($commission->payment_reference || $commission->reference_number)
- Reference: {{ $commission->payment_reference ?: $commission->reference_number }}
@endif
@endif

This is an automated notification from {{ $societyName }}.
