@extends('superadmin.layouts.app')

@section('page-title', 'Pigmi Payment Verification')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Pigmi Payment Verification</h1>
        <div class="page-breadcrumb">Pigmi Collection / Verify UTR, Transaction Timestamp (IST), Payment Evidence &amp; Bank Reconciliation</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('admin.pigmi.verifications', ['status' => 'PENDING']) }}" class="btn btn-sm {{ $statusFilter === 'PENDING' ? 'btn-warning fw-bold' : 'btn-outline-warning' }}">
            Pending ({{ $counts['pending'] }})
        </a>
        <a href="{{ route('admin.pigmi.verifications', ['status' => 'VERIFIED']) }}" class="btn btn-sm {{ $statusFilter === 'VERIFIED' ? 'btn-success fw-bold' : 'btn-outline-success' }}">
            Verified ({{ $counts['verified'] }})
        </a>
        <a href="{{ route('admin.pigmi.verifications', ['status' => 'REJECTED']) }}" class="btn btn-sm {{ $statusFilter === 'REJECTED' ? 'btn-danger fw-bold' : 'btn-outline-danger' }}">
            Rejected ({{ $counts['rejected'] }})
        </a>
        <a href="{{ route('admin.pigmi.verifications', ['status' => 'ALL']) }}" class="btn btn-sm {{ $statusFilter === 'ALL' ? 'btn-dark fw-bold' : 'btn-outline-dark' }}">
            All
        </a>
    </div>
</div>

@include('admin.pigmi._nav')

<div class="card mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('admin.pigmi.verifications') }}" class="d-flex gap-2 flex-wrap align-items-end">
            <input type="hidden" name="status" value="{{ $statusFilter }}">
            <div style="min-width: 220px;" class="flex-grow-1 flex-md-grow-0">
                <label class="form-label text-muted small mb-1">Search UTR / Collection # / Customer</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="UTR, PGMC#, customer, agent...">
            </div>
            <div style="min-width: 140px;">
                <label class="form-label text-muted small mb-1">Method</label>
                <select name="payment_method" class="form-select form-select-sm">
                    <option value="">All Methods</option>
                    <option value="UPI_QR" {{ strtoupper((string) request('payment_method')) === 'UPI_QR' ? 'selected' : '' }}>UPI / Bank QR</option>
                    <option value="CASH" {{ strtoupper((string) request('payment_method')) === 'CASH' ? 'selected' : '' }}>Cash</option>
                </select>
            </div>
            <div style="min-width: 170px;">
                <label class="form-label text-muted small mb-1">Agent</label>
                <select name="agent_id" class="form-select form-select-sm">
                    <option value="">All Agents</option>
                    @foreach($agents as $ag)
                        <option value="{{ $ag->id }}" {{ (string) request('agent_id') === (string) $ag->id ? 'selected' : '' }}>{{ $ag->name }}</option>
                    @endforeach
                </select>
            </div>
            <div style="min-width: 130px;">
                <label class="form-label text-muted small mb-1">From Date</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control form-control-sm">
            </div>
            <div style="min-width: 130px;">
                <label class="form-label text-muted small mb-1">To Date</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control form-control-sm">
            </div>
            <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i> Filter</button>
            <a href="{{ route('admin.pigmi.verifications', ['status' => $statusFilter]) }}" class="btn btn-outline-dark btn-sm">Reset</a>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        @if($collections->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Collection # / Date</th>
                            <th>Customer</th>
                            <th>Agent</th>
                            <th>Method</th>
                            <th>UTR &amp; Txn Timestamp (IST)</th>
                            <th class="text-end">Amount (₹)</th>
                            <th>Evidence</th>
                            <th>Warnings</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($collections as $col)
                            @php
                                $isCash = strtoupper((string) $col->payment_method) === \App\Models\PigmiCollection::PAYMENT_METHOD_CASH;
                                $acc = $col->pigmiCustomerAccount;
                                $exceedsOutstanding = $acc && (float) $acc->target_amount > 0 && (float) $col->amount > (float) $acc->outstanding_balance;
                                $warnings = $pigmiWarnings[$col->id] ?? [];
                                $txTimeFormatted = $col->transaction_time
                                    ? \Carbon\Carbon::createFromFormat('H:i:s', strlen($col->transaction_time) === 5 ? $col->transaction_time.':00' : $col->transaction_time, 'Asia/Kolkata')->format('h:i A')
                                    : null;
                            @endphp
                            <tr>
                                <td>
                                    <div class="font-monospace fw-semibold">{{ $col->collection_number }}</div>
                                    <div class="small text-muted">Col: {{ $col->collection_date?->format('d M Y') }}</div>
                                    @if($col->receipt_number)
                                        <div class="small text-success font-monospace">{{ $col->receipt_number }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $col->customer?->name }}</div>
                                    <div class="small text-muted font-monospace">{{ $col->customer?->customer_number }} &bull; Bal: ₹{{ number_format((float) ($acc?->outstanding_balance ?? 0), 2) }}</div>
                                </td>
                                <td>
                                    <div>{{ $col->agent?->name }}</div>
                                    <div class="small text-muted font-monospace">{{ $col->agent?->agent_id }}</div>
                                </td>
                                <td>
                                    <span class="badge {{ $isCash ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-info-subtle text-info-emphasis border border-info-subtle' }}">
                                        {{ $isCash ? 'Cash' : 'UPI QR' }}
                                    </span>
                                    @if($col->ocr_capture_used)
                                        <div class="mt-1">
                                            <span class="badge {{ $col->ocr_corrected ? 'bg-warning text-dark' : 'bg-primary-subtle text-primary-emphasis border border-primary-subtle' }}">
                                                {{ $col->ocr_corrected ? 'OCR Edited' : 'OCR Scan' }}
                                            </span>
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    <div class="font-monospace fw-semibold">{{ $col->utr_number }}</div>
                                    @if($col->transaction_date || $txTimeFormatted)
                                        <div class="small text-dark">
                                            <i class="bi bi-clock me-1 text-muted"></i>{{ $col->transaction_date?->format('d M Y') ?? '—' }}{{ $txTimeFormatted ? ' · '.$txTimeFormatted.' IST' : '' }}
                                        </div>
                                    @elseif(! $isCash)
                                        <div class="small text-muted">Txn time not provided</div>
                                    @endif
                                    @if($col->qr_upi_id)
                                        <div class="small text-muted">{{ $col->qr_upi_id }}</div>
                                    @endif
                                </td>
                                <td class="text-end fw-bold num-tabular">₹{{ number_format((float) $col->amount, 2) }}</td>
                                <td>
                                    @if($col->screenshot_url)
                                        <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#ssModal{{ $col->id }}">
                                            <i class="bi bi-image"></i> View
                                        </button>
                                    @else
                                        <span class="text-muted small">None</span>
                                    @endif
                                </td>
                                <td class="text-wrap" style="min-width: 190px; max-width: 260px;">
                                    @if(! empty($warnings))
                                        <div class="d-flex flex-column gap-1">
                                            @foreach($warnings as $w)
                                                <span class="badge text-start text-wrap {{ $w['level'] === 'danger' ? 'bg-danger-subtle text-danger-emphasis border border-danger-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' }}">
                                                    <i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $w['message'] }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">Checks OK</span>
                                    @endif
                                </td>
                                <td>
                                    @if($col->isVerified())
                                        <span class="badge bg-success">VERIFIED</span>
                                        <div class="small text-muted">{{ $col->verifier?->name }}</div>
                                    @elseif($col->isRejected())
                                        <span class="badge bg-danger">REJECTED</span>
                                        <div class="small text-danger text-wrap" style="max-width: 180px;">{{ $col->rejection_reason }}</div>
                                    @else
                                        <span class="badge bg-warning text-dark">PENDING</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if($col->isPending() && (auth()->user()?->isAdmin() || auth()->user()?->hasPermission('verify-pigmi-payments')))
                                        <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#verifyModal{{ $col->id }}">
                                            <i class="bi bi-check2-circle"></i> Verify
                                        </button>
                                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectModal{{ $col->id }}">
                                            <i class="bi bi-x-circle"></i> Reject
                                        </button>
                                    @elseif($col->isVerified())
                                        <a href="{{ route('admin.pigmi.collections.receipt', $col) }}" target="_blank" class="btn btn-outline-dark btn-sm">
                                            <i class="bi bi-receipt"></i> Receipt
                                        </a>
                                        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#emailModal{{ $col->id }}">
                                            <i class="bi bi-envelope"></i> Email
                                        </button>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($collections->hasPages())
                <div class="p-3 border-top">{{ $collections->links() }}</div>
            @endif
        @else
            <div class="p-5 text-center text-muted">No Pigmi collection submissions found for the selected filter.</div>
        @endif
    </div>
</div>

@foreach($collections as $col)
    @php
        $exceedsOutstanding = $col->pigmiCustomerAccount && (float) $col->amount > (float) $col->pigmiCustomerAccount->outstanding_balance;
        $warnings = $pigmiWarnings[$col->id] ?? [];
        $txTimeFormatted = $col->transaction_time
            ? \Carbon\Carbon::createFromFormat('H:i:s', strlen($col->transaction_time) === 5 ? $col->transaction_time.':00' : $col->transaction_time, 'Asia/Kolkata')->format('h:i A')
            : null;
    @endphp

    @if($col->isVerified())
    <div class="modal fade" id="emailModal{{ $col->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('admin.pigmi.collections.send-email', $col) }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Email Receipt Invoice — {{ $col->collection_number }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Customer Email Address <span class="text-danger">*</span></label>
                        <input type="email" name="email" value="{{ $col->customer?->email }}" class="form-control" required placeholder="customer@example.com">
                        <div class="form-text">Sends official receipt {{ $col->receipt_number }} to the customer.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-send me-1"></i> Send Invoice</button>
                </div>
            </form>
        </div>
    </div>
    @endif

    @if($col->screenshot_url)
    <div class="modal fade" id="ssModal{{ $col->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Payment Evidence — {{ $col->collection_number }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center">
                    <img src="{{ $col->screenshot_url }}" alt="Payment Screenshot" class="img-fluid rounded border">
                    <div class="small text-muted mt-2 font-monospace">
                        UTR: {{ $col->utr_number }} &bull; ₹{{ number_format((float) $col->amount, 2) }}
                        @if($col->transaction_date || $txTimeFormatted)
                            <br>Txn Time: {{ $col->transaction_date?->format('d M Y') ?? '—' }} {{ $txTimeFormatted ? $txTimeFormatted.' IST' : '' }}
                        @endif
                    </div>
                </div>
                <div class="modal-footer">
                    <a href="{{ $col->screenshot_url }}" target="_blank" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-box-arrow-up-right"></i> Open Full Image
                    </a>
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    @endif

    @if($col->isPending())
    <div class="modal fade" id="verifyModal{{ $col->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('admin.pigmi.collections.verify', $col) }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Verify Pigmi Payment — {{ $col->collection_number }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light border small">
                        <div><strong>Customer:</strong> {{ $col->customer?->name }} ({{ $col->customer?->customer_number }})</div>
                        <div><strong>Amount:</strong> ₹{{ number_format((float) $col->amount, 2) }}</div>
                        <div><strong>UTR Reference:</strong> <span class="font-monospace">{{ $col->utr_number }}</span></div>
                        <div><strong>Transaction Date &amp; Time (IST):</strong> {{ $col->transaction_date?->format('d M Y') ?? '—' }}{{ $txTimeFormatted ? ' · '.$txTimeFormatted : '' }}</div>
                        <div><strong>Current Outstanding:</strong> ₹{{ number_format((float) ($col->pigmiCustomerAccount?->outstanding_balance ?? 0), 2) }}</div>
                    </div>
                    @if(! empty($warnings))
                        <div class="alert alert-warning border small">
                            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Reconciliation Warnings</div>
                            <ul class="mb-0 ps-3">
                                @foreach($warnings as $w)
                                    <li>{{ $w['message'] }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="mb-3">
                        <label class="form-label">Verification Remarks (Optional)</label>
                        <textarea name="verification_remarks" rows="2" class="form-control" placeholder="Bank statement matched / verified"></textarea>
                    </div>
                    @if($exceedsOutstanding)
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="allow_advance" value="1" id="allowAdv{{ $col->id }}" checked>
                        <label class="form-check-label small fw-semibold text-primary" for="allowAdv{{ $col->id }}">
                            Approve as Advance Collection beyond current outstanding balance
                        </label>
                    </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Confirm Verify &amp; Credit Ledger</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="rejectModal{{ $col->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('admin.pigmi.collections.reject', $col) }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title text-danger">Reject Payment — {{ $col->collection_number }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3 small text-muted">
                        Rejecting payment of <strong>₹{{ number_format((float) $col->amount, 2) }}</strong> (UTR: <span class="font-monospace">{{ $col->utr_number }}</span>). Confirmed customer ledger will NOT be modified.
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Rejection Reason <span class="text-danger">*</span></label>
                        <textarea name="rejection_reason" rows="3" class="form-control" required placeholder="e.g., UTR not found in bank statement or amount mismatch"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject Payment</button>
                </div>
            </form>
        </div>
    </div>
    @endif
@endforeach

@if(isset($depositSubmissions) && $depositSubmissions->isNotEmpty())
<div class="card border-0 shadow-sm mt-4">
    <div class="card-header bg-white py-3 fw-bold">
        <i class="bi bi-layers me-1"></i> Deposit Scheme Collection Submissions
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 text-nowrap">
                <thead class="table-light">
                    <tr>
                        <th>Collection # / Date</th>
                        <th>Customer / Deposit</th>
                        <th>Scheme</th>
                        <th>Agent</th>
                        <th>UTR &amp; Txn Timestamp (IST)</th>
                        <th class="text-end">Amount</th>
                        <th>Evidence</th>
                        <th>Warnings</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($depositSubmissions as $sub)
                        @php
                            $subIsCash = strtoupper((string) $sub->payment_method) === \App\Models\DepositCollectionSubmission::METHOD_CASH;
                            $subWarnings = $depositWarnings[$sub->id] ?? [];
                            $subTimeFormatted = $sub->transaction_time
                                ? \Carbon\Carbon::createFromFormat('H:i:s', strlen($sub->transaction_time) === 5 ? $sub->transaction_time.':00' : $sub->transaction_time, 'Asia/Kolkata')->format('h:i A')
                                : null;
                        @endphp
                        <tr>
                            <td class="small fw-semibold">
                                {{ $sub->collection_number }}
                                <div class="text-muted">Col: {{ $sub->collection_date?->format('d M Y') }}</div>
                            </td>
                            <td class="small"><strong>{{ $sub->customer?->name }}</strong><div class="text-muted">{{ $sub->deposit?->deposit_number }}</div></td>
                            <td class="small">{{ $sub->scheme?->name }}</td>
                            <td class="small">{{ $sub->agent?->name }}</td>
                            <td class="small">
                                <div>
                                    <span class="badge {{ $subIsCash ? 'bg-warning-subtle text-warning-emphasis border' : 'bg-info-subtle text-info-emphasis border' }}">{{ $sub->payment_method }}</span>
                                    @if($sub->ocr_capture_used)
                                        <span class="badge {{ $sub->ocr_corrected ? 'bg-warning text-dark' : 'bg-primary-subtle text-primary-emphasis border' }}">
                                            {{ $sub->ocr_corrected ? 'OCR Edited' : 'OCR Scan' }}
                                        </span>
                                    @endif
                                </div>
                                <div class="font-monospace fw-semibold mt-1">{{ $sub->utr_number ?: '—' }}</div>
                                @if($sub->transaction_date || $subTimeFormatted)
                                    <div class="text-dark">
                                        <i class="bi bi-clock me-1 text-muted"></i>{{ $sub->transaction_date?->format('d M Y') ?? '—' }}{{ $subTimeFormatted ? ' · '.$subTimeFormatted.' IST' : '' }}
                                    </div>
                                @endif
                            </td>
                            <td class="text-end fw-bold">₹{{ number_format((float)$sub->amount, 2) }}</td>
                            <td>
                                @if($sub->screenshot_url)
                                    <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#depSsModal{{ $sub->id }}">
                                        <i class="bi bi-image"></i> View
                                    </button>
                                @else
                                    <span class="text-muted small">None</span>
                                @endif
                            </td>
                            <td class="text-wrap" style="min-width: 190px; max-width: 260px;">
                                @if(! empty($subWarnings))
                                    <div class="d-flex flex-column gap-1">
                                        @foreach($subWarnings as $w)
                                            <span class="badge text-start text-wrap {{ $w['level'] === 'danger' ? 'bg-danger-subtle text-danger-emphasis border border-danger-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' }}">
                                                <i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $w['message'] }}
                                            </span>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">Checks OK</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $sub->isVerified() ? 'bg-success' : ($sub->isPending() ? 'bg-warning text-dark' : 'bg-danger') }}">{{ $sub->status }}</span>
                                @if($sub->isRejected() && $sub->rejection_reason)
                                    <div class="small text-danger text-wrap" style="max-width: 160px;">{{ $sub->rejection_reason }}</div>
                                @endif
                            </td>
                            <td class="text-end">
                                @if($sub->isPending() && (auth()->user()?->isAdmin() || auth()->user()?->hasPermission('verify-pigmi-payments')))
                                    <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#depVerifyModal{{ $sub->id }}">
                                        <i class="bi bi-check2-circle"></i> Verify
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#depRejectModal{{ $sub->id }}">
                                        <i class="bi bi-x-circle"></i> Reject
                                    </button>
                                @elseif($sub->isVerified() && (auth()->user()?->isSuperAdmin() || auth()->user()?->isAdmin()))
                                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#depEmailModal{{ $sub->id }}">
                                        <i class="bi bi-envelope"></i> Email
                                    </button>
                                    <form method="POST" action="{{ route('admin.pigmi.deposit-submissions.reverse', $sub) }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="reversal_reason" value="Authorized reversal by admin">
                                        <button type="submit" class="btn btn-outline-warning btn-sm" onclick="return confirm('Reverse this verified deposit collection?')">Reverse</button>
                                    </form>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

@foreach($depositSubmissions as $sub)
    @php
        $subWarnings = $depositWarnings[$sub->id] ?? [];
        $subTimeFormatted = $sub->transaction_time
            ? \Carbon\Carbon::createFromFormat('H:i:s', strlen($sub->transaction_time) === 5 ? $sub->transaction_time.':00' : $sub->transaction_time, 'Asia/Kolkata')->format('h:i A')
            : null;
    @endphp
    @if($sub->screenshot_url)
    <div class="modal fade" id="depSsModal{{ $sub->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Payment Evidence — {{ $sub->collection_number }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center">
                    <img src="{{ $sub->screenshot_url }}" alt="Payment Screenshot" class="img-fluid rounded border">
                    <div class="small text-muted mt-2 font-monospace">
                        UTR: {{ $sub->utr_number ?: '—' }} &bull; ₹{{ number_format((float) $sub->amount, 2) }}
                        @if($sub->transaction_date || $subTimeFormatted)
                            <br>Txn Time: {{ $sub->transaction_date?->format('d M Y') ?? '—' }} {{ $subTimeFormatted ? $subTimeFormatted.' IST' : '' }}
                        @endif
                    </div>
                </div>
                <div class="modal-footer">
                    <a href="{{ $sub->screenshot_url }}" target="_blank" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-box-arrow-up-right"></i> Open Full Image
                    </a>
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    @endif

    @if($sub->isVerified())
    <div class="modal fade" id="depEmailModal{{ $sub->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('admin.pigmi.deposit-submissions.send-email', $sub) }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Email Deposit Receipt — {{ $sub->collection_number }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Customer Email Address <span class="text-danger">*</span></label>
                        <input type="email" name="email" value="{{ $sub->customer?->email }}" class="form-control" required placeholder="customer@example.com">
                        <div class="form-text">Sends official receipt {{ $sub->receipt_number ?: $sub->collection_number }} to the customer.</div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Optional Note</label>
                        <textarea name="custom_message" rows="2" class="form-control" maxlength="1000" placeholder="Optional note..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-send me-1"></i> Send Receipt</button>
                </div>
            </form>
        </div>
    </div>
    @endif

    @if($sub->isPending())
    <div class="modal fade" id="depVerifyModal{{ $sub->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('admin.pigmi.deposit-submissions.verify', $sub) }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Verify Deposit Payment — {{ $sub->collection_number }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light border small">
                        <div><strong>Customer:</strong> {{ $sub->customer?->name }} ({{ $sub->deposit?->deposit_number }})</div>
                        <div><strong>Scheme:</strong> {{ $sub->scheme?->name }}</div>
                        <div><strong>Amount:</strong> ₹{{ number_format((float) $sub->amount, 2) }}</div>
                        <div><strong>UTR Reference:</strong> <span class="font-monospace">{{ $sub->utr_number ?: '—' }}</span></div>
                        <div><strong>Transaction Date &amp; Time (IST):</strong> {{ $sub->transaction_date?->format('d M Y') ?? '—' }}{{ $subTimeFormatted ? ' · '.$subTimeFormatted : '' }}</div>
                    </div>
                    @if(! empty($subWarnings))
                        <div class="alert alert-warning border small">
                            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Reconciliation Warnings</div>
                            <ul class="mb-0 ps-3">
                                @foreach($subWarnings as $w)
                                    <li>{{ $w['message'] }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="mb-0">
                        <label class="form-label">Verification Remarks (Optional)</label>
                        <textarea name="verification_remarks" rows="2" class="form-control" placeholder="Bank credit verified in statement"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Confirm Verify &amp; Credit Deposit</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="depRejectModal{{ $sub->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('admin.pigmi.deposit-submissions.reject', $sub) }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title text-danger">Reject Deposit Payment — {{ $sub->collection_number }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3 small text-muted">
                        Rejecting deposit payment of <strong>₹{{ number_format((float) $sub->amount, 2) }}</strong> (UTR: <span class="font-monospace">{{ $sub->utr_number ?: '—' }}</span>). Deposit ledger will NOT be modified.
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Rejection Reason <span class="text-danger">*</span></label>
                        <textarea name="rejection_reason" rows="3" class="form-control" required placeholder="e.g., UTR not credited in bank account"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject Payment</button>
                </div>
            </form>
        </div>
    </div>
    @endif
@endforeach
@endif
@endsection
