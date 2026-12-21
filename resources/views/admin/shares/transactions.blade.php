@extends('superadmin.layouts.app')

@section('page-title', 'Share Purchase Transactions')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Share Purchase Transactions &amp; Approvals</h1>
        <div class="page-breadcrumb">
            <a href="{{ route('admin.shares.index') }}" class="text-decoration-none text-muted">Share Management</a> / Transactions
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.shares.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-people me-1"></i> Shareholders Registry
        </a>
        @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('create-shares') || auth()->user()->hasPermission('manage-shares'))
            <a href="{{ route('admin.shares.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-circle me-1"></i> Record Share Purchase
            </a>
        @endif
    </div>
</div>

<!-- Status Quick Filter Pills -->
<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="{{ route('admin.shares.transactions') }}" class="btn btn-sm {{ !request('status') ? 'btn-dark' : 'btn-outline-dark' }}">
        All
    </a>
    <a href="{{ route('admin.shares.transactions', ['status' => 'PENDING_VERIFICATION']) }}" class="btn btn-sm {{ request('status') === 'PENDING_VERIFICATION' ? 'btn-warning text-dark fw-semibold' : 'btn-outline-dark' }}">
        Pending Verification ({{ $counts['pending_verification'] }})
    </a>
    <a href="{{ route('admin.shares.transactions', ['status' => 'VERIFIED']) }}" class="btn btn-sm {{ request('status') === 'VERIFIED' ? 'btn-info text-dark fw-semibold' : 'btn-outline-dark' }}">
        Verified / Awaiting Approval ({{ $counts['verified'] }})
    </a>
    <a href="{{ route('admin.shares.transactions', ['status' => 'APPROVED']) }}" class="btn btn-sm {{ request('status') === 'APPROVED' ? 'btn-success fw-semibold' : 'btn-outline-dark' }}">
        Approved ({{ $counts['approved'] }})
    </a>
    <a href="{{ route('admin.shares.transactions', ['status' => 'REJECTED']) }}" class="btn btn-sm {{ request('status') === 'REJECTED' ? 'btn-danger fw-semibold' : 'btn-outline-dark' }}">
        Rejected ({{ $counts['rejected'] }})
    </a>
</div>

<!-- Search & Filters -->
<div class="card mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('admin.shares.transactions') }}" class="d-flex gap-2 flex-wrap align-items-end">
            <div style="min-width: 210px;" class="flex-grow-1 flex-md-grow-0">
                <label class="form-label text-muted small mb-1">Search</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Txn #, Receipt #, Cert #, Ref, Holder...">
            </div>
            <div style="min-width: 140px;">
                <label class="form-label text-muted small mb-1">Holder Type</label>
                <select name="holder_type" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="AGENT" {{ request('holder_type') === 'AGENT' ? 'selected' : '' }}>Agent</option>
                    <option value="CUSTOMER" {{ request('holder_type') === 'CUSTOMER' ? 'selected' : '' }}>Customer</option>
                </select>
            </div>
            <div style="min-width: 155px;">
                <label class="form-label text-muted small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="PENDING_VERIFICATION" {{ request('status') === 'PENDING_VERIFICATION' ? 'selected' : '' }}>PENDING VERIFICATION</option>
                    <option value="VERIFIED" {{ request('status') === 'VERIFIED' ? 'selected' : '' }}>VERIFIED</option>
                    <option value="APPROVED" {{ request('status') === 'APPROVED' ? 'selected' : '' }}>APPROVED</option>
                    <option value="REJECTED" {{ request('status') === 'REJECTED' ? 'selected' : '' }}>REJECTED</option>
                </select>
            </div>
            <div style="min-width: 145px;">
                <label class="form-label text-muted small mb-1">Payment Mode</label>
                <select name="payment_mode" class="form-select form-select-sm">
                    <option value="">All Modes</option>
                    @foreach(\App\Models\ShareTransaction::PAYMENT_MODES as $mode)
                        <option value="{{ $mode }}" {{ request('payment_mode') === $mode ? 'selected' : '' }}>{{ str_replace('_', ' ', $mode) }}</option>
                    @endforeach
                </select>
            </div>
            @if($restrictedBranchId === null)
            <div style="min-width: 155px;">
                <label class="form-label text-muted small mb-1">Branch</label>
                <select name="branch_id" class="form-select form-select-sm">
                    <option value="">All Branches</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ (string) request('branch_id') === (string) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div style="min-width: 130px;">
                <label class="form-label text-muted small mb-1">From Date</label>
                <input type="date" name="from_date" value="{{ request('from_date') }}" class="form-control form-control-sm">
            </div>
            <div style="min-width: 130px;">
                <label class="form-label text-muted small mb-1">To Date</label>
                <input type="date" name="to_date" value="{{ request('to_date') }}" class="form-control form-control-sm">
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i> Apply</button>
                <a href="{{ route('admin.shares.transactions') }}" class="btn btn-outline-dark btn-sm"><i class="bi bi-x-circle me-1"></i> Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Transactions Table -->
<div class="card">
    <div class="card-body p-0">
        @if($transactions->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Txn # / Receipt</th>
                            <th>Shareholder</th>
                            <th>Type</th>
                            <th class="text-end">Shares</th>
                            <th class="text-end">Amount (₹)</th>
                            <th>Payment</th>
                            <th>Certificate</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($transactions as $tx)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.shares.transactions.show', $tx) }}" class="fw-bold font-monospace text-decoration-none">
                                        {{ $tx->transaction_number }}
                                    </a>
                                    <div class="small text-muted font-monospace">{{ $tx->receipt_number }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $tx->holder_name }}</div>
                                    <div class="small text-muted">
                                        <span class="font-monospace">{{ $tx->holder_code }}</span>
                                        &bull; {{ $tx->holder_type }}
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">{{ $tx->purchase_type }}</span>
                                </td>
                                <td class="text-end fw-bold num-tabular">{{ number_format($tx->shares_count) }}</td>
                                <td class="text-end fw-bold num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($tx->amount, 2) }}</td>
                                <td class="small">
                                    <div>{{ str_replace('_', ' ', $tx->payment_mode) }}</div>
                                    <div class="text-muted">{{ $tx->payment_date?->format('d M Y') }} @if($tx->payment_reference) &bull; {{ $tx->payment_reference }} @endif</div>
                                </td>
                                <td class="small font-monospace">
                                    @if($tx->certificate_number)
                                        <a href="{{ route('admin.shares.transactions.certificate', $tx) }}" target="_blank" class="text-success fw-semibold text-decoration-none">
                                            {{ $tx->certificate_number }}
                                        </a>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td><span class="{{ $tx->getStatusBadgeClass() }}">{{ str_replace('_', ' ', $tx->status) }}</span></td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="{{ route('admin.shares.transactions.show', $tx) }}" class="btn btn-outline-dark btn-sm">
                                            Review
                                        </a>
                                        <a href="{{ route('admin.shares.transactions.receipt', $tx) }}" target="_blank" class="btn btn-outline-secondary btn-sm" title="Print Receipt">
                                            <i class="bi bi-receipt"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">
                {{ $transactions->links() }}
            </div>
        @else
            <div class="text-center py-5 text-muted">
                <i class="bi bi-receipt fs-1 d-block mb-2 opacity-50"></i>
                <div class="fw-semibold text-dark">No Share Transactions Match Your Filters</div>
            </div>
        @endif
    </div>
</div>
@endsection
