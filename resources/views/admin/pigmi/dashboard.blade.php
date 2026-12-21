@extends('superadmin.layouts.app')

@section('page-title', 'Pigmi Collection Dashboard')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Pigmi Collection Dashboard</h1>
        <div class="page-breadcrumb">Pigmi Collection / Daily Operations &amp; Verification Overview</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if(auth()->user()?->isSuperAdmin())
            <a href="{{ route('admin.pigmi.agents.activate-existing') }}" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-person-check me-1"></i> Activate Existing Agent
            </a>
            <a href="{{ route('admin.pigmi.agents.create-collection-agent') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-person-plus me-1"></i> New Collection Agent
            </a>
        @endif
        <a href="{{ route('admin.pigmi.verifications') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-shield-check me-1"></i> Verification Queue
            @if(($stats['pending_count'] ?? 0) > 0)
                <span class="badge bg-warning text-dark ms-1">{{ $stats['pending_count'] }}</span>
            @endif
        </a>
    </div>
</div>

@include('admin.pigmi._nav')

<!-- KPI Strip -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card h-100">
            <div class="stat-icon brand"><i class="bi bi-people-fill"></i></div>
            <div>
                <div class="stat-value num-tabular">{{ number_format($stats['total_pigmi_customers']) }}</div>
                <div class="stat-label">Total Pigmi Customers</div>
                <div class="small text-muted">{{ number_format($stats['collected_today_customers'] ?? 0) }} collected today &bull; {{ number_format($stats['missed_today_customers'] ?? 0) }} due</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card h-100">
            <div class="stat-icon"><i class="bi bi-person-badge-fill"></i></div>
            <div>
                <div class="stat-value num-tabular">{{ number_format($stats['total_collection_agents']) }}</div>
                <div class="stat-label">Collection Agents</div>
                <div class="small text-muted">Pigmi enabled</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card h-100">
            <div class="stat-icon brand"><i class="bi bi-calendar-check-fill"></i></div>
            <div>
                <div class="stat-value num-tabular text-success">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($stats['today_verified_amount'], 2) }}</div>
                <div class="stat-label">Today's Verified</div>
                <div class="small text-muted">{{ number_format($stats['today_verified_count']) }} txns &bull; Cash ₹{{ number_format($stats['today_cash_amount'] ?? 0, 0) }} / UPI ₹{{ number_format($stats['today_upi_amount'] ?? 0, 0) }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card h-100">
            <div class="stat-icon brand"><i class="bi bi-graph-up-arrow"></i></div>
            <div>
                <div class="stat-value num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($stats['monthly_verified_amount'], 2) }}</div>
                <div class="stat-label">Monthly Verified</div>
                <div class="small text-muted">Cash ₹{{ number_format($stats['monthly_cash_amount'] ?? 0, 0) }} / UPI ₹{{ number_format($stats['monthly_upi_amount'] ?? 0, 0) }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <a href="{{ route('admin.pigmi.verifications', ['status' => 'PENDING']) }}" class="text-decoration-none">
            <div class="stat-card h-100">
                <div class="stat-icon"><i class="bi bi-hourglass-split text-warning"></i></div>
                <div>
                    <div class="stat-value num-tabular text-warning-emphasis">{{ number_format($stats['pending_count']) }}</div>
                    <div class="stat-label">Pending Verification</div>
                    <div class="small text-muted num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($stats['pending_amount'], 2) }}</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <a href="{{ route('admin.pigmi.verifications', ['status' => 'REJECTED']) }}" class="text-decoration-none">
            <div class="stat-card h-100">
                <div class="stat-icon"><i class="bi bi-x-octagon text-danger"></i></div>
                <div>
                    <div class="stat-value num-tabular text-danger">{{ number_format($stats['rejected_count']) }}</div>
                    <div class="stat-label">Rejected Payments</div>
                    <div class="small text-muted num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($stats['rejected_amount'], 2) }}</div>
                </div>
            </div>
        </a>
    </div>
</div>

<div class="row g-4">
    <!-- Agent-wise Collection Table -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">Agent-wise Verified Collection</h6>
                <a href="{{ route('admin.pigmi.reports', ['report_type' => 'agent_wise']) }}" class="btn btn-outline-dark btn-sm">Full Report</a>
            </div>
            <div class="card-body p-0">
                @if($agentWiseCollections->isNotEmpty())
                    <div class="table-responsive border-0">
                        <table class="table table-hover align-middle mb-0 text-nowrap">
                            <thead>
                                <tr>
                                    <th>Agent</th>
                                    <th class="text-end">Today (₹)</th>
                                    <th class="text-end">This Month (₹)</th>
                                    <th class="text-end">Total Verified (₹)</th>
                                    <th class="text-center">Pending</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($agentWiseCollections as $row)
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $row->agent?->name ?? 'Unknown' }}</div>
                                            <div class="small text-muted font-monospace">{{ $row->agent?->agent_id }}</div>
                                        </td>
                                        <td class="text-end num-tabular">₹{{ number_format((float) $row->today_verified, 2) }}</td>
                                        <td class="text-end num-tabular">₹{{ number_format((float) $row->month_verified, 2) }}</td>
                                        <td class="text-end fw-bold num-tabular text-success">₹{{ number_format((float) $row->total_verified, 2) }}</td>
                                        <td class="text-center">
                                            @if((int) $row->pending_count > 0)
                                                <span class="badge bg-warning text-dark">{{ $row->pending_count }}</span>
                                            @else
                                                <span class="text-muted">0</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="p-4 text-center text-muted">No agent collection records yet.</div>
                @endif
            </div>
        </div>
    </div>

    <!-- Bank QR Status + Pending Queue -->
    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">Common Bank UPI QR</h6>
                <div class="d-flex gap-1">
                    <span class="badge {{ !empty($qrConfig['auto_verify_upi']) ? 'bg-info text-dark' : 'bg-warning text-dark' }}">
                        {{ !empty($qrConfig['auto_verify_upi']) ? 'Auto-Verify On' : 'Manual Verify' }}
                    </span>
                    <span class="badge {{ $qrConfig['qr_enabled'] ? 'bg-success' : 'bg-danger' }}">
                        {{ $qrConfig['qr_enabled'] ? 'QR Enabled' : 'QR Disabled' }}
                    </span>
                </div>
            </div>
            <div class="card-body d-flex align-items-center gap-3">
                @if($qrConfig['qr_image_url'])
                    <img src="{{ $qrConfig['qr_image_url'] }}" alt="Bank QR" style="width: 82px; height: 82px; object-fit: contain;" class="border rounded p-1 bg-white">
                @elseif($qrConfig['qr_svg_data_uri'])
                    <img src="{{ $qrConfig['qr_svg_data_uri'] }}" alt="UPI QR" style="width: 82px; height: 82px;" class="border rounded p-1 bg-white">
                @else
                    <div class="border rounded d-flex align-items-center justify-content-center bg-light text-muted" style="width: 82px; height: 82px;">
                        <i class="bi bi-qr-code fs-2"></i>
                    </div>
                @endif
                <div class="flex-grow-1 small">
                    <div class="fw-bold">{{ $qrConfig['bank_name'] }}</div>
                    <div class="text-muted">UPI ID: <span class="font-monospace text-dark">{{ $qrConfig['upi_id'] ?: 'Not configured' }}</span></div>
                    <div class="text-muted mt-1">Confirmed Ledger: <strong class="text-success">₹{{ number_format($stats['total_verified_ledger'], 2) }}</strong></div>
                    @if(auth()->user()?->isSuperAdmin())
                        <a href="{{ route('admin.pigmi.bank-qr') }}" class="btn btn-outline-dark btn-sm mt-2">Configure Bank QR</a>
                    @endif
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">Pending Payment Verification</h6>
                <a href="{{ route('admin.pigmi.verifications') }}" class="btn btn-outline-dark btn-sm">Review All</a>
            </div>
            <div class="card-body p-0">
                @if($recentPending->isNotEmpty())
                    <div class="list-group list-group-flush">
                        @foreach($recentPending as $item)
                            <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                <div>
                                    <div class="fw-semibold small">{{ $item->customer?->name }} <span class="text-muted font-monospace">({{ $item->collection_number }})</span></div>
                                    <div class="small text-muted">Agent: {{ $item->agent?->name }} &bull; UTR: <span class="font-monospace">{{ $item->utr_number }}</span></div>
                                </div>
                                <div class="text-end">
                                    <div class="fw-bold num-tabular">₹{{ number_format((float) $item->amount, 2) }}</div>
                                    <a href="{{ route('admin.pigmi.verifications', ['status' => 'PENDING', 'search' => $item->collection_number]) }}" class="small text-decoration-none">Verify &rarr;</a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="p-4 text-center text-muted small">All Pigmi payments are verified. No pending items.</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
