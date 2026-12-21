@extends('superadmin.layouts.app')

@section('page-title', 'Share Capital Reports')

@section('content')
@include('admin.reports.partials.print-styles', ['orientation' => 'landscape'])

@php
    $branchName = !empty($filters['branch_id']) ? ($branches->firstWhere('id', $filters['branch_id'])->name ?? 'Branch #'.$filters['branch_id']) : 'All Branches';
    $dateFrom = $filters['date_from'] ?? null;
    $dateTo = $filters['date_to'] ?? null;
    $periodLabel = ($dateFrom || $dateTo) ? (($dateFrom ?? 'Start').' to '.($dateTo ?? 'Now')) : 'All Dates';

    $printMeta = [
        'Payment Range' => $periodLabel,
        'Branch' => $branchName,
        'Total Shareholders' => number_format($summary['total_shareholders']),
        'Approved Share Capital' => '₹'.\App\Services\CurrencyFormatter::formatIndianNumber($summary['approved_capital'], 2),
    ];
@endphp

@include('admin.reports.partials.print-header', [
    'title' => 'Share Capital & Shareholding Report',
    'subtitle' => 'Member Equity, Share Allotments & Capital Mobilization',
    'meta' => $printMeta
])

<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Share Capital Reports</h1>
        <div class="page-breadcrumb">Reports / Shareholdings, Allotments &amp; Capital Mobilization</div>
    </div>
    <div class="d-flex gap-2 flex-wrap align-items-center report-actions">
        <a href="{{ route('admin.reports.shares.export', request()->query()) }}" class="btn btn-outline-success btn-sm">
            <i class="bi bi-file-earmark-excel me-1"></i> Export CSV
        </a>
        <button type="button" onclick="printReportAllPages(this)" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-printer me-1"></i> Print
        </button>
    </div>
</div>

@include('admin.reports._nav')

<div class="row g-3 mb-4 report-summary-cards">
    <div class="col-sm-6 col-xl-2">
        <div class="stat-card">
            <div class="stat-icon dark"><i class="bi bi-people-fill"></i></div>
            <div>
                <div class="stat-value">{{ number_format($summary['total_shareholders']) }}</div>
                <div class="stat-label">Shareholders</div>
                <div class="small text-muted">{{ $summary['agent_shareholders'] }} Agent &bull; {{ $summary['customer_shareholders'] }} Cust.</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon emerald"><i class="bi bi-pie-chart-fill"></i></div>
            <div>
                <div class="stat-value text-success">{{ number_format($summary['approved_shares']) }} Shares</div>
                <div class="stat-label">Approved Share Capital</div>
                <div class="small fw-semibold text-dark">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($summary['approved_capital'], 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon teal"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <div class="stat-value">{{ number_format($summary['pending_count']) }}</div>
                <div class="stat-label">Pending Purchases</div>
                <div class="small text-muted">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($summary['pending_amount'], 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-2">
        <div class="stat-card">
            <div class="stat-icon light"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="stat-value">{{ number_format($summary['total_transactions']) }}</div>
                <div class="stat-label">Total Transactions</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-2">
        <div class="stat-card">
            <div class="stat-icon light"><i class="bi bi-x-circle text-danger"></i></div>
            <div>
                <div class="stat-value text-danger">{{ number_format($summary['rejected_count']) }}</div>
                <div class="stat-label">Rejected</div>
            </div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-4 filter-card">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('admin.reports.shares') }}" class="d-flex gap-2 flex-wrap align-items-end">
            <div style="min-width:130px;">
                <label class="form-label text-muted small mb-1">From Date</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div style="min-width:130px;">
                <label class="form-label text-muted small mb-1">To Date</label>
                <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm">
            </div>
            @if($restrictedBranchId === null)
            <div style="min-width:155px;">
                <label class="form-label text-muted small mb-1">Branch</label>
                <select name="branch_id" class="form-select form-select-sm">
                    <option value="">All Branches</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ ($filters['branch_id'] ?? '') == $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div style="min-width:135px;">
                <label class="form-label text-muted small mb-1">Holder Type</label>
                <select name="holder_type" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="AGENT" {{ ($filters['holder_type'] ?? '') === 'AGENT' ? 'selected' : '' }}>Agent</option>
                    <option value="CUSTOMER" {{ ($filters['holder_type'] ?? '') === 'CUSTOMER' ? 'selected' : '' }}>Customer</option>
                </select>
            </div>
            <div style="min-width:140px;">
                <label class="form-label text-muted small mb-1">Payment Mode</label>
                <select name="payment_mode" class="form-select form-select-sm">
                    <option value="">All Modes</option>
                    @foreach(\App\Models\ShareTransaction::PAYMENT_MODES as $mode)
                        <option value="{{ $mode }}" {{ strtoupper((string) ($filters['payment_mode'] ?? '')) === $mode ? 'selected' : '' }}>{{ str_replace('_', ' ', $mode) }}</option>
                    @endforeach
                </select>
            </div>
            <div style="min-width:150px;">
                <label class="form-label text-muted small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="PENDING_VERIFICATION" {{ ($filters['status'] ?? '') === 'PENDING_VERIFICATION' ? 'selected' : '' }}>PENDING VERIFICATION</option>
                    <option value="VERIFIED" {{ ($filters['status'] ?? '') === 'VERIFIED' ? 'selected' : '' }}>VERIFIED</option>
                    <option value="APPROVED" {{ ($filters['status'] ?? '') === 'APPROVED' ? 'selected' : '' }}>APPROVED</option>
                    <option value="REJECTED" {{ ($filters['status'] ?? '') === 'REJECTED' ? 'selected' : '' }}>REJECTED</option>
                </select>
            </div>
            <div style="min-width:170px;" class="flex-grow-1 flex-md-grow-0">
                <label class="form-label text-muted small mb-1">Search</label>
                <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="Txn #, Cert #, Holder...">
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i> Filter</button>
                <a href="{{ route('admin.reports.shares') }}" class="btn btn-outline-dark btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Table -->
<div class="card">
    <div class="card-body p-0">
        @if($records->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Txn #</th>
                            <th>Account #</th>
                            <th>Shareholder</th>
                            <th>Branch</th>
                            <th class="text-end">Shares</th>
                            <th class="text-end">Amount (₹)</th>
                            <th>Payment</th>
                            <th>Certificate #</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($records as $tx)
                            <tr>
                                <td class="font-monospace fw-semibold">
                                    <a href="{{ route('admin.shares.transactions.show', $tx) }}" class="text-decoration-none">{{ $tx->transaction_number }}</a>
                                </td>
                                <td class="font-monospace small">
                                    @if($tx->shareAccount)
                                        <a href="{{ route('admin.shares.show', $tx->shareAccount) }}" class="text-decoration-none">{{ $tx->shareAccount->share_account_number }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $tx->holder_name }}</div>
                                    <div class="small text-muted">{{ $tx->holder_code }} &bull; {{ $tx->holder_type }}</div>
                                </td>
                                <td class="small">{{ $tx->branch?->name ?? 'Free Field' }}</td>
                                <td class="text-end fw-bold num-tabular">{{ number_format($tx->shares_count) }}</td>
                                <td class="text-end fw-bold num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($tx->amount, 2) }}</td>
                                <td class="small">{{ str_replace('_', ' ', $tx->payment_mode) }} ({{ $tx->payment_date?->format('d M Y') }})</td>
                                <td class="small font-monospace">{{ $tx->certificate_number ?? '—' }}</td>
                                <td><span class="{{ $tx->getStatusBadgeClass() }}">{{ str_replace('_', ' ', $tx->status) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($records->hasPages())
            <div class="card-footer bg-transparent py-3 d-print-none">
                {{ $records->links() }}
            </div>
            @endif
        @else
            <div class="text-center py-4 text-muted small">No share capital records found for the selected filters.</div>
        @endif
    </div>
</div>

<!-- Co-operative Official Verification & Sign-off Block (Visible only when printed) -->
@include('admin.reports.partials.print-footer')
@endsection
