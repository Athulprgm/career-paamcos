@extends('superadmin.layouts.app')

@section('page-title', 'Pigmi Customer Ledger')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Pigmi Customer Ledger</h1>
        <div class="page-breadcrumb">Pigmi Collection / Confirmed Verified Deposits &amp; Outstanding Balances</div>
    </div>
    <a href="{{ route('admin.pigmi.reports', ['report_type' => 'customer_ledger']) }}" class="btn btn-outline-dark btn-sm">
        <i class="bi bi-download me-1"></i> Export Customer Ledger
    </a>
</div>

@include('admin.pigmi._nav')

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon brand"><i class="bi bi-wallet2"></i></div>
            <div>
                <div class="stat-value num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($totals['target'], 2) }}</div>
                <div class="stat-label">Total Committed Target</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon brand"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="stat-value num-tabular text-success">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($totals['verified'], 2) }}</div>
                <div class="stat-label">Confirmed Verified Deposits</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <div class="stat-value num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($totals['outstanding'], 2) }}</div>
                <div class="stat-label">Total Outstanding Balance</div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('admin.pigmi.ledger') }}" class="d-flex gap-2 flex-wrap align-items-end">
            <div style="min-width: 240px;">
                <label class="form-label text-muted small mb-1">Search Customer</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="PGM#, Customer #, name, mobile...">
            </div>
            <div style="min-width: 180px;">
                <label class="form-label text-muted small mb-1">Agent</label>
                <select name="agent_id" class="form-select form-select-sm">
                    <option value="">All Agents</option>
                    @foreach($agents as $ag)
                        <option value="{{ $ag->id }}" {{ (string) request('agent_id') === (string) $ag->id ? 'selected' : '' }}>{{ $ag->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i> Filter</button>
            <a href="{{ route('admin.pigmi.ledger') }}" class="btn btn-outline-dark btn-sm">Reset</a>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        @if($accounts->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Pigmi A/C #</th>
                            <th>Customer</th>
                            <th>Assigned Agent</th>
                            <th class="text-end">Verified Deposits (₹)</th>
                            <th class="text-end">Outstanding Balance (₹)</th>
                            <th>Last Collection</th>
                            <th>Status</th>
                            <th class="text-end">Statement</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($accounts as $acc)
                            <tr>
                                <td class="font-monospace fw-semibold">{{ $acc->pigmi_account_number }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $acc->customer?->name }}</div>
                                    <div class="small text-muted font-monospace">{{ $acc->customer?->customer_number }} &bull; {{ $acc->customer?->mobile }}</div>
                                </td>
                                <td>{{ $acc->assignedAgent?->name ?? 'Unassigned' }}</td>
                                <td class="text-end num-tabular fw-bold text-success">₹{{ number_format((float) $acc->total_verified_deposits, 2) }}</td>
                                <td class="text-end num-tabular fw-bold">₹{{ number_format((float) $acc->outstanding_balance, 2) }}</td>
                                <td>{{ $acc->last_collection_date?->format('d M Y') ?? '—' }}</td>
                                <td><span class="badge {{ $acc->status === 'ACTIVE' ? 'bg-success' : 'bg-secondary' }}">{{ $acc->status }}</span></td>
                                <td class="text-end">
                                    <a href="{{ route('admin.pigmi.ledger.show', $acc) }}" class="btn btn-outline-dark btn-sm">
                                        <i class="bi bi-journal-text me-1"></i> View Ledger
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($accounts->hasPages())
                <div class="p-3 border-top">{{ $accounts->links() }}</div>
            @endif
        @else
            <div class="p-5 text-center text-muted">No Pigmi customer ledger accounts found.</div>
        @endif
    </div>
</div>
@endsection
