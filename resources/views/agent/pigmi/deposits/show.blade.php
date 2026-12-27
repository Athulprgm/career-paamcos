@extends('superadmin.layouts.app')

@section('page-title', 'Deposit Collection Summary — '.$submission->collection_number)

@section('content')
@php
    $isCash = strtoupper((string) $submission->payment_method) === 'CASH';
    $isVerified = $submission->isVerified();
    $isRejected = $submission->isRejected();
    $isReversed = $submission->isReversed();
    $friendlyStatus = match($submission->status) {
        'VERIFIED' => 'Confirmed',
        'REJECTED' => 'Needs Attention (Rejected)',
        'REVERSED' => 'Reversed',
        default => $isCash ? 'Awaiting Super Admin Approval' : 'Awaiting Approval',
    };
    $txTimeFormatted = null;
    if ($submission->transaction_time) {
        try {
            $tStr = strlen($submission->transaction_time) === 5 ? $submission->transaction_time.':00' : $submission->transaction_time;
            $txTimeFormatted = \Carbon\Carbon::createFromFormat('H:i:s', $tStr, 'Asia/Kolkata')->format('h:i A');
        } catch (\Throwable) {
            $txTimeFormatted = $submission->transaction_time;
        }
    }
@endphp

<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Deposit Collection Summary</h1>
        <div class="page-breadcrumb">Pigmi Collection / {{ $submission->collection_number }}</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('agent.pigmi.deposit-collections.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-arrow-left me-1"></i> History
        </a>
        <a href="{{ route('agent.pigmi.deposits.collect') }}" class="btn btn-dark btn-sm">
            <i class="bi bi-plus-lg me-1"></i> Collect Another
        </a>
    </div>
</div>

@include('agent.pigmi._nav')

<!-- Hero -->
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
        </div>

        <div class="small" style="color: rgba(255,255,255,0.72);">Collected from {{ $submission->customer?->name }}</div>
        <div class="display-5 fw-bold num-tabular mb-2">₹{{ number_format((float) $submission->amount, 2) }}</div>
        <div class="small font-monospace" style="color: rgba(255,255,255,0.72);">
            {{ $submission->collection_number }} &bull; {{ $submission->scheme?->name }} &bull; {{ $submission->deposit?->deposit_number }}
        </div>
    </div>
</div>

@if($submission->isPending())
    <div class="alert alert-warning border-0 shadow-sm mb-4">
        <div class="fw-bold mb-1">{{ $isCash ? 'Cash-in-Hand Requires Super Admin Approval' : 'Awaiting Branch Approval' }}</div>
        <div class="small">Once confirmed by Head Office / Branch Admin, the official receipt and updated deposit balance will be issued.</div>
    </div>
@elseif($isRejected && $submission->rejection_reason)
    <div class="alert alert-danger border-0 shadow-sm mb-4">
        <div class="fw-bold mb-1">Branch Flagged This Deposit Collection</div>
        <div class="small">{{ $submission->rejection_reason }}</div>
    </div>
@elseif($isReversed && $submission->reversal_reason)
    <div class="alert alert-secondary border-0 shadow-sm mb-4">
        <div class="fw-bold mb-1">Collection Reversed</div>
        <div class="small">{{ $submission->reversal_reason }}</div>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Payment Details</h6></div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-5 text-muted">Deposit Account</dt>
                    <dd class="col-sm-7 font-monospace fw-semibold">{{ $submission->deposit?->deposit_number }}</dd>

                    <dt class="col-sm-5 text-muted">Scheme</dt>
                    <dd class="col-sm-7">{{ $submission->scheme?->name }}</dd>

                    <dt class="col-sm-5 text-muted">Collection Mode</dt>
                    <dd class="col-sm-7">{{ $submission->collection_mode }}</dd>

                    <dt class="col-sm-5 text-muted">Collected On</dt>
                    <dd class="col-sm-7">{{ $submission->collection_date?->format('d M Y') ?? '—' }}</dd>

                    <dt class="col-sm-5 text-muted">Paid Via</dt>
                    <dd class="col-sm-7">{{ $isCash ? 'Cash Handover' : 'UPI / Bank QR' }}</dd>

                    @if($submission->utr_number)
                        <dt class="col-sm-5 text-muted">Reference / UTR</dt>
                        <dd class="col-sm-7 font-monospace fw-semibold">{{ $submission->utr_number }}</dd>
                    @endif

                    @if($submission->transaction_date || $txTimeFormatted)
                        <dt class="col-sm-5 text-muted">Txn Date / Time (IST)</dt>
                        <dd class="col-sm-7 font-monospace">{{ $submission->transaction_date?->format('d M Y') ?? '—' }}{{ $txTimeFormatted ? ' · '.$txTimeFormatted : '' }}</dd>
                    @endif

                    @if($submission->receipt_number)
                        <dt class="col-sm-5 text-muted">Receipt #</dt>
                        <dd class="col-sm-7 font-monospace fw-bold text-success">{{ $submission->receipt_number }}</dd>
                    @endif

                    @if($submission->verifiedBy)
                        <dt class="col-sm-5 text-muted">Confirmed By</dt>
                        <dd class="col-sm-7">{{ $submission->verifiedBy->name }} ({{ $submission->verified_at?->format('d M Y, h:i A') }})</dd>
                    @endif

                    @if($submission->remarks)
                        <dt class="col-sm-5 text-muted">Notes</dt>
                        <dd class="col-sm-7">{{ $submission->remarks }}</dd>
                    @endif
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        @if($submission->screenshot_path)
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Payment Evidence Photo</h6></div>
                <div class="card-body text-center">
                    <a href="{{ route('agent.pigmi.deposit-collections.evidence', $submission) }}" target="_blank" rel="noopener">
                        <img src="{{ route('agent.pigmi.deposit-collections.evidence', $submission) }}" alt="Payment Evidence" class="img-fluid rounded border" style="max-height: 260px;">
                    </a>
                    <div class="small text-muted mt-2">Click image to open full size.</div>
                </div>
            </div>
        @endif

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Actions</h6></div>
            <div class="card-body d-grid gap-2">
                @if(! $isRejected && ! $isReversed)
                    <a href="{{ route('agent.pigmi.deposit-collections.receipt', $submission) }}" class="btn btn-dark fw-semibold">
                        <i class="bi bi-receipt me-1"></i> {{ $isVerified ? 'View & Share Receipt' : 'View Acknowledgment & Share' }}
                    </a>
                    <a href="{{ route('agent.pigmi.deposit-collections.receipt.pdf', $submission) }}" class="btn btn-outline-dark">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Download PDF
                    </a>
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#depEmailModal">
                        <i class="bi bi-envelope me-1"></i> Email Receipt to Customer
                    </button>
                @endif
                <a href="{{ route('agent.pigmi.deposits.collect') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-plus-circle me-1"></i> Collect Another Deposit
                </a>
            </div>
        </div>
    </div>
</div>

@if(! $isRejected && ! $isReversed)
<div class="modal fade" id="depEmailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('agent.pigmi.deposit-collections.send-email', $submission) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Email Receipt — {{ $submission->collection_number }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small fw-semibold">Customer Email Address *</label>
                <input type="email" name="email" value="{{ $submission->customer?->email }}" class="form-control" required placeholder="customer@example.com">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Send Receipt</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
