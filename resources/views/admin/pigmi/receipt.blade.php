<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pigmi Collection Receipt — {{ $pigmiCollection->receipt_number ?? $pigmiCollection->collection_number }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        body { background: #f8faf9; color: #0f172a; font-family: 'Inter', system-ui, sans-serif; }
        .receipt-sheet { max-width: 760px; margin: 28px auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 10px; padding: 32px; box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06); }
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
    <div class="container no-print pt-3 text-end" style="max-width: 760px;">
        <button onclick="window.print()" class="btn btn-dark btn-sm">Print / Save PDF</button>
        <button onclick="window.close()" class="btn btn-outline-secondary btn-sm">Close</button>
    </div>

    <div class="receipt-sheet">
        <div class="d-flex justify-content-between align-items-center pb-2 mb-3 border-bottom small">
            <span class="badge bg-success-subtle text-success border border-success-subtle text-uppercase">Pride Authorized Collection Voucher</span>
            <span class="font-monospace text-muted">DD / Pigmy Category &bull; {{ $pigmiCollection->receipt_number ?? $pigmiCollection->collection_number }}</span>
        </div>
        <div class="brand-bar d-flex justify-content-between align-items-start gap-3">
            <div>
                <h4 class="fw-bold mb-1" style="color: #14532d;">Pristine Agro Co-operative Society</h4>
                <div class="small text-muted">MultiCred Pigmi Daily Deposit Collection Division</div>
                @if($pigmiCollection->branch)
                    <div class="small text-muted">Branch: {{ $pigmiCollection->branch->name }} ({{ $pigmiCollection->branch->code }})</div>
                @endif
            </div>
            <div class="text-end">
                <div class="receipt-title">Official Pigmi Payment Receipt</div>
                <div class="fw-bold font-monospace mt-1">{{ $pigmiCollection->receipt_number ?? $pigmiCollection->collection_number }}</div>
                <div class="small text-muted">Collection Date: {{ $pigmiCollection->collection_date?->format('d M Y') }}</div>
            </div>
        </div>

        <div class="row g-3 small mb-4">
            <div class="col-6">
                <div class="text-muted">Customer Details</div>
                <div class="fw-bold fs-6">{{ $pigmiCollection->customer?->name }}</div>
                <div class="font-monospace text-muted">{{ $pigmiCollection->customer?->customer_number }} &bull; {{ $pigmiCollection->customer?->mobile }}</div>
                <div class="font-monospace text-muted">Pigmi A/C: {{ $pigmiCollection->pigmiCustomerAccount?->pigmi_account_number }}</div>
            </div>
            <div class="col-6 text-end">
                <div class="text-muted">Collection Reference</div>
                <div class="fw-bold font-monospace">{{ $pigmiCollection->collection_number }}</div>
                <div class="text-muted">Collected By: {{ $pigmiCollection->agent?->name }} ({{ $pigmiCollection->agent?->agent_id }})</div>
                <div>
                    <span class="badge {{ $pigmiCollection->isVerified() ? 'bg-success' : ($pigmiCollection->isRejected() ? 'bg-danger' : 'bg-warning text-dark') }}">
                        {{ $pigmiCollection->status }}
                    </span>
                </div>
            </div>
        </div>

        <table class="table table-bordered align-middle mb-4 small">
            <thead class="table-light">
                <tr>
                    <th>Particulars</th>
                    <th>Payment Method</th>
                    <th>Reference / UTR</th>
                    <th class="text-end">Amount (INR)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <strong>Pigmi Collection Deposit</strong>
                        @if($pigmiCollection->qr_bank_name)
                            <div class="text-muted">{{ $pigmiCollection->qr_bank_name }}</div>
                        @endif
                    </td>
                    <td>{{ $pigmiCollection->payment_method === 'CASH' ? 'Cash' : 'UPI / Bank QR' }}</td>
                    <td class="font-monospace fw-semibold">{{ $pigmiCollection->utr_number }}</td>
                    <td class="text-end fw-bold fs-6 text-success">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($pigmiCollection->amount, 2) }}</td>
                </tr>
            </tbody>
        </table>

        <div class="p-3 bg-light rounded border small mb-4">
            <div><strong>Amount in Words:</strong> {{ \App\Services\CurrencyFormatter::toWords((float) $pigmiCollection->amount, true) }} Only</div>
            @if($pigmiCollection->isVerified())
                <div class="mt-1">
                    <strong>Balance Before:</strong> ₹{{ number_format((float) $pigmiCollection->ledger_before_balance, 2) }}
                    &bull; <strong>Outstanding Balance After:</strong> <span class="fw-bold text-success">₹{{ number_format((float) $pigmiCollection->ledger_after_balance, 2) }}</span>
                </div>
            @endif
        </div>

        <div class="row pt-3 mt-4 border-top small text-muted">
            <div class="col-4">
                <div>Collected By: <strong class="text-dark">{{ $pigmiCollection->agent?->name ?? 'Field Agent' }}</strong></div>
                <div>Verified By: {{ $pigmiCollection->verifier?->name ?? 'Pending Admin Verification' }}</div>
            </div>
            <div class="col-4 text-center">
                <div class="fw-semibold text-dark mt-2">Depositor Acknowledgement</div>
                <div>{{ $pigmiCollection->customer?->name }}</div>
            </div>
            <div class="col-4 text-end">
                <div class="fw-semibold text-dark mt-2">Authorized Signatory</div>
                <div>Verified At: {{ $pigmiCollection->verified_at?->format('d M Y, h:i A') ?? '—' }}</div>
                <div>Pristine Agro Co-operative Society</div>
            </div>
        </div>
    </div>
</body>
</html>
