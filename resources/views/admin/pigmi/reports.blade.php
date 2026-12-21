@extends('superadmin.layouts.app')

@section('page-title', 'Pigmi Collection Reports')

@section('content')
@include('admin.reports.partials.print-styles', ['orientation' => 'landscape'])

@php
    $pigmiDateFrom = $filters['date_from'] ?? null;
    $pigmiDateTo = $filters['date_to'] ?? null;
    $pigmiPeriodLabel = ($pigmiDateFrom || $pigmiDateTo) ? (($pigmiDateFrom ?? 'Start').' to '.($pigmiDateTo ?? 'Now')) : 'All Dates';
    $pigmiPrintMeta = [
        'Date Range' => $pigmiPeriodLabel,
        'Total Records' => number_format((int) ($report['summary']['total_count'] ?? 0)),
        'Verified Total' => '₹'.number_format((float) ($report['summary']['verified_amount'] ?? 0), 2),
    ];
@endphp

<!-- Co-operative Official Print Header (Visible only when printed) -->
@include('admin.reports.partials.print-header', [
    'title' => $report['title'] ?? 'Pigmi Collection Report',
    'subtitle' => 'Pigmi Collection / Daily, Monthly, Agent-wise, Customer Ledger & UPI Reports',
    'meta' => $pigmiPrintMeta
])

<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">{{ $report['title'] }}</h1>
        <div class="page-breadcrumb">Pigmi Collection / Daily, Monthly, Agent-wise, Customer Ledger &amp; UPI Reports</div>
    </div>
    <div class="d-flex gap-2 flex-wrap d-print-none">
        <a href="{{ route('admin.pigmi.reports.export', array_merge(request()->query(), ['report_type' => $reportType, 'format' => 'excel'])) }}" class="btn btn-outline-success btn-sm">
            <i class="bi bi-file-earmark-excel me-1"></i> Export Excel
        </a>
        <a href="{{ route('admin.pigmi.reports.export', array_merge(request()->query(), ['report_type' => $reportType, 'format' => 'pdf'])) }}" class="btn btn-outline-danger btn-sm">
            <i class="bi bi-file-earmark-pdf me-1"></i> Export PDF
        </a>
        <a href="{{ route('admin.pigmi.reports.export', array_merge(request()->query(), ['report_type' => $reportType, 'format' => 'csv'])) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-filetype-csv me-1"></i> CSV
        </a>
        <button type="button" onclick="printReportAllPages(this)" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-printer me-1"></i> Print
        </button>
    </div>
</div>

@include('admin.pigmi._nav')

<!-- Report Type Tabs -->
<div class="card mb-3 border-0 shadow-sm d-print-none">
    <div class="card-body p-2">
        <div class="d-flex gap-1 overflow-x-auto">
            @php
                $tabs = [
                    'daily' => ['Daily Collection', 'bi-calendar-day'],
                    'monthly' => ['Monthly Collection', 'bi-calendar-month'],
                    'agent_wise' => ['Agent-wise Collection', 'bi-person-badge'],
                    'customer_ledger' => ['Customer-wise Ledger', 'bi-journal-text'],
                    'pending' => ['Pending Verification', 'bi-hourglass-split'],
                    'rejected' => ['Rejected Transactions', 'bi-x-octagon'],
                    'upi' => ['UPI Transactions', 'bi-qr-code'],
                    'all_transactions' => ['All Transactions', 'bi-receipt'],
                ];
            @endphp
            @foreach($tabs as $key => [$label, $icon])
                <a href="{{ route('admin.pigmi.reports', array_merge(request()->except('page'), ['report_type' => $key])) }}"
                   class="btn btn-sm text-nowrap {{ $reportType === $key ? 'btn-dark fw-semibold' : 'btn-light text-secondary' }}">
                    <i class="bi {{ $icon }} me-1"></i> {{ $label }}
                </a>
            @endforeach
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-4 d-print-none">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('admin.pigmi.reports') }}" class="d-flex gap-2 flex-wrap align-items-end">
            <input type="hidden" name="report_type" value="{{ $reportType }}">
            @if($restrictedBranchId === null)
            <div style="min-width: 150px;">
                <label class="form-label text-muted small mb-1">Branch</label>
                <select name="branch_id" class="form-select form-select-sm">
                    <option value="">All Branches</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ (string) ($filters['branch_id'] ?? '') === (string) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div style="min-width: 160px;">
                <label class="form-label text-muted small mb-1">Agent</label>
                <select name="agent_id" class="form-select form-select-sm">
                    <option value="">All Agents</option>
                    @foreach($agents as $ag)
                        <option value="{{ $ag->id }}" {{ (string) ($filters['agent_id'] ?? '') === (string) $ag->id ? 'selected' : '' }}>{{ $ag->name }}</option>
                    @endforeach
                </select>
            </div>
            <div style="min-width: 160px;">
                <label class="form-label text-muted small mb-1">Customer</label>
                <select name="customer_id" class="form-select form-select-sm">
                    <option value="">All Customers</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}" {{ (string) ($filters['customer_id'] ?? '') === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div style="min-width: 140px;">
                <label class="form-label text-muted small mb-1">Method</label>
                <select name="payment_method" class="form-select form-select-sm">
                    <option value="">All Methods</option>
                    <option value="UPI_QR" {{ strtoupper((string) ($filters['payment_method'] ?? '')) === 'UPI_QR' ? 'selected' : '' }}>UPI / Bank QR</option>
                    <option value="CASH" {{ strtoupper((string) ($filters['payment_method'] ?? '')) === 'CASH' ? 'selected' : '' }}>Cash</option>
                </select>
            </div>
            <div style="min-width: 130px;">
                <label class="form-label text-muted small mb-1">From Date</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div style="min-width: 140px;">
                <label class="form-label text-muted small mb-1">Method</label>
                <select name="payment_method" class="form-select form-select-sm">
                    <option value="">All Methods</option>
                    <option value="UPI_QR" {{ strtoupper((string) ($filters['payment_method'] ?? '')) === 'UPI_QR' ? 'selected' : '' }}>UPI / Bank QR</option>
                    <option value="CASH" {{ strtoupper((string) ($filters['payment_method'] ?? '')) === 'CASH' ? 'selected' : '' }}>Cash</option>
                </select>
            </div>
            <div style="min-width: 130px;">
                <label class="form-label text-muted small mb-1">To Date</label>
                <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div style="min-width: 180px;">
                <label class="form-label text-muted small mb-1">Search</label>
                <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="UTR / Name / #">
            </div>
            <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i> Apply</button>
            <a href="{{ route('admin.pigmi.reports', ['report_type' => $reportType]) }}" class="btn btn-outline-dark btn-sm">Reset</a>
        </form>
    </div>
</div>

<!-- Summary Strip -->
<div class="row g-3 mb-4">
    <div class="col-sm-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Total Records</div>
                <div class="stat-value num-tabular">{{ number_format((int) ($report['summary']['total_count'] ?? 0)) }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Verified Total</div>
                <div class="stat-value num-tabular text-success">₹{{ number_format((float) ($report['summary']['verified_amount'] ?? 0), 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">{{ $reportType === 'customer_ledger' ? 'Total Outstanding' : 'Pending Amount' }}</div>
                <div class="stat-value num-tabular text-warning-emphasis">₹{{ number_format((float) ($report['summary']['pending_amount'] ?? 0), 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Rejected Amount</div>
                <div class="stat-value num-tabular text-danger">₹{{ number_format((float) ($report['summary']['rejected_amount'] ?? 0), 2) }}</div>
            </div>
        </div>
    </div>
</div>

<!-- Report Table -->
<div class="card">
    <div class="card-body p-0">
        @if(! empty($report['rows']))
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            @foreach($report['headers'] as $hdr)
                                <th>{{ $hdr }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($report['rows'] as $row)
                            <tr>
                                @foreach($row as $cell)
                                    <td>{{ $cell }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($report['raw'] instanceof \Illuminate\Pagination\LengthAwarePaginator && $report['raw']->hasPages())
                <div class="p-3 border-top d-print-none">{{ $report['raw']->links() }}</div>
            @endif
        @else
            <div class="p-5 text-center text-muted">No records found for this report criteria.</div>
        @endif
    </div>
</div>

<!-- Co-operative Official Verification & Sign-off Block (Visible only when printed) -->
@include('admin.reports.partials.print-footer')
@endsection
