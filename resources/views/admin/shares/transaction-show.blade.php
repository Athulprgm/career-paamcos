@extends('superadmin.layouts.app')

@section('page-title', 'Share Transaction: ' . $shareTransaction->transaction_number)

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Share Transaction: {{ $shareTransaction->transaction_number }}</h1>
        <div class="page-breadcrumb">
            <a href="{{ route('admin.shares.index') }}" class="text-decoration-none text-muted">Share Management</a> /
            <a href="{{ route('admin.shares.transactions') }}" class="text-decoration-none text-muted">Transactions</a> /
            {{ $shareTransaction->transaction_number }}
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        {{-- Verify Button --}}
        @if($shareTransaction->canBeVerified() && (auth()->user()->isAdmin() || auth()->user()->hasPermission('verify-shares') || auth()->user()->hasPermission('manage-shares')))
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#verifyShareModal">
                <i class="bi bi-shield-check me-1"></i> Verify Payment
            </button>
        @endif

        {{-- Approve Button --}}
        @if($shareTransaction->canBeApproved() && (auth()->user()->isAdmin() || auth()->user()->hasPermission('approve-shares') || auth()->user()->hasPermission('manage-shares')))
            <form action="{{ route('admin.shares.transactions.approve', $shareTransaction) }}" method="POST" class="d-inline"
                  data-confirm="Approve {{ $shareTransaction->shares_count }} shares (₹{{ number_format((float) $shareTransaction->amount, 2) }}) for {{ $shareTransaction->holder_name }} and issue a Digital Share Certificate?"
                  data-confirm-title="Approve Share Allotment"
                  data-confirm-type="success"
                  data-confirm-btn="Approve &amp; Issue Certificate">
                @csrf
                <button type="submit" class="btn btn-success btn-sm">
                    <i class="bi bi-check-circle me-1"></i> Approve &amp; Allot Shares
                </button>
            </form>
        @endif

        {{-- Reject Button --}}
        @if($shareTransaction->canBeRejected() && (auth()->user()->isAdmin() || auth()->user()->hasPermission('approve-shares') || auth()->user()->hasPermission('manage-shares')))
            <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectShareModal">
                <i class="bi bi-x-circle me-1"></i> Reject
            </button>
        @endif

        {{-- Receipt & Certificate --}}
        <a href="{{ route('admin.shares.transactions.receipt', $shareTransaction) }}" target="_blank" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-receipt me-1"></i> Payment Receipt
        </a>
        @if($shareTransaction->isApproved() && $shareTransaction->certificate_number)
            <a href="{{ route('admin.shares.transactions.certificate', $shareTransaction) }}" target="_blank" class="btn btn-dark btn-sm">
                <i class="bi bi-award me-1"></i> Digital Share Certificate
            </a>
        @endif

        <a href="{{ route('admin.shares.show', $shareTransaction->shareAccount) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-person-lines-fill me-1"></i> Share Account
        </a>
    </div>
</div>

@if($shareTransaction->isRejected() && $shareTransaction->rejection_reason)
    <div class="alert alert-danger border mb-3">
        <strong>Rejection Reason:</strong> {{ $shareTransaction->rejection_reason }}
    </div>
@endif

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card border mb-3">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">Share Purchase &amp; Payment Record</h6>
                <span class="{{ $shareTransaction->getStatusBadgeClass() }}">{{ str_replace('_', ' ', $shareTransaction->status) }}</span>
            </div>
            <div class="card-body">
                <div class="row g-3 small">
                    <div class="col-sm-4">
                        <div class="text-muted">Transaction Number</div>
                        <div class="fw-bold font-monospace">{{ $shareTransaction->transaction_number }}</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted">Share Account</div>
                        <div class="fw-bold font-monospace">{{ $shareTransaction->shareAccount?->share_account_number }}</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted">Purchase Type</div>
                        <div class="fw-semibold">{{ $shareTransaction->purchase_type }}</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted">Shareholder</div>
                        <div class="fw-bold">{{ $shareTransaction->holder_name }}</div>
                        <div class="text-muted font-monospace">{{ $shareTransaction->holder_code }} ({{ $shareTransaction->holder_type }})</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted">Shares &amp; Face Value</div>
                        <div class="fw-bold num-tabular">{{ number_format($shareTransaction->shares_count) }} Shares &times; ₹{{ number_format((float) $shareTransaction->share_price, 2) }}</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted">Total Amount</div>
                        <div class="fs-5 fw-bold text-success num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($shareTransaction->amount, 2) }}</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted">Payment Mode</div>
                        <div class="fw-semibold">{{ str_replace('_', ' ', $shareTransaction->payment_mode) }}</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted">Payment Reference</div>
                        <div class="fw-semibold font-monospace">{{ $shareTransaction->payment_reference ?? '—' }}</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted">Payment Date</div>
                        <div class="fw-semibold">{{ $shareTransaction->payment_date?->format('d M Y') }}</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted">Receipt Number</div>
                        <div class="fw-bold font-monospace">{{ $shareTransaction->receipt_number }}</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted">Certificate Number</div>
                        <div class="fw-bold font-monospace text-success">{{ $shareTransaction->certificate_number ?? 'Pending Approval' }}</div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted">Distinctive Share Nos.</div>
                        <div class="fw-bold font-monospace">{{ $shareTransaction->distinctive_range_label ?? 'Pending Approval' }}</div>
                    </div>
                    @if($shareTransaction->remarks)
                        <div class="col-12">
                            <div class="text-muted">Remarks</div>
                            <div class="p-2 bg-light rounded border">{{ $shareTransaction->remarks }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Audit Log -->
        <div class="card border">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">Audit Trail</h6>
            </div>
            <div class="card-body p-0">
                @if($shareTransaction->auditLogs->isNotEmpty())
                    <ul class="list-group list-group-flush">
                        @foreach($shareTransaction->auditLogs as $log)
                            <li class="list-group-item small py-2">
                                <div class="d-flex justify-content-between">
                                    <strong>{{ $log->event }}</strong>
                                    <span class="text-muted">{{ $log->created_at?->format('d M Y H:i') }}</span>
                                </div>
                                <div class="text-secondary mt-1">{{ $log->description }}</div>
                                <div class="text-muted" style="font-size: 0.72rem;">By: {{ $log->user_name ?? 'System' }}</div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="p-3 text-center text-muted small">No audit entries logged.</div>
                @endif
            </div>
        </div>
    </div>

    <!-- Verification & Approval Timeline -->
    <div class="col-lg-4">
        <div class="card border">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">Maker-Checker Workflow</h6>
            </div>
            <div class="card-body small">
                <div class="mb-3">
                    <div class="text-muted">Recorded By</div>
                    <div class="fw-semibold">{{ $shareTransaction->creator?->name ?? 'System' }}</div>
                    <div class="text-muted">{{ $shareTransaction->created_at?->format('d M Y, h:i A') }}</div>
                </div>
                <div class="mb-3">
                    <div class="text-muted">Verified By</div>
                    <div class="fw-semibold">{{ $shareTransaction->verifier?->name ?? 'Pending Verification' }}</div>
                    @if($shareTransaction->verified_at)
                        <div class="text-muted">{{ $shareTransaction->verified_at->format('d M Y, h:i A') }}</div>
                    @endif
                    @if($shareTransaction->verification_remarks)
                        <div class="mt-1 fst-italic text-secondary">"{{ $shareTransaction->verification_remarks }}"</div>
                    @endif
                </div>
                <div>
                    <div class="text-muted">Approved / Rejected By</div>
                    @if($shareTransaction->isApproved())
                        <div class="fw-semibold text-success">{{ $shareTransaction->approver?->name ?? 'Admin' }}</div>
                        <div class="text-muted">{{ $shareTransaction->approved_at?->format('d M Y, h:i A') }}</div>
                    @elseif($shareTransaction->isRejected())
                        <div class="fw-semibold text-danger">{{ $shareTransaction->rejecter?->name ?? 'Admin' }}</div>
                        <div class="text-muted">{{ $shareTransaction->rejected_at?->format('d M Y, h:i A') }}</div>
                    @else
                        <div class="text-muted">Awaiting Authorization</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Verify Modal -->
@if($shareTransaction->canBeVerified())
<div class="modal fade" id="verifyShareModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('admin.shares.transactions.verify', $shareTransaction) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fs-6 fw-bold">Verify Share Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Confirm payment receipt <strong>{{ $shareTransaction->receipt_number }}</strong> for <strong>₹{{ number_format((float) $shareTransaction->amount, 2) }}</strong> ({{ $shareTransaction->shares_count }} shares).</p>
                <label class="form-label small fw-medium">Verification Remarks (Optional)</label>
                <textarea name="verification_remarks" class="form-control" rows="2" placeholder="Payment reference checked and matched..."></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Confirm Verification</button>
            </div>
        </form>
    </div>
</div>
@endif

<!-- Reject Modal -->
@if($shareTransaction->canBeRejected())
<div class="modal fade" id="rejectShareModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('admin.shares.transactions.reject', $shareTransaction) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fs-6 fw-bold text-danger">Reject Share Purchase</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small fw-medium">Rejection Reason <span class="text-danger">*</span></label>
                <textarea name="rejection_reason" class="form-control" rows="3" required placeholder="Specify why this share purchase request is being rejected..."></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm">Reject Transaction</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
