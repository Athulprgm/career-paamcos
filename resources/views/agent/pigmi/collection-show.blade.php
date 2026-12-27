@extends('superadmin.layouts.app')

@section('page-title', 'Collection Summary — '.$collection->collection_number)

@section('content')
@php
    $isCash = strtoupper((string) $collection->payment_method) === 'CASH';
    $isVerified = $collection->isVerified();
    $isRejected = $collection->isRejected();
    $isReversed = $collection->status === 'REVERSED';
    $friendlyStatus = match($collection->status) {
        'VERIFIED' => 'Confirmed',
        'REJECTED' => 'Needs Attention (Rejected)',
        'REVERSED' => 'Reversed',
        default => $isCash ? 'Awaiting Super Admin Approval' : 'Awaiting Approval',
    };
    $txTimeFormatted = null;
    if ($collection->transaction_time) {
        try {
            $tStr = strlen($collection->transaction_time) === 5 ? $collection->transaction_time.':00' : $collection->transaction_time;
            $txTimeFormatted = \Carbon\Carbon::createFromFormat('H:i:s', $tStr, 'Asia/Kolkata')->format('h:i A');
        } catch (\Throwable) {
            $txTimeFormatted = $collection->transaction_time;
        }
    }
@endphp

<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Collection Summary</h1>
        <div class="page-breadcrumb">Pigmi Collection / {{ $collection->collection_number }}</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('agent.pigmi.history') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-arrow-left me-1"></i> History
        </a>
        <a href="{{ route('agent.pigmi.collect') }}" class="btn btn-dark btn-sm">
            <i class="bi bi-plus-lg me-1"></i> Collect Again
        </a>
    </div>
</div>

@include('agent.pigmi._nav')

<!-- Hero Summary -->
<div class="card border-0 shadow-sm mb-4 overflow-hidden" style="background: linear-gradient(135deg, #1C3A2A, #0A1510); color: #fff; border-radius: 22px;">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <span class="badge rounded-pill px-3 py-1 {{ $isVerified ? '' : ($isRejected ? 'bg-danger' : ($isReversed ? 'bg-secondary' : 'bg-warning text-dark')) }}"
                  style="{{ $isVerified ? 'background: #C8F44D; color: #10201A;' : '' }}">
                {{ $friendlyStatus }}
            </span>
            <span class="badge rounded-pill px-3 py-1" style="background: rgba(255,255,255,0.14);">
                <i class="bi {{ $isCash ? 'bi-cash-stack' : 'bi-qr-code-2' }} me-1"></i>{{ $isCash ? 'Cash Handover' : 'UPI / Bank QR' }}
            </span>
            @if($collection->ocr_capture_used)
                <span class="badge rounded-pill bg-info text-dark">
                    {{ $collection->ocr_corrected ? 'OCR Edited' : 'OCR Scan' }}
                </span>
            @endif
        </div>

        <div class="small" style="color: rgba(255,255,255,0.72);">Collected from {{ $collection->customer?->name }}</div>
        <div class="display-5 fw-bold num-tabular mb-2">₹{{ number_format((float) $collection->amount, 2) }}</div>
        <div class="small font-monospace" style="color: rgba(255,255,255,0.72);">
            {{ $collection->collection_number }} &bull; {{ $collection->pigmiCustomerAccount?->pigmi_account_number }} &bull; {{ $collection->customer?->customer_number }}
        </div>
    </div>
</div>

@if($collection->isPending())
    <div class="alert alert-warning border-0 shadow-sm mb-4">
        <div class="fw-bold mb-1">
            {{ $isCash ? 'Cash-in-Hand Requires Super Admin Approval' : 'Awaiting Branch Approval' }}
        </div>
        <div class="small">
            {{ $isCash ? 'This cash entry is awaiting Super Admin approval.' : 'Once your branch verifies this UPI credit against the bank statement, the official receipt will be issued.' }}
            You can share a pending payment acknowledgment in the meantime.
        </div>
    </div>
@elseif($isRejected && $collection->rejection_reason)
    <div class="alert alert-danger border-0 shadow-sm mb-4">
        <div class="fw-bold mb-1">Branch Flagged This Deposit</div>
        <div class="small">{{ $collection->rejection_reason }}</div>
    </div>
@elseif($isReversed && $collection->reversal_reason)
    <div class="alert alert-secondary border-0 shadow-sm mb-4">
        <div class="fw-bold mb-1">Collection Reversed</div>
        <div class="small">{{ $collection->reversal_reason }}</div>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">Payment Details</h6>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-5 text-muted">Pigmi Account</dt>
                    <dd class="col-sm-7 font-monospace fw-semibold">{{ $collection->pigmiCustomerAccount?->pigmi_account_number }}</dd>

                    <dt class="col-sm-5 text-muted">Customer</dt>
                    <dd class="col-sm-7">
                        <a href="{{ route('agent.pigmi.customers.show', $collection->pigmi_customer_account_id) }}" class="fw-semibold text-decoration-none">
                            {{ $collection->customer?->name }}
                        </a>
                        <span class="text-muted">({{ $collection->customer?->mobile }})</span>
                    </dd>

                    <dt class="col-sm-5 text-muted">Collected On</dt>
                    <dd class="col-sm-7">{{ $collection->collection_date?->format('d M Y') ?? '—' }}</dd>

                    <dt class="col-sm-5 text-muted">Paid Via</dt>
                    <dd class="col-sm-7">{{ $isCash ? 'Cash Handover' : 'UPI / Bank QR' }}</dd>

                    @if($collection->utr_number)
                        <dt class="col-sm-5 text-muted">Reference / UTR</dt>
                        <dd class="col-sm-7 font-monospace fw-semibold">{{ $collection->utr_number }}</dd>
                    @endif

                    @if($collection->transaction_date || $txTimeFormatted)
                        <dt class="col-sm-5 text-muted">Txn Date / Time (IST)</dt>
                        <dd class="col-sm-7 font-monospace">{{ $collection->transaction_date?->format('d M Y') ?? '—' }}{{ $txTimeFormatted ? ' · '.$txTimeFormatted : '' }}</dd>
                    @endif

                    @if($collection->qr_bank_name)
                        <dt class="col-sm-5 text-muted">Bank</dt>
                        <dd class="col-sm-7">{{ $collection->qr_bank_name }}</dd>
                    @endif

                    @if($collection->qr_upi_id)
                        <dt class="col-sm-5 text-muted">UPI ID</dt>
                        <dd class="col-sm-7 font-monospace">{{ $collection->qr_upi_id }}</dd>
                    @endif

                    @if($collection->receipt_number)
                        <dt class="col-sm-5 text-muted">Receipt #</dt>
                        <dd class="col-sm-7 font-monospace fw-bold text-success">{{ $collection->receipt_number }}</dd>
                    @endif

                    @if($collection->verifier)
                        <dt class="col-sm-5 text-muted">Confirmed By</dt>
                        <dd class="col-sm-7">{{ $collection->verifier->name }} ({{ $collection->verified_at?->format('d M Y, h:i A') }})</dd>
                    @endif

                    @if($collection->ledger_before_balance !== null && $collection->ledger_after_balance !== null)
                        <dt class="col-sm-5 text-muted">Balance Before / After</dt>
                        <dd class="col-sm-7 num-tabular">
                            ₹{{ number_format((float) $collection->ledger_before_balance, 2) }} &rarr;
                            <strong class="text-success">₹{{ number_format((float) $collection->ledger_after_balance, 2) }}</strong>
                        </dd>
                    @endif

                    @if($collection->remarks)
                        <dt class="col-sm-5 text-muted">Notes</dt>
                        <dd class="col-sm-7">{{ $collection->remarks }}</dd>
                    @endif
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        @if($collection->screenshot_path)
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold">Payment Evidence Photo</h6>
                </div>
                <div class="card-body text-center">
                    <a href="{{ route('agent.pigmi.collections.evidence', $collection) }}" target="_blank" rel="noopener">
                        <img src="{{ route('agent.pigmi.collections.evidence', $collection) }}" alt="Payment Evidence" class="img-fluid rounded border" style="max-height: 260px;">
                    </a>
                    <div class="small text-muted mt-2">Click image to open full size.</div>
                </div>
            </div>
        @endif

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">Actions</h6>
            </div>
            <div class="card-body d-grid gap-2">
                @if(! $isRejected && ! $isReversed)
                    <a href="{{ route('agent.pigmi.collections.receipt', $collection) }}" class="btn btn-dark fw-semibold">
                        <i class="bi bi-receipt me-1"></i> {{ $isVerified ? 'View & Share Official Receipt' : 'View Pending Acknowledgment' }}
                    </a>
                    <a href="{{ route('agent.pigmi.collections.receipt.pdf', $collection) }}" class="btn btn-outline-dark">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Download PDF
                    </a>
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#collectionEmailModal">
                        <i class="bi bi-envelope me-1"></i> Email Invoice to Customer
                    </button>
                @endif
                <a href="{{ route('agent.pigmi.customers.show', $collection->pigmi_customer_account_id) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-journal-text me-1"></i> View Customer Passbook
                </a>
            </div>
        </div>
    </div>
</div>

@if(! $isRejected && ! $isReversed)
<div class="modal fade" id="collectionEmailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('agent.pigmi.collections.send-email', $collection) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Email Invoice — {{ $collection->collection_number }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small fw-semibold">Customer Email Address *</label>
                <input type="email" name="email" value="{{ $collection->customer?->email }}" class="form-control" required placeholder="customer@example.com">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Send Invoice</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
