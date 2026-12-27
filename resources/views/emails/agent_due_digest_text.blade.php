Daily Collection Digest ({{ $reportDate }}) — {{ $societyName }}

Dear {{ $agent->name }},

Here is your assigned deposit collection summary for {{ $reportDate }}.
@if(!empty($customMessage))

Note: {{ $customMessage }}
@endif

- Overdue Installments ({{ $overdueInstallments->count() }}): INR {{ \App\Services\CurrencyFormatter::formatIndianNumber($totalOverdue, 2) }}
- Upcoming Due Installments ({{ $upcomingInstallments->count() }}): INR {{ \App\Services\CurrencyFormatter::formatIndianNumber($totalUpcoming, 2) }}
@if($overdueInstallments->isNotEmpty())

Overdue:
@foreach($overdueInstallments->take(20) as $inst)
- {{ $inst->customer?->name ?? 'Customer' }} | {{ $inst->deposit?->deposit_number ?? '—' }} (#{{ $inst->installment_number }}) | Due {{ $inst->due_date?->format('d M Y') ?? '—' }} | INR {{ \App\Services\CurrencyFormatter::formatIndianNumber($inst->outstanding_amount, 2) }}
@endforeach
@endif
@if($upcomingInstallments->isNotEmpty())

Upcoming Due:
@foreach($upcomingInstallments->take(20) as $inst)
- {{ $inst->customer?->name ?? 'Customer' }} | {{ $inst->deposit?->deposit_number ?? '—' }} (#{{ $inst->installment_number }}) | Due {{ $inst->due_date?->format('d M Y') ?? '—' }} | INR {{ \App\Services\CurrencyFormatter::formatIndianNumber($inst->outstanding_amount, 2) }}
@endforeach
@endif

Please log in to the Agent Portal or mobile app to record collections.
