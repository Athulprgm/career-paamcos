@extends('superadmin.layouts.app')

@section('page-title', 'Pigmi Interest Rate Management')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Pigmi Interest Rate Management</h1>
        <div class="page-breadcrumb">Pigmi Collection / Default Rate Configuration &amp; Account-Level Interest Rates</div>
    </div>
    <span class="badge bg-dark fs-6 px-3 py-2">
        Default Rate: {{ number_format((float) $defaultInterestRate, 2) }}% p.a.
    </span>
</div>

@include('admin.pigmi._nav')

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

<div class="row g-4 mb-4">
    @if(auth()->user()?->isSuperAdmin() || auth()->user()?->hasPermission('manage-pigmi-agents') || auth()->user()?->hasPermission('manage-pigmi-qr'))
        <div class="col-lg-5">
            <form method="POST" action="{{ route('admin.pigmi.interest-rates.default') }}" class="card h-100">
                @csrf
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold">Default Pigmi Interest Rate</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="default_interest_rate" class="form-label fw-semibold">Default Annual Interest Rate (% p.a.)</label>
                        <div class="input-group">
                            <input type="number" step="0.01" min="0" max="100" id="default_interest_rate" name="default_interest_rate"
                                   value="{{ old('default_interest_rate', number_format((float) $defaultInterestRate, 2, '.', '')) }}"
                                   class="form-control" required>
                            <span class="input-group-text">% p.a.</span>
                        </div>
                        <div class="form-text">Pre-filled automatically when new Pigmi customers are registered or enrolled.</div>
                    </div>

                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="apply_to_active" value="0">
                        <input class="form-check-input" type="checkbox" name="apply_to_active" id="applyToActiveSwitch" value="1">
                        <label class="form-check-label" for="applyToActiveSwitch">
                            Also apply this rate to all currently <strong>ACTIVE</strong> Pigmi accounts
                        </label>
                    </div>
                </div>
                <div class="card-footer bg-white d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-save me-1"></i> Save Default Rate
                    </button>
                </div>
            </form>
        </div>
    @endif

    <div class="{{ (auth()->user()?->isSuperAdmin() || auth()->user()?->hasPermission('manage-pigmi-agents') || auth()->user()?->hasPermission('manage-pigmi-qr')) ? 'col-lg-7' : 'col-12' }}">
        <div class="card h-100">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">How Pigmi Interest Is Calculated</h6>
            </div>
            <div class="card-body">
                <p class="small text-muted mb-2">
                    Each Pigmi customer account can use the default interest rate or have its own custom annual interest rate (<code>% p.a.</code>).
                </p>
                <ul class="small text-muted mb-0 ps-3">
                    <li class="mb-1"><strong>Accrued Interest:</strong> Calculated on each verified credit entry in the customer's Pigmi ledger using simple daily interest: <code>Deposit Amount × (Rate / 100) × (Days Held / 365)</code>.</li>
                    <li class="mb-1"><strong>Only Verified Deposits Count:</strong> Pending and rejected collections never accrue interest.</li>
                    <li><strong>Total Value:</strong> Verified Principal + Accrued Interest to date.</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Filter Bar -->
<div class="card mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('admin.pigmi.interest-rates') }}" class="d-flex gap-2 flex-wrap align-items-end">
            <div style="min-width: 240px;" class="flex-grow-1 flex-md-grow-0">
                <label class="form-label text-muted small mb-1">Search Customer / Pigmi A/C</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="PGM#, Customer #, name, mobile...">
            </div>
            <div style="min-width: 150px;">
                <label class="form-label text-muted small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="ACTIVE" {{ request('status') === 'ACTIVE' ? 'selected' : '' }}>ACTIVE</option>
                    <option value="COMPLETED" {{ request('status') === 'COMPLETED' ? 'selected' : '' }}>COMPLETED</option>
                    <option value="INACTIVE" {{ request('status') === 'INACTIVE' ? 'selected' : '' }}>INACTIVE</option>
                </select>
            </div>
            <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i> Filter</button>
            <a href="{{ route('admin.pigmi.interest-rates') }}" class="btn btn-outline-dark btn-sm">Reset</a>
        </form>
    </div>
</div>

<!-- Account-Level Interest Rates Table -->
<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold">Customer Pigmi Account Interest Rates</h6>
        <span class="small text-muted">{{ $accounts->total() }} {{ Str::plural('account', $accounts->total()) }}</span>
    </div>
    <div class="card-body p-0">
        @if($accounts->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Pigmi A/C #</th>
                            <th>Customer</th>
                            <th>Status</th>
                            <th class="text-end">Verified Principal (₹)</th>
                            <th class="text-end">Accrued Interest (₹)</th>
                            <th class="text-end">Total Value (₹)</th>
                            <th style="min-width: 220px;">Interest Rate (% p.a.)</th>
                            <th class="text-end">Ledger</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($accounts as $acc)
                            @php
                                $accrued = $acc->calculateAccruedInterest();
                                $totalVal = $acc->getTotalWithInterest();
                            @endphp
                            <tr>
                                <td class="font-monospace fw-semibold">{{ $acc->pigmi_account_number }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $acc->customer?->name }}</div>
                                    <div class="small text-muted font-monospace">{{ $acc->customer?->customer_number }} &bull; {{ $acc->customer?->mobile }}</div>
                                </td>
                                <td>
                                    <span class="badge {{ $acc->status === 'ACTIVE' ? 'bg-success' : ($acc->status === 'COMPLETED' ? 'bg-info text-dark' : 'bg-secondary') }}">{{ $acc->status }}</span>
                                </td>
                                <td class="text-end num-tabular fw-semibold text-success">₹{{ number_format((float) $acc->total_verified_deposits, 2) }}</td>
                                <td class="text-end num-tabular text-primary fw-semibold">₹{{ number_format($accrued, 2) }}</td>
                                <td class="text-end num-tabular fw-bold">₹{{ number_format($totalVal, 2) }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.pigmi.interest-rates.customer', $acc) }}" class="d-flex gap-1 align-items-center">
                                        @csrf
                                        @method('PUT')
                                        <div class="input-group input-group-sm" style="max-width: 140px;">
                                            <input type="number" step="0.01" min="0" max="100" name="interest_rate"
                                                   value="{{ number_format((float) ($acc->interest_rate ?? 0), 2, '.', '') }}"
                                                   class="form-control text-end" required>
                                            <span class="input-group-text">%</span>
                                        </div>
                                        <button type="submit" class="btn btn-outline-primary btn-sm">Update</button>
                                    </form>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.pigmi.ledger.show', $acc) }}" class="btn btn-outline-dark btn-sm">
                                        <i class="bi bi-journal-text"></i> View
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
            <div class="p-5 text-center text-muted">No Pigmi customer accounts found.</div>
        @endif
    </div>
</div>
@endsection
