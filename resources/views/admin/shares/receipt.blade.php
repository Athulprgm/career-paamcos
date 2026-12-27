<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Share Payment Receipt &amp; Invoice — {{ $shareTransaction->receipt_number }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        body { background: #f8faf9; color: #0f172a; font-family: 'Inter', system-ui, sans-serif; }
        .receipt-sheet { max-width: 780px; margin: 28px auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 10px; padding: 32px; box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06); }
        .brand-bar { border-bottom: 2px solid #14532d; padding-bottom: 16px; margin-bottom: 20px; }
        .receipt-title { color: #14532d; letter-spacing: 0.04em; text-transform: uppercase; font-weight: 700; }
        @media print {
            body { background: #fff; }
            .receipt-sheet { margin: 0; border: 1px solid #94a3b8; box-shadow: none; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="container no-print pt-3 text-end" style="max-width: 780px;">
        <button onclick="window.print()" class="btn btn-dark btn-sm">Print Receipt</button>
        <button onclick="window.close()" class="btn btn-outline-secondary btn-sm">Close</button>
    </div>

    <div class="receipt-sheet">
        <div class="d-flex justify-content-between align-items-center pb-2 mb-3 border-bottom small">
            <span class="badge bg-success-subtle text-success border border-success-subtle text-uppercase">Pride Authorized Receipt Voucher</span>
            <span class="font-monospace text-muted">Ref: {{ $shareTransaction->receipt_number }}</span>
        </div>
        <div class="brand-bar d-flex justify-content-between align-items-start gap-3">
            <div>
                <h4 class="fw-bold mb-1" style="color: #14532d;">Pristine Agro Co-operative Society</h4>
                <div class="small text-muted">MultiCred Share Capital &amp; Member Equity Division</div>
                @if($shareTransaction->branch)
                    <div class="small text-muted">Branch: {{ $shareTransaction->branch->name }} ({{ $shareTransaction->branch->code }})</div>
                @endif
            </div>
            <div class="text-end">
                <div class="receipt-title">Share Payment Receipt &amp; Invoice</div>
                <div class="fw-bold font-monospace mt-1">{{ $shareTransaction->receipt_number }}</div>
                <div class="small text-muted">Date: {{ $shareTransaction->payment_date?->format('d M Y') }}</div>
            </div>
        </div>

        <div class="row g-3 small mb-4">
            <div class="col-6">
                <div class="text-muted">Received From</div>
                <div class="fw-bold fs-6">{{ $shareTransaction->holder_name }}</div>
                <div class="font-monospace text-muted">{{ $shareTransaction->holder_code }} &bull; {{ $shareTransaction->holder_type }}</div>
            </div>
            <div class="col-6 text-end">
                <div class="text-muted">Share Account &amp; Transaction</div>
                <div class="fw-bold font-monospace">{{ $shareTransaction->shareAccount?->share_account_number }}</div>
                <div class="font-monospace text-muted">Txn: {{ $shareTransaction->transaction_number }}</div>
            </div>
        </div>

        <table class="table table-bordered align-middle mb-4 small">
            <thead class="table-light">
                <tr>
                    <th>Particulars</th>
                    <th class="text-center">Purchase Type</th>
                    <th class="text-end">Shares</th>
                    <th class="text-end">Face Value</th>
                    <th class="text-end">Total (INR)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <strong>Equity Share Subscription</strong>
                        <div class="text-muted">Pristine Agro Co-operative Society Ordinary Shares</div>
                    </td>
                    <td class="text-center">{{ $shareTransaction->purchase_type }}</td>
                    <td class="text-end fw-bold">{{ number_format($shareTransaction->shares_count) }}</td>
                    <td class="text-end">₹{{ number_format((float) $shareTransaction->share_price, 2) }}</td>
                    <td class="text-end fw-bold">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($shareTransaction->amount, 2) }}</td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="table-light">
                    <th colspan="4" class="text-end">Amount Received</th>
                    <th class="text-end fs-6 text-success">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($shareTransaction->amount, 2) }}</th>
                </tr>
            </tfoot>
        </table>

        <div class="p-3 bg-light rounded border small mb-4">
            <div><strong>Amount in Words:</strong> {{ \App\Services\CurrencyFormatter::toWords((float) $shareTransaction->amount, true) }} Only</div>
            <div class="mt-1">
                <strong>Payment Mode:</strong> {{ str_replace('_', ' ', $shareTransaction->payment_mode) }}
                @if($shareTransaction->payment_reference)
                    &bull; <strong>Reference:</strong> <span class="font-monospace">{{ $shareTransaction->payment_reference }}</span>
                @endif
                &bull; <strong>Status:</strong> {{ str_replace('_', ' ', $shareTransaction->status) }}
            </div>
            @if($shareTransaction->certificate_number)
                <div class="mt-1 text-success">
                    <strong>Allotted Share Certificate:</strong> <span class="font-monospace">{{ $shareTransaction->certificate_number }}</span>
                    (Distinctive Nos. {{ $shareTransaction->distinctive_range_label }})
                </div>
            @endif
        </div>

        <div class="row pt-3 mt-4 border-top small text-muted">
            <div class="col-4">
                <div>Prepared / Maker: <strong class="text-dark">{{ $shareTransaction->creator?->name ?? 'System' }}</strong></div>
                <div>Generated on {{ now()->format('d M Y, h:i A') }}</div>
            </div>
            <div class="col-4 text-center">
                <div class="fw-semibold text-dark mt-3">Member / Receiver Signature</div>
                <div>{{ $shareTransaction->holder_name }}</div>
            </div>
            <div class="col-4 text-end">
                <div class="fw-semibold text-dark mt-3">Authorized Cashier / Officer</div>
                <div>Pristine Agro Co-operative Society</div>
            </div>
        </div>
    </div>
</body>
</html>
