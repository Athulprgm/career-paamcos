@php
    $tx = $transaction;
    $invoiceNumber = (string) ($tx->receipt_number ?: $tx->transaction_number);
    $accountNumber = (string) ($tx->shareAccount?->share_account_number ?? '—');
    $approvedDate = $tx->approved_at?->format('d M Y, h:i A') ?? now()->format('d M Y, h:i A');
    $appName = config('app.name', 'Pristine Agro');
@endphp
Share Allotment Confirmed — {{ $appName }}

Dear {{ $tx->holder_name }},

Your equity share purchase has been verified and approved.

Invoice Summary:
- Invoice / Receipt No.: {{ $invoiceNumber }}
- Certificate Number: {{ $tx->certificate_number }}
- Share Account: {{ $accountNumber }}
- Approved Date: {{ $approvedDate }}
- Shares Allotted: {{ number_format($tx->shares_count) }}
- Rate per Share: INR {{ number_format((float) $tx->share_price, 2) }}
- Total Amount Paid: INR {{ \App\Services\CurrencyFormatter::formatIndianNumber($tx->amount, 2) }} ({{ $amountInWords }} Only)
- Payment Mode: {{ str_replace('_', ' ', $tx->payment_mode) }}
- Cumulative Shareholding: {{ number_format((int) $tx->balance_after_shares) }} Shares

View Printable Invoice: {{ $invoiceUrl }}
View Share Certificate: {{ $certificateUrl }}
@if(!empty($shareCardUrl))
Open Digital Share Card: {{ $shareCardUrl }}
@endif

--
{{ $appName }}
