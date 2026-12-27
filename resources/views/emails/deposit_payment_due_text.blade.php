@php
    $customerName = (string) ($deposit->customer?->name ?? $deposit->lead?->name ?? 'Valued Customer');
    $schemeName = (string) ($deposit->scheme?->name ?? 'Deposit Scheme');
@endphp
{{ $headline }} — {{ $societyName }}

Dear {{ $customerName }},

This is a reminder regarding pending payment(s) for your deposit account {{ $deposit->deposit_number }} ({{ $schemeName }}).
@if(!empty($customMessage))

Note: {{ $customMessage }}
@endif

Total Outstanding Due: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $totalOutstanding, 2) }}
@if($nearestDueDate)
Nearest Due Date: {{ $nearestDueDate->format('d M Y') }} ({{ $daysDifference < 0 ? abs($daysDifference).' day(s) overdue' : ($daysDifference === 0 ? 'Due today' : 'Due in '.$daysDifference.' day(s)') }})
@endif

Pending Installment(s):
@foreach($installments->take(15) as $inst)
- Installment #{{ $inst->installment_number }} | Due: {{ $inst->due_date?->format('d M Y') ?? '—' }} | Due Amount: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $inst->due_amount, 2) }} | Outstanding: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber((float) $inst->outstanding_amount, 2) }}
@endforeach
@if($installments->count() > 15)
- ...and {{ $installments->count() - 15 }} more installment(s).
@endif

Please pay via your servicing advisor or at {{ $deposit->branch?->name ?? 'your nearest branch' }}.
@if($deposit->agent)
Servicing Advisor: {{ $deposit->agent->name }}@if($deposit->agent->phone) ({{ $deposit->agent->phone }})@endif
@endif

If you have already paid, please disregard this reminder.
