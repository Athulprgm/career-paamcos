@extends('superadmin.layouts.app')

@section('page-title', 'Deposit Collection History')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Deposit Collection History</h1>
        <div class="page-breadcrumb">Pigmi Collection / All RD, FD, MIS &amp; deposit scheme submissions</div>
    </div>
    <a href="{{ route('agent.pigmi.deposits.collect') }}" class="btn btn-dark btn-sm">
        <i class="bi bi-cash-stack me-1"></i> Collect Deposit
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
                <div class="small" style="color: rgba(255,255,255,0.72);">This Month</div>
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
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('agent.pigmi.deposit-collections.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-6 col-xl-3">
                <label class="form-label small text-muted mb-1">Search</label>
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Customer, deposit #, UTR...">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small text-muted mb-1">Scheme</label>
                <select name="scheme_id" class="form-select form-select-sm">
                    <option value="">All Schemes</option>
                    @foreach($schemes as $sch)
                        <option value="{{ $sch->id }}" {{ (int) $schemeId === (int) $sch->id ? 'selected' : '' }}>{{ $sch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small text-muted mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="VERIFIED" {{ $status === 'VERIFIED' ? 'selected' : '' }}>Confirmed</option>
                    <option value="PENDING" {{ $status === 'PENDING' ? 'selected' : '' }}>Pending</option>
                    <option value="REJECTED" {{ $status === 'REJECTED' ? 'selected' : '' }}>Rejected</option>
                    <option value="REVERSED" {{ $status === 'REVERSED' ? 'selected' : '' }}>Reversed</option>
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-1">
                <label class="form-label small text-muted mb-1">Mode</label>
                <select name="payment_method" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="CASH" {{ strtoupper($paymentMethod) === 'CASH' ? 'selected' : '' }}>Cash</option>
                    <option value="UPI_QR" {{ strtoupper($paymentMethod) === 'UPI_QR' ? 'selected' : '' }}>UPI</option>
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small text-muted mb-1">From Date</label>
                <input type="date" name="from_date" value="{{ $fromDate }}" class="form-control form-control-sm" style="min-width: 138px;">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small text-muted mb-1">To Date</label>
                <input type="date" name="to_date" value="{{ $toDate }}" class="form-control form-control-sm" style="min-width: 138px;">
            </div>
            <div class="col-12 d-grid d-md-flex justify-content-md-end">
                <button type="submit" class="btn btn-dark btn-sm px-4">Filter</button>
            </div>
        </form>
    </div>
</div>

<!-- Results -->
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 text-nowrap">
            <thead class="table-light">
                <tr>
                    <th>Collection # / Date</th>
                    <th>Customer &amp; Deposit</th>
                    <th>Scheme / Type</th>
                    <th>Mode / UTR</th>
                    <th class="text-end">Amount (₹)</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($submissions as $sub)
                    @php
                        $isCash = strtoupper((string) $sub->payment_method) === 'CASH';
                        $statusClass = match($sub->status) {
                            'VERIFIED' => 'bg-success-subtle text-success border border-success-subtle',
                            'REJECTED' => 'bg-danger-subtle text-danger border border-danger-subtle',
                            'REVERSED' => 'bg-secondary-subtle text-secondary border',
                            default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                        };
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('agent.pigmi.deposit-collections.show', $sub) }}" class="font-monospace fw-semibold text-decoration-none">{{ $sub->collection_number }}</a>
                            <div class="small text-muted">{{ $sub->collection_date?->format('d M Y') }}</div>
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $sub->customer?->name }}</div>
                            <div class="small text-muted font-monospace">{{ $sub->deposit?->deposit_number }}</div>
                        </td>
                        <td class="small">
                            <div class="fw-semibold">{{ $sub->scheme?->name }}</div>
                            <div class="text-muted">{{ $sub->collection_mode }}</div>
                        </td>
                        <td class="small">
                            <span class="badge bg-light text-dark border">{{ $isCash ? 'Cash' : 'UPI QR' }}</span>
                            <div class="font-monospace text-muted">{{ $sub->utr_number ?: '—' }}</div>
                        </td>
                        <td class="text-end fw-bold num-tabular {{ $sub->isVerified() ? 'text-success' : '' }}">₹{{ number_format((float) $sub->amount, 2) }}</td>
                        <td>
                            <span class="badge {{ $statusClass }}">{{ $sub->status }}</span>
                            @if($sub->isRejected() && $sub->rejection_reason)
                                <div class="small text-danger text-wrap mt-1" style="max-width: 200px;">{{ $sub->rejection_reason }}</div>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('agent.pigmi.deposit-collections.show', $sub) }}" class="btn btn-outline-secondary py-0 px-2">Details</a>
                                @if(! $sub->isRejected() && ! $sub->isReversed())
                                    <a href="{{ route('agent.pigmi.deposit-collections.receipt', $sub) }}" class="btn btn-outline-dark py-0 px-2">{{ $sub->isPending() ? 'Ack' : 'Receipt' }}</a>
                                    <a href="{{ route('agent.pigmi.deposit-collections.receipt.pdf', $sub) }}" class="btn btn-outline-dark py-0 px-2">PDF</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-5">
                            <i class="bi bi-journal-x fs-2 d-block mb-2 opacity-50"></i>
                            No deposit scheme collections match your filters yet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($submissions->hasPages())
        <div class="card-footer bg-white border-top">
            {{ $submissions->links() }}
        </div>
    @endif
</div>
@endsection
