<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $isPending ? 'Payment Acknowledgment' : 'Official Receipt' }} — {{ $receiptNumber }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background: #f2f5f3; color: #0f172a; font-family: 'Inter', system-ui, sans-serif; }
        .receipt-sheet { max-width: 780px; margin: 20px auto 40px; background: #fff; border: 1px solid #d1dcd4; border-radius: 18px; overflow: hidden; box-shadow: 0 10px 30px rgba(10, 21, 16, 0.08); }
        .receipt-hero { background: linear-gradient(135deg, #1C3A2A, #0A1510); color: #fff; padding: 28px 32px; }
        .receipt-body { padding: 28px 32px; }
        .lime-pill { background: #C8F44D; color: #10201A; }
        @media print {
            body { background: #fff; }
            .receipt-sheet { margin: 0; border-radius: 0; box-shadow: none; border: 1px solid #94a3b8; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
@php
    $isCash = strtoupper($paymentMethod) === 'CASH';
    $phoneDigits = preg_replace('/\D+/', '', $customerMobile);
    $waDigits = strlen($phoneDigits) === 10 ? '91'.$phoneDigits : $phoneDigits;
    $waUrl = $waDigits ? 'https://wa.me/'.$waDigits.'?text='.rawurlencode($whatsappMessage) : null;
@endphp

<div class="container no-print pt-3" style="max-width: 780px;">
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show py-2 small" role="alert">
            <i class="bi bi-check-circle-fill me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger py-2 small">
            @foreach($errors->all() as $err)<div>{{ $err }}</div>@endforeach
        </div>
    @endif
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <a href="{{ $backUrl }}" class="btn btn-outline-dark btn-sm"><i class="bi bi-arrow-left me-1"></i> Back</a>
        <div class="d-flex flex-wrap gap-2">
            @if($waUrl)
                <a href="{{ $waUrl }}" target="_blank" rel="noopener" class="btn btn-success btn-sm">
                    <i class="bi bi-whatsapp me-1"></i> Share on WhatsApp
                </a>
            @endif
            <a href="{{ $pdfUrl }}" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-file-earmark-pdf me-1"></i> Download PDF
            </a>
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#receiptEmailModal">
                <i class="bi bi-envelope me-1"></i> Email Receipt
            </button>
            <button type="button" onclick="window.print()" class="btn btn-dark btn-sm">
                <i class="bi bi-printer me-1"></i> Print
            </button>
        </div>
    </div>
</div>

<div class="receipt-sheet">
    <div class="receipt-hero">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
            <div>
                <h4 class="fw-bold mb-1">Pristine Agro Co-operative Society</h4>
                <div class="small" style="color: rgba(255,255,255,0.75);">
                    MultiCred {{ $isDeposit ? 'Deposit Scheme Collection' : 'Pigmi Daily Deposit Collection' }} Division
                    @if($branchName) &bull; {{ $branchName }} ({{ $branchCode }}) @endif
                </div>
            </div>
            <div class="text-end">
                <span class="badge rounded-pill px-3 py-1 {{ $isPending ? 'bg-warning text-dark' : 'lime-pill' }}">
                    {{ $isPending ? 'Pending Acknowledgment' : 'Confirmed Official Receipt' }}
                </span>
                <div class="font-monospace fw-bold mt-2">{{ $receiptNumber }}</div>
            </div>
        </div>

        <div class="small" style="color: rgba(255,255,255,0.72);">Received with thanks from {{ $customerName }}</div>
        <div class="display-6 fw-bold" style="color: #C8F44D;">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($amount, 2) }}</div>
        <div class="small" style="color: rgba(255,255,255,0.82);">{{ $amountInWords }} Only</div>
    </div>

    <div class="receipt-body">
        <div class="row g-3 small mb-4">
            <div class="col-6">
                <div class="text-muted">Customer Details</div>
                <div class="fw-bold fs-6">{{ $customerName }}</div>
                <div class="font-monospace text-muted">{{ $customerNumber }} &bull; {{ $customerMobile }}</div>
                <div class="font-monospace text-muted">{{ $accountLabel }}: {{ $accountNumber }}</div>
                @if($schemeName)
                    <div class="text-muted">Scheme: <strong class="text-dark">{{ $schemeName }}</strong></div>
                @endif
            </div>
            <div class="col-6 text-end">
                <div class="text-muted">Collection Reference</div>
                <div class="fw-bold font-monospace">{{ $collectionNumber }}</div>
                <div class="text-muted">Collected Date: {{ $collectionDate ?: '—' }}</div>
                <div class="text-muted">Collected By: {{ $agentName }} ({{ $agentCode }})</div>
                <span class="badge mt-1 {{ $isPending ? 'bg-warning text-dark' : 'bg-success' }}">{{ $status }}</span>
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
                        <strong>{{ $isDeposit ? ($schemeName ?: 'Deposit Collection') : 'Pigmi Collection Deposit' }}</strong>
                        @if($bankName)
                            <div class="text-muted">{{ $bankName }}</div>
                        @endif
                        @if($upiId)
                            <div class="text-muted font-monospace">{{ $upiId }}</div>
                        @endif
                    </td>
                    <td>{{ $isCash ? 'Cash Handover' : 'UPI / Bank QR' }}</td>
                    <td class="font-monospace fw-semibold">{{ $utrNumber ?: '—' }}</td>
                    <td class="text-end fw-bold fs-6 text-success">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($amount, 2) }}</td>
                </tr>
            </tbody>
        </table>

        @if(! $isPending)
            <div class="p-3 bg-light rounded border small mb-4">
                <strong>{{ $isDeposit ? 'Total Paid Before:' : 'Balance Before:' }}</strong> ₹{{ number_format($ledgerBeforeBalance, 2) }}
                &bull; <strong>{{ $isDeposit ? 'Total Paid After:' : 'Outstanding Balance After:' }}</strong>
                <span class="fw-bold text-success">₹{{ number_format($ledgerAfterBalance, 2) }}</span>
            </div>
        @else
            <div class="alert alert-warning small mb-4">
                <i class="bi bi-hourglass-split me-1"></i>
                This is a provisional payment acknowledgment. The official receipt number and updated ledger balance will be issued once verified by Head Office / Branch Admin.
            </div>
        @endif

        <div class="row pt-3 mt-4 border-top small text-muted">
            <div class="col-6">
                <div>Verified By: {{ $verifiedBy ?: ($isPending ? 'Pending Admin Verification' : 'Auto-Verified') }}</div>
                <div>Verified At: {{ $verifiedAt ?: '—' }}</div>
            </div>
            <div class="col-6 text-end">
                <div class="fw-semibold text-dark mt-2">Authorized Signatory</div>
                <div>Pristine Agro Co-operative Society</div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade no-print" id="receiptEmailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ $emailActionUrl }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Email {{ $isPending ? 'Acknowledgment' : 'Receipt' }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small fw-semibold">Customer Email Address *</label>
                <input type="email" name="email" value="{{ $customerEmail }}" class="form-control" required placeholder="customer@example.com">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Send Email</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
