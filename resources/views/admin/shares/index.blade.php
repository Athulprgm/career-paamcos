@extends('superadmin.layouts.app')

@section('page-title', 'Shareholders & Share Capital')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Share Management &amp; Shareholding Registry</h1>
        <div class="page-breadcrumb">Share Capital / Shareholders &amp; Balances (Face Value: ₹100.00 / Share)</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.shares.transactions') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-clock-history me-1"></i> Purchase Transactions
            @if(($summary['pending_purchases_count'] ?? 0) > 0)
                <span class="badge bg-warning text-dark ms-1">{{ $summary['pending_purchases_count'] }}</span>
            @endif
        </a>
        @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('view-reports'))
            <a href="{{ route('admin.reports.shares') }}" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-file-earmark-bar-graph me-1"></i> Share Capital Report
            </a>
        @endif
        @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('create-shares') || auth()->user()->hasPermission('manage-shares'))
            <a href="{{ route('admin.shares.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-circle me-1"></i> Purchase / Allocate Shares
            </a>
        @endif
    </div>
</div>

<!-- KPI Summary Strip -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card h-100">
            <div class="stat-icon brand"><i class="bi bi-people-fill"></i></div>
            <div>
                <div class="stat-value num-tabular">{{ number_format($summary['total_shareholders']) }}</div>
                <div class="stat-label">Total Shareholders</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card h-100">
            <div class="stat-icon"><i class="bi bi-person-vcard"></i></div>
            <div>
                <div class="stat-value num-tabular">{{ number_format($summary['agent_shareholders']) }}</div>
                <div class="stat-label">Agent Shareholders</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card h-100">
            <div class="stat-icon"><i class="bi bi-person-check"></i></div>
            <div>
                <div class="stat-value num-tabular">{{ number_format($summary['customer_shareholders']) }}</div>
                <div class="stat-label">Customer Shareholders</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card h-100">
            <div class="stat-icon brand"><i class="bi bi-pie-chart-fill"></i></div>
            <div>
                <div class="stat-value num-tabular text-success">{{ number_format($summary['total_approved_shares']) }}</div>
                <div class="stat-label">Total Approved Shares</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card h-100">
            <div class="stat-icon brand"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="stat-value num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($summary['total_share_capital'], 2) }}</div>
                <div class="stat-label">Total Share Capital</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <a href="{{ route('admin.shares.transactions', ['status' => 'PENDING_VERIFICATION']) }}" class="text-decoration-none">
            <div class="stat-card h-100">
                <div class="stat-icon"><i class="bi bi-hourglass-split text-warning"></i></div>
                <div>
                    <div class="stat-value num-tabular text-warning-emphasis">{{ number_format($summary['pending_purchases_count']) }}</div>
                    <div class="stat-label">Pending Purchases</div>
                    <div class="small text-muted num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($summary['pending_purchases_amount'], 0) }}</div>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Search & Filters -->
<div class="card mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('admin.shares.index') }}" class="d-flex gap-2 flex-wrap align-items-end">
            <div style="min-width: 220px;" class="flex-grow-1 flex-md-grow-0">
                <label class="form-label text-muted small mb-1">Search Shareholder</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Share A/C #, name, code, phone...">
            </div>
            <div style="min-width: 150px;">
                <label class="form-label text-muted small mb-1">Holder Type</label>
                <select name="holder_type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <option value="AGENT" {{ request('holder_type') === 'AGENT' ? 'selected' : '' }}>Agent</option>
                    <option value="CUSTOMER" {{ request('holder_type') === 'CUSTOMER' ? 'selected' : '' }}>Customer</option>
                </select>
            </div>
            @if($restrictedBranchId === null)
            <div style="min-width: 170px;">
                <label class="form-label text-muted small mb-1">Branch</label>
                <select name="branch_id" class="form-select form-select-sm">
                    <option value="">All Branches</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ (string) request('branch_id') === (string) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div style="min-width: 140px;">
                <label class="form-label text-muted small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="ACTIVE" {{ request('status') === 'ACTIVE' ? 'selected' : '' }}>ACTIVE</option>
                    <option value="PENDING" {{ request('status') === 'PENDING' ? 'selected' : '' }}>PENDING</option>
                    <option value="SUSPENDED" {{ request('status') === 'SUSPENDED' ? 'selected' : '' }}>SUSPENDED</option>
                </select>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i> Filter</button>
                <a href="{{ route('admin.shares.index') }}" class="btn btn-outline-dark btn-sm"><i class="bi bi-x-circle me-1"></i> Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Shareholders Table -->
<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold">Individual Shareholding Accounts</h6>
        <span class="small text-muted">{{ $accounts->total() }} {{ Str::plural('account', $accounts->total()) }}</span>
    </div>
    <div class="card-body p-0">
        @if($accounts->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Share Account #</th>
                            <th>Shareholder</th>
                            <th>Type</th>
                            <th>Branch</th>
                            <th>Certificate #(s)</th>
                            <th class="text-end">Approved Shares</th>
                            <th class="text-end">Share Capital (₹)</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($accounts as $account)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.shares.show', $account) }}" class="fw-bold font-monospace text-decoration-none">
                                        {{ $account->share_account_number }}
                                    </a>
                                    <div class="small text-muted">{{ $account->transactions_count }} {{ Str::plural('txn', $account->transactions_count) }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $account->holder_name }}</div>
                                    <div class="small text-muted font-monospace">{{ $account->holder_code }}</div>
                                </td>
                                <td>
                                    @if($account->holder_type === \App\Models\ShareAccount::HOLDER_AGENT)
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Agent</span>
                                    @else
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Customer</span>
                                    @endif
                                </td>
                                <td class="small">{{ $account->branch?->name ?? 'Free Field' }}</td>
                                <td class="small font-monospace">
                                    @php $certList = $account->certificate_numbers; @endphp
                                    @if(! empty($certList))
                                        <span class="fw-semibold text-success">{{ $certList[0] }}</span>
                                        @if(count($certList) > 1)
                                            <span class="badge bg-light text-dark border ms-1">+{{ count($certList) - 1 }}</span>
                                        @endif
                                    @else
                                        <span class="text-muted">Pending</span>
                                    @endif
                                </td>
                                <td class="text-end fw-bold num-tabular">{{ number_format($account->total_shares) }}</td>
                                <td class="text-end fw-bold num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($account->total_amount, 2) }}</td>
                                <td><span class="{{ $account->getStatusBadgeClass() }}">{{ $account->status }}</span></td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="{{ route('admin.shares.show', $account) }}" class="btn btn-outline-dark btn-sm">
                                            <i class="bi bi-eye me-1"></i> Ledger
                                        </a>
                                        @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('create-shares') || auth()->user()->hasPermission('manage-shares'))
                                            <a href="{{ route('admin.shares.create', ['share_account_id' => $account->id]) }}" class="btn btn-outline-success btn-sm" title="Buy Additional Shares">
                                                <i class="bi bi-plus-lg"></i>
                                            </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">
                {{ $accounts->links() }}
            </div>
        @else
            <div class="text-center py-5 text-muted">
                <i class="bi bi-pie-chart fs-1 d-block mb-2 opacity-50"></i>
                <div class="fw-semibold text-dark mb-1">No Shareholder Accounts Found</div>
                <p class="small mb-3">Record an initial share purchase for an active Agent (min. 5 shares / ₹500) or Customer (min. 1 share / ₹100).</p>
                @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('create-shares') || auth()->user()->hasPermission('manage-shares'))
                    <a href="{{ route('admin.shares.create') }}" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus-circle me-1"></i> Allocate Initial Shares
                    </a>
                @endif
            </div>
        @endif
    </div>
</div>
@endsection
