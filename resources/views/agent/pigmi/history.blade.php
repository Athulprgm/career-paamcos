@extends('superadmin.layouts.app')

@section('page-title', 'Pigmi Collection History')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Your Collection History</h1>
        <div class="page-breadcrumb">Pigmi Collection / Every daily deposit you have collected &amp; its status</div>
    </div>
    <a href="{{ route('agent.pigmi.collect') }}" class="btn btn-dark btn-sm">
        <i class="bi bi-qr-code-scan me-1"></i> Collect Pigmi
    </a>
</div>

@include('agent.pigmi._nav')

<!-- Summary Hero -->
<div class="card border-0 shadow-sm mb-4 overflow-hidden" style="background: linear-gradient(135deg, #0E6330, #0A4D24); color: #fff; border-radius: 20px;">
    <div class="card-body p-4">
        <div class="row g-3 align-items-center">
            <div class="col-6 col-md-3">
                <div class="small" style="color: rgba(255,255,255,0.72);">Collected Today</div>
                <div class="fs-3 fw-bold num-tabular">₹{{ number_format((float) $summary['today_amount'], 2) }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="small" style="color: rgba(255,255,255,0.72);">Saved This Month</div>
                <div class="fs-3 fw-bold num-tabular" style="color: #C8F44D;">₹{{ number_format((float) $summary['month_amount'], 2) }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="small" style="color: rgba(255,255,255,0.72);">Cash (All Active)</div>
                <div class="fs-5 fw-bold num-tabular">₹{{ number_format((float) $summary['cash_amount'], 2) }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="small" style="color: rgba(255,255,255,0.72);">UPI QR (All Active)</div>
                <div class="fs-5 fw-bold num-tabular">₹{{ number_format((float) $summary['upi_amount'], 2) }}</div>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top border-light border-opacity-25 small">
            <span class="badge rounded-pill bg-success">{{ $summary['verified_count'] }} Confirmed</span>
            <span class="badge rounded-pill bg-warning text-dark">{{ $summary['pending_count'] }} Awaiting Approval</span>
            <span class="badge rounded-pill bg-danger">{{ $summary['rejected_count'] }} Rejected</span>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('agent.pigmi.history') }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-4 col-xl-3">
                <label class="form-label small text-muted mb-1">Search</label>
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Customer, receipt #, UTR...">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label small text-muted mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="VERIFIED" {{ $status === 'VERIFIED' ? 'selected' : '' }}>Confirmed</option>
                    <option value="PENDING" {{ $status === 'PENDING' ? 'selected' : '' }}>Awaiting Approval</option>
                    <option value="REJECTED" {{ $status === 'REJECTED' ? 'selected' : '' }}>Rejected</option>
                    <option value="REVERSED" {{ $status === 'REVERSED' ? 'selected' : '' }}>Reversed</option>
                </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label small text-muted mb-1">Payment Mode</label>
                <select name="payment_method" class="form-select form-select-sm">
                    <option value="">All Modes</option>
                    <option value="CASH" {{ strtoupper($paymentMethod) === 'CASH' ? 'selected' : '' }}>Cash</option>
                    <option value="UPI_QR" {{ strtoupper($paymentMethod) === 'UPI_QR' ? 'selected' : '' }}>UPI QR</option>
                </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label small text-muted mb-1">From Date</label>
                <input type="date" name="from_date" value="{{ $fromDate }}" class="form-control form-control-sm" style="min-width: 138px;">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label small text-muted mb-1">To Date</label>
                <input type="date" name="to_date" value="{{ $toDate }}" class="form-control form-control-sm" style="min-width: 138px;">
            </div>
            <div class="col-12 col-md-4 col-xl-1 d-grid">
                <button type="submit" class="btn btn-dark btn-sm">Filter</button>
            </div>
        </form>
    </div>
</div>

<!-- Results Table -->
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 text-nowrap">
            <thead class="table-light">
                <tr>
                    <th>Collection # / Date</th>
                    <th>Customer &amp; A/C</th>
                    <th>Mode</th>
                    <th>Reference / UTR</th>
                    <th class="text-end">Amount (₹)</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($collections as $col)
                    @php
                        $isCash = strtoupper((string) $col->payment_method) === 'CASH';
                        $statusClass = match($col->status) {
                            'VERIFIED' => 'bg-success-subtle text-success border border-success-subtle',
                            'REJECTED' => 'bg-danger-subtle text-danger border border-danger-subtle',
                            'REVERSED' => 'bg-secondary-subtle text-secondary border',
                            default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                        };
                        $friendlyStatus = match($col->status) {
                            'VERIFIED' => 'Confirmed',
                            'REJECTED' => 'Rejected',
                            'REVERSED' => 'Reversed',
                            default => $isCash ? 'Awaiting Super Admin' : 'Awaiting Approval',
                        };
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('agent.pigmi.collections.show', $col) }}" class="font-monospace fw-semibold text-decoration-none">
                                {{ $col->collection_number }}
                            </a>
                            <div class="small text-muted">{{ $col->collection_date?->format('d M Y') }}</div>
                            @if($col->receipt_number)
                                <div class="small text-success font-monospace">{{ $col->receipt_number }}</div>
                            @endif
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $col->customer?->name }}</div>
                            <div class="small text-muted font-monospace">{{ $col->pigmiCustomerAccount?->pigmi_account_number }}</div>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border">{{ $isCash ? 'Cash' : 'UPI QR' }}</span>
                        </td>
                        <td class="font-monospace small">{{ $col->utr_number ?: '—' }}</td>
                        <td class="text-end fw-bold num-tabular {{ $col->isVerified() ? 'text-success' : '' }}">₹{{ number_format((float) $col->amount, 2) }}</td>
                        <td>
                            <span class="badge {{ $statusClass }}">{{ $friendlyStatus }}</span>
                            @if($col->isRejected() && $col->rejection_reason)
                                <div class="small text-danger text-wrap mt-1" style="max-width: 220px;">{{ $col->rejection_reason }}</div>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('agent.pigmi.collections.show', $col) }}" class="btn btn-outline-secondary py-0 px-2">Details</a>
                                @if(! $col->isRejected() && $col->status !== 'REVERSED')
                                    <a href="{{ route('agent.pigmi.collections.receipt', $col) }}" class="btn btn-outline-dark py-0 px-2">
                                        {{ $col->isPending() ? 'Ack' : 'Receipt' }}
                                    </a>
                                    <a href="{{ route('agent.pigmi.collections.receipt.pdf', $col) }}" class="btn btn-outline-dark py-0 px-2">PDF</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-5">
                            <i class="bi bi-receipt fs-2 d-block mb-2 opacity-50"></i>
                            No collections match your filters yet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($collections->hasPages())
        <div class="card-footer bg-white border-top">
            {{ $collections->links() }}
        </div>
    @endif
</div>
@endsection
