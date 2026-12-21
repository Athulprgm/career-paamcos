@extends('superadmin.layouts.app')

@section('page-title', 'Pigmi Collection Portal')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Pigmi Collection Portal</h1>
        <div class="page-breadcrumb d-flex flex-wrap align-items-center gap-2">
            <span>Agent: <strong>{{ $agent->name }}</strong> ({{ $agent->agent_id }})</span>
            @if($agent->isPigmiOnly())
                <span class="badge bg-dark rounded-pill">Dedicated Pigmi Collector</span>
            @else
                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Field Agent • Pigmi Enabled</span>
            @endif
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if(! $agent->isPigmiOnly())
            <a href="{{ route('agent.dashboard') }}" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Agent Dashboard
            </a>
        @endif
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addCustomerModal">
            <i class="bi bi-person-plus me-1"></i> Add Pigmi Customer
        </button>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm mb-4">
        <ul class="mb-0 ps-3 small">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@php
    $dailyLimit = $usage['daily_collection_limit'] !== null ? max(1, (float) $usage['daily_collection_limit']) : null;
    $dailyUsed = (float) ($usage['today_used_amount'] ?? 0);
    $dailyPct = $dailyLimit !== null ? min(100, round(($dailyUsed / $dailyLimit) * 100, 1)) : 0;
    $selectedPaymentMethod = old('payment_method', 'CASH');
@endphp

<!-- Hero Collection Banner -->
<div class="card border-0 shadow-sm mb-4 overflow-hidden" style="background: #10201A; color: #FFFFFF; border-radius: 20px;">
    <div class="card-body p-4">
        <div class="row align-items-center g-3">
            <div class="col-lg-7">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="text-uppercase small fw-semibold" style="letter-spacing: 0.08em; color: #B7C4BB;">Today's Verified Collection</span>
                    <span class="badge rounded-pill {{ !empty($qrConfig['qr_enabled']) ? '' : 'bg-danger' }}"
                          style="{{ !empty($qrConfig['qr_enabled']) ? 'background:#C8F44D;color:#10201A;' : '' }}">
                        {{ !empty($qrConfig['qr_enabled']) ? 'UPI QR ACTIVE' : 'QR DISABLED' }}
                    </span>
                </div>
                <div class="display-6 fw-bold num-tabular mb-2" style="color: #FFFFFF;">
                    ₹{{ number_format((float) $usage['today_verified_amount'], 2) }}
                </div>
                <div class="d-flex flex-wrap gap-2 small" style="color: #D5DFD7;">
                    <span class="px-2 py-1 rounded-pill" style="background: rgba(255,255,255,0.08);">
                        <i class="bi bi-cash-stack me-1" style="color: #C8F44D;"></i>Cash ₹{{ number_format($todayCashAmount, 2) }}
                    </span>
                    <span class="px-2 py-1 rounded-pill" style="background: rgba(255,255,255,0.08);">
                        <i class="bi bi-qr-code me-1" style="color: #C8F44D;"></i>UPI ₹{{ number_format($todayUpiAmount, 2) }}
                    </span>
                    <span class="px-2 py-1 rounded-pill" style="background: rgba(255,255,255,0.08);">
                        <i class="bi bi-receipt me-1" style="color: #C8F44D;"></i>{{ $usage['today_used_count'] }} txns today
                    </span>
                    <span class="px-2 py-1 rounded-pill" style="background: rgba(255,255,255,0.08);">
                        <i class="bi bi-shield-check me-1" style="color: #C8F44D;"></i>{{ $usage['per_transaction_limit'] !== null ? 'Max ₹'.number_format((float) $usage['per_transaction_limit'], 0).'/txn' : 'No per-txn limit' }}
                    </span>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="p-3 rounded-4" style="background: rgba(255,255,255,0.07); border: 1px solid rgba(255,255,255,0.12);">
                    <div class="d-flex justify-content-between small mb-1">
                        <span style="color: #B7C4BB;">Daily Collection Limit</span>
                        <span class="fw-semibold" style="color: #C8F44D;">{{ $dailyLimit !== null ? $dailyPct.'% used' : 'Unlimited' }}</span>
                    </div>
                    <div class="progress mb-2" style="height: 8px; background: rgba(255,255,255,0.14); border-radius: 999px;">
                        <div class="progress-bar" role="progressbar" style="width: {{ $dailyPct }}%; background: #C8F44D; border-radius: 999px;"></div>
                    </div>
                    <div class="d-flex justify-content-between small" style="color: #D5DFD7;">
                        <span>Remaining: <strong>{{ $usage['remaining_daily_amount'] !== null ? '₹'.number_format((float) $usage['remaining_daily_amount'], 2) : 'Unlimited' }}</strong></span>
                        <span>{{ $usage['remaining_daily_transactions'] !== null ? $usage['remaining_daily_transactions'].' txns left' : 'Unlimited txns' }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- KPI Strip -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card h-100">
            <div class="stat-icon brand"><i class="bi bi-calendar-check-fill"></i></div>
            <div>
                <div class="stat-value num-tabular text-success">₹{{ number_format((float) $usage['today_verified_amount'], 2) }}</div>
                <div class="stat-label">Today's Verified</div>
                <div class="small text-muted">{{ $usage['today_used_count'] }} txns today</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card h-100">
            <div class="stat-icon brand"><i class="bi bi-graph-up-arrow"></i></div>
            <div>
                <div class="stat-value num-tabular">₹{{ number_format((float) $usage['month_verified_amount'], 2) }}</div>
                <div class="stat-label">This Month</div>
                <div class="small text-muted">Limit: ₹{{ number_format((float) $usage['monthly_collection_limit'], 0) }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card h-100">
            <div class="stat-icon"><i class="bi bi-speedometer2 text-primary"></i></div>
            <div>
                <div class="stat-value num-tabular text-primary">₹{{ number_format((float) $usage['remaining_daily_amount'], 2) }}</div>
                <div class="stat-label">Remaining Daily Limit</div>
                <div class="small text-muted">Per Txn Max: ₹{{ number_format((float) $usage['per_transaction_limit'], 0) }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card h-100">
            <div class="stat-icon brand"><i class="bi bi-people-fill"></i></div>
            <div>
                <div class="stat-value num-tabular">{{ $allAssignedCustomers->count() }}</div>
                <div class="stat-label">Assigned Customers</div>
                <div class="small text-muted">Txns left today: {{ $usage['remaining_daily_transactions'] }}</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Record Collection Form -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm" id="collectFormCard">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-qr-code-scan me-2 text-success"></i>Record Daily Collection</h6>
                <span class="badge bg-light text-dark border">Cash &amp; UPI QR</span>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('agent.pigmi.collections.store') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Select Customer</label>
                        <select name="pigmi_customer_account_id" id="pigmiCustomerSelect" class="form-select" required>
                            <option value="">-- Choose Pigmi Customer --</option>
                            @foreach($allAssignedCustomers as $acc)
                                @php
                                    $pendingAmt = (float) ($pendingByAccount[$acc->id] ?? 0);
                                    $availableBal = max(0, round((float) $acc->outstanding_balance - $pendingAmt, 2));
                                @endphp
                                <option value="{{ $acc->id }}"
                                    data-daily="{{ (float) ($acc->daily_expected_amount ?? 0) }}"
                                    data-target="{{ (float) $acc->target_amount }}"
                                    data-outstanding="{{ (float) $acc->outstanding_balance }}"
                                    data-available="{{ $availableBal }}"
                                    data-email="{{ $acc->customer?->email }}"
                                    {{ (string) old('pigmi_customer_account_id') === (string) $acc->id ? 'selected' : '' }}>
                                    {{ $acc->customer?->name }} ({{ $acc->pigmi_account_number }})
                                    @if($acc->daily_expected_amount) - Daily ₹{{ number_format((float) $acc->daily_expected_amount, 0) }} @endif
                                </option>
                            @endforeach
                        </select>
                        <div id="selectedCustomerMeta" class="small text-muted mt-1" style="display: none;"></div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold small">Amount (₹)</label>
                        <input type="number" step="0.01" min="1" name="amount" id="pigmiAmountInput" value="{{ old('amount') }}" class="form-control" required placeholder="e.g. 100">
                        <div id="amountStatusBadge" class="small mt-1" style="display: none;"></div>
                    </div>

                    <div class="d-flex flex-wrap gap-1 mb-3">
                        <button type="button" class="btn btn-outline-dark btn-sm py-0 px-2 d-none" id="quickDailyBtn">Daily</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 quick-add-chip" data-add="100">+₹100</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 quick-add-chip" data-add="500">+₹500</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 quick-add-chip" data-add="1000">+₹1,000</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 quick-add-chip" data-add="2000">+₹2,000</button>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Payment Mode</label>
                        <select name="payment_method" id="pigmiPaymentMethod" class="form-select" required>
                            <option value="CASH" {{ $selectedPaymentMethod === 'CASH' ? 'selected' : '' }}>Cash</option>
                            <option value="UPI_QR" {{ $selectedPaymentMethod !== 'CASH' ? 'selected' : '' }}>UPI / Bank QR</option>
                        </select>
                    </div>

                    <div class="mb-3 p-3 rounded-3 bg-light border" id="utrFieldGroup" style="{{ $selectedPaymentMethod === 'CASH' ? 'display: none;' : '' }}">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-semibold small mb-0">UPI Transaction Reference / UTR</label>
                            <button type="button" class="btn btn-outline-dark btn-sm py-0 px-2" id="loadDynamicQrBtn">
                                <i class="bi bi-qr-code me-1"></i>Generate Amount QR
                            </button>
                        </div>
                        <input type="text" name="utr_number" value="{{ old('utr_number') }}" class="form-control mb-2" placeholder="Enter UTR / UPI Ref No.">
                        @if(!empty($qrConfig['upi_id']))
                            <div class="small text-muted">Society UPI ID: <strong>{{ $qrConfig['upi_id'] }}</strong> ({{ $qrConfig['bank_name'] }})</div>
                        @endif
                        <div id="agentDynamicQrPreview" class="mt-2 text-center">
                            @if(!empty($qrConfig['qr_image_url']))
                                <img src="{{ $qrConfig['qr_image_url'] }}" alt="Bank UPI QR" class="img-fluid rounded border bg-white p-1" style="max-height: 160px;">
                            @elseif(!empty($qrConfig['qr_svg_data_uri']))
                                <img src="{{ $qrConfig['qr_svg_data_uri'] }}" alt="UPI QR" class="img-fluid rounded border bg-white p-1" style="max-height: 160px;">
                            @endif
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Payment Screenshot / Proof (Optional)</label>
                        <input type="file" name="screenshot" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Customer Email for Receipt (Optional)</label>
                        <input type="email" name="customer_email" id="pigmiCustomerEmailInput" value="{{ old('customer_email') }}" class="form-control form-control-sm" placeholder="customer@example.com">
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" value="1" id="allowAdvanceCheck" name="allow_advance" {{ old('allow_advance') ? 'checked' : '' }}>
                        <label class="form-check-label small" for="allowAdvanceCheck">
                            Allow advance collection beyond target balance
                        </label>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Remarks (Optional)</label>
                        <input type="text" name="remarks" value="{{ old('remarks') }}" class="form-control" placeholder="Collection notes">
                    </div>
                    <button type="submit" class="btn btn-dark w-100 py-2 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i> Submit Collection
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Customers & Collection History -->
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h6 class="mb-0 fw-bold">Assigned Pigmi Customers ({{ $customers->count() }})</h6>
                    <div class="btn-group btn-group-sm">
                        <a href="{{ route('agent.pigmi.dashboard', ['search' => request('search')]) }}"
                           class="btn {{ $filter === '' ? 'btn-dark' : 'btn-outline-secondary' }}">All</a>
                        <a href="{{ route('agent.pigmi.dashboard', ['filter' => 'missed_today', 'search' => request('search')]) }}"
                           class="btn {{ $filter === 'missed_today' ? 'btn-dark' : 'btn-outline-secondary' }}">Due Today</a>
                        <a href="{{ route('agent.pigmi.dashboard', ['filter' => 'collected_today', 'search' => request('search')]) }}"
                           class="btn {{ $filter === 'collected_today' ? 'btn-dark' : 'btn-outline-secondary' }}">Collected Today</a>
                        <a href="{{ route('agent.pigmi.dashboard', ['filter' => 'completed', 'search' => request('search')]) }}"
                           class="btn {{ $filter === 'completed' ? 'btn-dark' : 'btn-outline-secondary' }}">Completed</a>
                    </div>
                </div>
                <form method="GET" action="{{ route('agent.pigmi.dashboard') }}" class="d-flex gap-2">
                    @if($filter !== '')
                        <input type="hidden" name="filter" value="{{ $filter }}">
                    @endif
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search customer name, mobile, or Pigmi A/C...">
                        @if(request()->filled('search'))
                            <a href="{{ route('agent.pigmi.dashboard', $filter !== '' ? ['filter' => $filter] : []) }}" class="btn btn-outline-secondary">Clear</a>
                        @endif
                    </div>
                    <button type="submit" class="btn btn-outline-dark btn-sm text-nowrap">Search</button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Customer</th>
                            <th>Pigmi A/C</th>
                            <th class="text-end">Daily</th>
                            <th class="text-end">Verified</th>
                            <th>Today</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($customers as $acc)
                            @php $todayAmt = (float) ($todayCollectedByAccount[$acc->id] ?? 0); @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('agent.pigmi.customers.show', $acc) }}" class="fw-semibold text-decoration-none text-dark">
                                        {{ $acc->customer?->name }}
                                    </a>
                                    <div class="small text-muted">{{ $acc->customer?->mobile }}</div>
                                </td>
                                <td class="small font-monospace">{{ $acc->pigmi_account_number }}</td>
                                <td class="text-end num-tabular">₹{{ number_format((float) ($acc->daily_expected_amount ?? 0), 0) }}</td>
                                <td class="text-end num-tabular fw-semibold">₹{{ number_format((float) $acc->total_verified_deposits, 2) }}</td>
                                <td>
                                    @if($todayAmt > 0)
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">₹{{ number_format($todayAmt, 0) }}</span>
                                    @else
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Due</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('agent.pigmi.customers.show', $acc) }}" class="btn btn-outline-secondary btn-sm py-0 px-2">Ledger</a>
                                    <button type="button"
                                            class="btn btn-dark btn-sm py-0 px-2 quick-collect-btn"
                                            data-account-id="{{ $acc->id }}"
                                            data-daily="{{ (float) ($acc->daily_expected_amount ?? 100) }}">
                                        Collect
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No Pigmi customers found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <h6 class="mb-0 fw-bold">Collection History</h6>
                    <span class="small text-muted">Latest 25 entries</span>
                </div>
                <form method="GET" action="{{ route('agent.pigmi.dashboard') }}" class="d-flex flex-wrap gap-2">
                    @if($filter !== '') <input type="hidden" name="filter" value="{{ $filter }}"> @endif
                    @if(request()->filled('search')) <input type="hidden" name="search" value="{{ request('search') }}"> @endif
                    <select name="history_status" class="form-select form-select-sm" style="width: auto;">
                        <option value="">All Status</option>
                        <option value="VERIFIED" {{ $historyStatus === 'VERIFIED' ? 'selected' : '' }}>Verified</option>
                        <option value="PENDING" {{ $historyStatus === 'PENDING' ? 'selected' : '' }}>Pending</option>
                        <option value="REJECTED" {{ $historyStatus === 'REJECTED' ? 'selected' : '' }}>Rejected</option>
                    </select>
                    <select name="history_method" class="form-select form-select-sm" style="width: auto;">
                        <option value="">All Modes</option>
                        <option value="CASH" {{ strtoupper($historyMethod) === 'CASH' ? 'selected' : '' }}>Cash</option>
                        <option value="UPI_QR" {{ strtoupper($historyMethod) === 'UPI_QR' ? 'selected' : '' }}>UPI QR</option>
                    </select>
                    <input type="text" name="history_search" value="{{ $historySearch }}" class="form-control form-control-sm" style="max-width: 190px;" placeholder="Ref / Collection # / Name">
                    <button type="submit" class="btn btn-dark btn-sm">Filter</button>
                    @if($historyStatus !== '' || $historyMethod !== '' || $historySearch !== '')
                        <a href="{{ route('agent.pigmi.dashboard') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                    @endif
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Collection #</th>
                            <th>Customer</th>
                            <th>Mode</th>
                            <th class="text-end">Amount</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentCollections as $col)
                            @php
                                $statusClass = match($col->status) {
                                    'VERIFIED' => 'bg-success-subtle text-success border border-success-subtle',
                                    'REJECTED' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                    default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <div class="small fw-semibold font-monospace">{{ $col->collection_number }}</div>
                                    <div class="small text-muted">{{ $col->collection_date?->format('d M Y') }}</div>
                                </td>
                                <td class="small">
                                    <div>{{ $col->customer?->name }}</div>
                                    <div class="text-muted font-monospace">{{ $col->utr_number }}</div>
                                </td>
                                <td class="small"><span class="badge bg-light text-dark border">{{ $col->payment_method === 'CASH' ? 'Cash' : 'UPI QR' }}</span></td>
                                <td class="text-end fw-semibold num-tabular">₹{{ number_format((float) $col->amount, 2) }}</td>
                                <td><span class="badge {{ $statusClass }}">{{ $col->status }}</span></td>
                                <td class="text-end text-nowrap">
                                    @if($col->isVerified())
                                        <a href="{{ route('agent.pigmi.collections.receipt', $col) }}" target="_blank" class="btn btn-outline-dark btn-sm py-0 px-2">Receipt</a>
                                        <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" data-bs-toggle="modal" data-bs-target="#agentEmailModal{{ $col->id }}">Email</button>
                                    @endif
                                </td>
                            </tr>

                            @if($col->isVerified())
                            <div class="modal fade" id="agentEmailModal{{ $col->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog">
                                    <form method="POST" action="{{ route('agent.pigmi.collections.send-email', $col) }}" class="modal-content">
                                        @csrf
                                        <div class="modal-header">
                                            <h5 class="modal-title fw-bold">Send Receipt Invoice — {{ $col->collection_number }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <label class="form-label small fw-semibold">Customer Email Address *</label>
                                            <input type="email" name="email" value="{{ $col->customer?->email }}" class="form-control" required placeholder="customer@example.com">
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-primary btn-sm">Send Invoice</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            @endif
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No collections recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Customer Modal -->
<div class="modal fade" id="addCustomerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('agent.pigmi.customers.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Register Pigmi Customer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Full Name *</label>
                    <input type="text" name="name" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Mobile *</label>
                    <input type="text" name="mobile" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Suggested Daily Amount (₹) (Optional)</label>
                    <input type="number" step="0.01" min="0" name="daily_expected_amount" class="form-control" value="" placeholder="Varies daily (optional)">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Target Amount (₹) (Optional)</label>
                    <input type="number" step="0.01" min="0" name="target_amount" class="form-control" placeholder="Leave blank for open-ended daily Pigmi">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Interest Rate (% p.a.) (Optional)</label>
                    <input type="number" step="0.01" min="0" max="100" name="interest_rate" value="{{ number_format((float) ($defaultInterestRate ?? 0), 2, '.', '') }}" class="form-control" placeholder="0.00">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Email (Optional)</label>
                    <input type="email" name="email" class="form-control">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Address (Optional)</label>
                    <input type="text" name="address" class="form-control">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">PIN Code (Optional)</label>
                    <input type="text" name="pin_code" class="form-control">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Register Customer</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const customerSelect = document.getElementById('pigmiCustomerSelect');
    const amountInput = document.getElementById('pigmiAmountInput');
    const emailInput = document.getElementById('pigmiCustomerEmailInput');
    const metaBox = document.getElementById('selectedCustomerMeta');
    const statusBadge = document.getElementById('amountStatusBadge');
    const quickDailyBtn = document.getElementById('quickDailyBtn');
    const paymentSelect = document.getElementById('pigmiPaymentMethod');
    const utrGroup = document.getElementById('utrFieldGroup');
    const qrPreviewBox = document.getElementById('agentDynamicQrPreview');

    function updateAmountStatus() {
        if (!customerSelect || !amountInput || !statusBadge) return;
        const opt = customerSelect.options[customerSelect.selectedIndex];
        const amt = parseFloat(amountInput.value || '0');
        const daily = parseFloat(opt?.dataset.daily || '0');
        if (!opt || !opt.value || !(amt > 0) || !(daily > 0)) {
            statusBadge.style.display = 'none';
            return;
        }
        statusBadge.style.display = 'block';
        if (amt < daily) {
            statusBadge.className = 'small mt-1 text-warning-emphasis fw-semibold';
            statusBadge.textContent = `Partial Collection (Daily Expected: ₹${daily.toFixed(0)})`;
        } else if (amt > daily) {
            statusBadge.className = 'small mt-1 text-primary fw-semibold';
            statusBadge.textContent = `Advance Collection (+₹${(amt - daily).toFixed(0)} above daily)`;
        } else {
            statusBadge.className = 'small mt-1 text-success fw-semibold';
            statusBadge.textContent = 'Exact Daily Expected Amount';
        }
    }

    function syncCustomerSelection(overwriteAmount) {
        if (!customerSelect) return;
        const opt = customerSelect.options[customerSelect.selectedIndex];
        if (!opt || !opt.value) {
            if (metaBox) metaBox.style.display = 'none';
            if (quickDailyBtn) quickDailyBtn.classList.add('d-none');
            updateAmountStatus();
            return;
        }

        const daily = parseFloat(opt.dataset.daily || '0');
        const target = parseFloat(opt.dataset.target || '0');
        const outstanding = parseFloat(opt.dataset.outstanding || '0');
        const available = parseFloat(opt.dataset.available || '0');
        const email = opt.dataset.email || '';

        if (metaBox) {
            metaBox.style.display = 'block';
            metaBox.textContent = target > 0
                ? `Outstanding: ₹${outstanding.toFixed(2)} • Max Collectable: ₹${available.toFixed(2)}`
                : 'Open-ended Daily Pigmi Account';
        }
        if (quickDailyBtn) {
            if (daily > 0) {
                quickDailyBtn.textContent = `Daily ₹${daily.toFixed(0)}`;
                quickDailyBtn.dataset.daily = daily.toString();
                quickDailyBtn.classList.remove('d-none');
            } else {
                quickDailyBtn.classList.add('d-none');
            }
        }
        if (overwriteAmount && daily > 0 && amountInput) {
            amountInput.value = daily.toFixed(0);
        }
        if (emailInput && !emailInput.value && email) {
            emailInput.value = email;
        }
        updateAmountStatus();
    }

    customerSelect?.addEventListener('change', function () {
        syncCustomerSelection(true);
    });

    amountInput?.addEventListener('input', updateAmountStatus);

    quickDailyBtn?.addEventListener('click', function () {
        if (amountInput && this.dataset.daily) {
            amountInput.value = parseFloat(this.dataset.daily).toFixed(0);
            updateAmountStatus();
        }
    });

    document.querySelectorAll('.quick-add-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            const add = parseFloat(this.dataset.add || '0');
            const cur = parseFloat(amountInput?.value || '0') || 0;
            if (amountInput) {
                amountInput.value = (cur + add).toFixed(0);
                updateAmountStatus();
            }
        });
    });

    paymentSelect?.addEventListener('change', function () {
        if (utrGroup) {
            utrGroup.style.display = this.value === 'UPI_QR' ? 'block' : 'none';
        }
    });

    document.getElementById('loadDynamicQrBtn')?.addEventListener('click', async function () {
        const amt = parseFloat(amountInput?.value || '100') || 100;
        const res = await fetch(`{{ route('agent.pigmi.bank-qr.preview') }}?amount=${encodeURIComponent(amt)}`);
        if (!res.ok) return;
        const data = await res.json();
        if (qrPreviewBox && data.qr_svg) {
            qrPreviewBox.innerHTML = `<div class="d-inline-block bg-white p-2 rounded border">${data.qr_svg}</div><div class="small text-success fw-semibold mt-1">Amount Prefilled: ₹${amt.toFixed(2)}</div>`;
        }
    });

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.quick-collect-btn');
        if (!btn) {
            return;
        }
        if (customerSelect) {
            customerSelect.value = btn.dataset.accountId || '';
            syncCustomerSelection(true);
        }
        document.getElementById('collectFormCard')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    syncCustomerSelection(false);
})();
</script>
@endsection
