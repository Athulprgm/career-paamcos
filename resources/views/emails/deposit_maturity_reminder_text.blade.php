@php
    $customerName = (string) ($deposit->customer?->name ?? $deposit->lead?->name ?? 'Valued Customer');
    $schemeName = (string) ($deposit->scheme?->name ?? 'Deposit Scheme');
@endphp
{{ $headline }} — {{ $societyName }}

Dear {{ $customerName }},

This is a maturity reminder for your deposit account {{ $deposit->deposit_number }} ({{ $schemeName }}).
@if($daysToMaturity === 0)
Your deposit matures today ({{ $deposit->maturity_date?->format('d M Y') ?? '—' }}).
@elseif($daysToMaturity !== null && $daysToMaturity < 0)
Your deposit matured {{ abs($daysToMaturity) }} day(s) ago on {{ $deposit->maturity_date?->format('d M Y') ?? '—' }}.
@elseif($daysToMaturity !== null)
Your deposit is maturing in {{ $daysToMaturity }} day(s) on {{ $deposit->maturity_date?->format('d M Y') ?? '—' }}.
@endif
@if(!empty($customMessage))

Note: {{ $customMessage }}
@endif

Deposit Maturity Summary:
- Account Number: {{ $deposit->deposit_number }}
- Scheme: {{ $schemeName }}
- Principal Amount: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $deposit->amount, 2) }}
- Estimated Interest / Gain: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $deposit->estimated_interest, 2) }}
- Estimated Maturity Payout: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) ($deposit->maturity_amount ?? $deposit->amount), 2) }}
- Maturity Date: {{ $deposit->maturity_date?->format('d M Y') ?? '—' }}
- Auto-Renewal: {{ str_replace('_', ' ', (string) ($deposit->auto_renewal ?? 'NONE')) }}
- Nominee: {{ $deposit->nominee_name ?: 'Not Registered' }}

Please visit {{ $deposit->branch?->name ?? 'your branch' }} or contact your servicing advisor for settlement or renewal.
@if($deposit->agent)
Servicing Advisor: {{ $deposit->agent->name }}@if($deposit->agent->phone) ({{ $deposit->agent->phone }})@endif
@endif
