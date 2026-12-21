@extends('superadmin.layouts.app')

@section('page-title', 'Pigmi Customer Management')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Pigmi Customer Management</h1>
        <div class="page-breadcrumb">Pigmi Collection / Separate Pigmi Customers &amp; Collection Agent Assignment</div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addPigmiCustomerModal">
            <i class="bi bi-person-plus-fill me-1"></i> Add Pigmi Customer
        </button>
        <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#enrollCustomerModal">
            <i class="bi bi-people me-1"></i> Enroll Existing Customer
        </button>
    </div>
</div>

@include('admin.pigmi._nav')

<!-- Separate Collection Type Tabs: Daily Collection vs Deposits Collection -->
<ul class="nav nav-pills gap-2 mb-3">
    <li class="nav-item">
        <a href="{{ route('admin.pigmi.customers', ['tab' => 'daily']) }}"
           class="nav-link {{ $activeTab === 'daily' ? 'active bg-dark text-white fw-semibold' : 'bg-white text-dark border' }}">
            <i class="bi bi-calendar2-check me-1"></i> Daily Collection (Pigmi)
            <span class="badge {{ $activeTab === 'daily' ? 'bg-light text-dark' : 'bg-dark text-white' }} ms-1">{{ $dailyCount }}</span>
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('admin.pigmi.customers', ['tab' => 'deposits']) }}"
           class="nav-link {{ $activeTab === 'deposits' ? 'active bg-dark text-white fw-semibold' : 'bg-white text-dark border' }}">
            <i class="bi bi-layers me-1"></i> Deposits Collection (Schemes)
            <span class="badge {{ $activeTab === 'deposits' ? 'bg-light text-dark' : 'bg-dark text-white' }} ms-1">{{ $depositsCount }}</span>
        </a>
    </li>
</ul>

@if($activeTab === 'daily')
<!-- Daily Collection Filter Bar -->
<div class="card mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('admin.pigmi.customers') }}" class="d-flex gap-2 flex-wrap align-items-end">
            <input type="hidden" name="tab" value="daily">
            <div style="min-width: 220px;" class="flex-grow-1 flex-md-grow-0">
                <label class="form-label text-muted small mb-1">Search Customer / Pigmi A/C</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="PGM#, Customer #, name, mobile...">
            </div>
            <div style="min-width: 180px;">
                <label class="form-label text-muted small mb-1">Assigned Agent</label>
                <select name="agent_id" class="form-select form-select-sm">
                    <option value="">All Agents</option>
                    @foreach($pigmiAgents as $ag)
                        <option value="{{ $ag->id }}" {{ (string) request('agent_id') === (string) $ag->id ? 'selected' : '' }}>{{ $ag->name }} ({{ $ag->agent_id }})</option>
                    @endforeach
                </select>
            </div>
            <div style="min-width: 140px;">
                <label class="form-label text-muted small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="ACTIVE" {{ request('status') === 'ACTIVE' ? 'selected' : '' }}>ACTIVE</option>
                    <option value="COMPLETED" {{ request('status') === 'COMPLETED' ? 'selected' : '' }}>COMPLETED</option>
                    <option value="INACTIVE" {{ request('status') === 'INACTIVE' ? 'selected' : '' }}>INACTIVE</option>
                </select>
            </div>
            <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i> Filter</button>
            <a href="{{ route('admin.pigmi.customers', ['tab' => 'daily']) }}" class="btn btn-outline-dark btn-sm">Reset</a>
        </form>
    </div>
</div>

<!-- Daily Collection Customer Table -->
<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <div>
            <h6 class="mb-0 fw-bold">Daily Collection Customers (Pigmi)</h6>
            <div class="small text-muted">Daily recurring Pigmi accounts &amp; agent assignments</div>
        </div>
        <span class="small text-muted">{{ $accounts->total() }} {{ Str::plural('customer', $accounts->total()) }}</span>
    </div>
    <div class="card-body p-0">
        @if($accounts->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Pigmi A/C #</th>
                            <th>Customer</th>
                            <th>Assigned Agent</th>
                            <th class="text-end">Daily (₹)</th>
                            <th class="text-end">Interest Rate</th>
                            <th class="text-end">Target (₹)</th>
                            <th class="text-end">Verified Daily (₹)</th>
                            <th class="text-end">Outstanding (₹)</th>
                            <th>Last Collection</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($accounts as $acc)
                            @php
                                $pendingInfo = $pendingByAccount->get($acc->id);
                                $pendingSum = (float) ($pendingInfo?->pending_sum ?? 0);
                            @endphp
                            <tr>
                                <td class="font-monospace fw-semibold">
                                    <a href="{{ route('admin.pigmi.customers.show', ['customer' => $acc->customer_id, 'tab' => 'daily']) }}" class="text-decoration-none">
                                        {{ $acc->pigmi_account_number }}
                                    </a>
                                </td>
                                <td>
                                    <a href="{{ route('admin.pigmi.customers.show', ['customer' => $acc->customer_id, 'tab' => 'daily']) }}" class="fw-semibold text-dark text-decoration-none">
                                        {{ $acc->customer?->name }}
                                    </a>
                                    <div class="small text-muted font-monospace">{{ $acc->customer?->customer_number }} &bull; {{ $acc->customer?->mobile }}</div>
                                </td>
                                <td>
                                    @if($acc->assignedAgent)
                                        <div class="fw-medium">{{ $acc->assignedAgent->name }}</div>
                                        <div class="small text-muted font-monospace">{{ $acc->assignedAgent->agent_id }}</div>
                                    @else
                                        <span class="badge bg-secondary">Unassigned</span>
                                    @endif
                                </td>
                                <td class="text-end num-tabular">{{ $acc->daily_expected_amount ? '₹'.number_format((float) $acc->daily_expected_amount, 0) : '—' }}</td>
                                <td class="text-end num-tabular">
                                    <span class="badge bg-light text-dark border">{{ number_format((float) ($acc->interest_rate ?? 0), 2) }}% p.a.</span>
                                    @php $accAccrued = $acc->calculateAccruedInterest(); @endphp
                                    @if($accAccrued > 0)
                                        <div class="small text-primary">+₹{{ number_format($accAccrued, 2) }} int.</div>
                                    @endif
                                </td>
                                <td class="text-end num-tabular">
                                    @if((float) $acc->target_amount > 0)
                                        ₹{{ number_format((float) $acc->target_amount, 2) }}
                                    @else
                                        <span class="badge bg-light text-dark border">Open Daily</span>
                                    @endif
                                </td>
                                <td class="text-end num-tabular text-success fw-semibold">
                                    ₹{{ number_format((float) $acc->total_verified_deposits, 2) }}
                                    @if($pendingSum > 0)
                                        <div class="small text-warning-emphasis">+₹{{ number_format($pendingSum, 2) }} pending</div>
                                    @endif
                                </td>
                                <td class="text-end num-tabular fw-bold">
                                    {{ (float) $acc->target_amount > 0 ? '₹'.number_format((float) $acc->outstanding_balance, 2) : 'Open-ended' }}
                                </td>
                                <td class="small">{{ $acc->last_collection_date?->format('d M Y') ?? '—' }}</td>
                                <td>
                                    <span class="badge {{ $acc->status === 'ACTIVE' ? 'bg-success' : ($acc->status === 'COMPLETED' ? 'bg-info text-dark' : 'bg-secondary') }}">{{ $acc->status }}</span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.pigmi.customers.show', ['customer' => $acc->customer_id, 'tab' => 'daily']) }}" class="btn btn-dark btn-sm">
                                        <i class="bi bi-eye"></i> Details
                                    </a>
                                    <a href="{{ route('admin.pigmi.ledger.show', $acc) }}" class="btn btn-outline-dark btn-sm">
                                        <i class="bi bi-journal-text"></i> Ledger
                                    </a>
                                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editCustomerModal{{ $acc->id }}">
                                        <i class="bi bi-pencil"></i> Edit
                                    </button>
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
            <div class="p-5 text-center text-muted">
                No Daily Collection (Pigmi) customers found. Click <strong>Add Pigmi Customer</strong> to register a new Pigmi customer.
            </div>
        @endif
    </div>
</div>
@else
<!-- Deposits Collection Filter Bar -->
<div class="card mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('admin.pigmi.customers') }}" class="d-flex gap-2 flex-wrap align-items-end">
            <input type="hidden" name="tab" value="deposits">
            <div style="min-width: 220px;" class="flex-grow-1 flex-md-grow-0">
                <label class="form-label text-muted small mb-1">Search Customer / Deposit #</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="DEP#, Customer #, name, mobile...">
            </div>
            <div style="min-width: 180px;">
                <label class="form-label text-muted small mb-1">Deposit Scheme</label>
                <select name="scheme_id" class="form-select form-select-sm">
                    <option value="">All Schemes</option>
                    @foreach($depositSchemes as $scheme)
                        <option value="{{ $scheme->id }}" {{ (string) request('scheme_id') === (string) $scheme->id ? 'selected' : '' }}>{{ $scheme->name }}</option>
                    @endforeach
                </select>
            </div>
            <div style="min-width: 180px;">
                <label class="form-label text-muted small mb-1">Collection Agent</label>
                <select name="agent_id" class="form-select form-select-sm">
                    <option value="">All Agents</option>
                    @foreach($pigmiAgents as $ag)
                        <option value="{{ $ag->id }}" {{ (string) request('agent_id') === (string) $ag->id ? 'selected' : '' }}>{{ $ag->name }} ({{ $ag->agent_id }})</option>
                    @endforeach
                </select>
            </div>
            <div style="min-width: 140px;">
                <label class="form-label text-muted small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="ACTIVE" {{ request('status') === 'ACTIVE' ? 'selected' : '' }}>ACTIVE</option>
                    <option value="MATURED" {{ request('status') === 'MATURED' ? 'selected' : '' }}>MATURED</option>
                    <option value="CLOSED" {{ request('status') === 'CLOSED' ? 'selected' : '' }}>CLOSED</option>
                    <option value="APPROVED" {{ request('status') === 'APPROVED' ? 'selected' : '' }}>APPROVED</option>
                </select>
            </div>
            <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i> Filter</button>
            <a href="{{ route('admin.pigmi.customers', ['tab' => 'deposits']) }}" class="btn btn-outline-dark btn-sm">Reset</a>
        </form>
    </div>
</div>

<!-- Deposits Collection Table -->
<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <div>
            <h6 class="mb-0 fw-bold">Deposits Collection Accounts (Scheme Deposits)</h6>
            <div class="small text-muted">FD / RD / DDS / Scheme deposit accounts &amp; installment collections</div>
        </div>
        <span class="small text-muted">{{ $depositAccounts->total() }} {{ Str::plural('account', $depositAccounts->total()) }}</span>
    </div>
    <div class="card-body p-0">
        @if($depositAccounts->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Deposit #</th>
                            <th>Customer</th>
                            <th>Scheme &amp; Frequency</th>
                            <th>Collection Agent</th>
                            <th class="text-end">Deposit / Installment (₹)</th>
                            <th class="text-end">Collected (₹)</th>
                            <th class="text-end">Balance Amount (₹)</th>
                            <th class="text-end">Maturity (₹)</th>
                            <th>Last Collection</th>
                            <th>Next Collection</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($depositAccounts as $dep)
                            @php
                                $subStat = $depositSubmissionStats->get($dep->id);
                                $paidStat = $depositPaidStats->get($dep->id);
                                $depSummary = $depositSummaries->get($dep->id, []);
                                $paidAmount = (float) ($paidStat?->paid_sum ?? 0);
                                $pendingSub = (float) ($subStat?->pending_sum ?? 0);
                                $balanceAmount = (float) ($depSummary['outstanding_balance'] ?? max(0, (float) $dep->amount - $paidAmount));
                                $lastDate = $paidStat?->last_paid_date ?? $subStat?->last_submission_date;
                                $nextCollectionDate = $depSummary['next_due_date'] ?? null;

                                $assignedCollection = $depositAssignments
                                    ->where('customer_id', $dep->customer_id)
                                    ->first(fn ($a) => (int) $a->deposit_id === (int) $dep->id || $a->account_type === \App\Models\CollectionCustomerAssignment::TYPE_ALL_ACCOUNTS);
                                $collectionAgent = $assignedCollection?->agent ?? $dep->agent;
                            @endphp
                            <tr>
                                <td class="font-monospace fw-semibold">
                                    <a href="{{ route('admin.pigmi.customers.show', ['customer' => $dep->customer_id, 'tab' => 'deposits']) }}" class="text-decoration-none">
                                        {{ $dep->deposit_number }}
                                    </a>
                                </td>
                                <td>
                                    <a href="{{ route('admin.pigmi.customers.show', ['customer' => $dep->customer_id, 'tab' => 'deposits']) }}" class="fw-semibold text-dark text-decoration-none">
                                        {{ $dep->customer?->name }}
                                    </a>
                                    <div class="small text-muted font-monospace">{{ $dep->customer?->customer_number }} &bull; {{ $dep->customer?->mobile }}</div>
                                </td>
                                <td>
                                    <div class="fw-medium">{{ $dep->scheme?->name ?? $dep->deposit_type }}</div>
                                    <div class="small text-muted">{{ $dep->collection_frequency ?: $dep->scheme?->collection_frequency ?: 'ONE_TIME' }} &bull; {{ $dep->getFormattedTenure() }}</div>
                                </td>
                                <td>
                                    @if($collectionAgent)
                                        <div class="fw-medium">{{ $collectionAgent->name }}</div>
                                        <div class="small text-muted font-monospace">{{ $collectionAgent->agent_id }}</div>
                                    @else
                                        <span class="badge bg-secondary">Unassigned</span>
                                    @endif
                                </td>
                                <td class="text-end num-tabular fw-semibold">₹{{ number_format((float) $dep->amount, 2) }}</td>
                                <td class="text-end num-tabular text-success fw-semibold">
                                    ₹{{ number_format($paidAmount, 2) }}
                                    @if($pendingSub > 0)
                                        <div class="small text-warning-emphasis">+₹{{ number_format($pendingSub, 2) }} pending</div>
                                    @endif
                                </td>
                                <td class="text-end num-tabular fw-bold">₹{{ number_format($balanceAmount, 2) }}</td>
                                <td class="text-end num-tabular">₹{{ number_format((float) ($dep->maturity_amount ?? 0), 2) }}</td>
                                <td class="small">{{ $lastDate ? \Carbon\Carbon::parse($lastDate)->format('d M Y') : '—' }}</td>
                                <td class="small">{{ $nextCollectionDate ? \Carbon\Carbon::parse($nextCollectionDate)->format('d M Y') : '—' }}</td>
                                <td>
                                    <span class="badge {{ $dep->status === 'ACTIVE' ? 'bg-success' : ($dep->status === 'MATURED' ? 'bg-info text-dark' : 'bg-secondary') }}">{{ $dep->status }}</span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.pigmi.customers.show', ['customer' => $dep->customer_id, 'tab' => 'deposits']) }}" class="btn btn-dark btn-sm">
                                        <i class="bi bi-eye"></i> Details
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($depositAccounts->hasPages())
                <div class="p-3 border-top">{{ $depositAccounts->links() }}</div>
            @endif
        @else
            <div class="p-5 text-center text-muted">
                No Deposit Scheme accounts found for the selected filters.
            </div>
        @endif
    </div>
</div>
@endif

@foreach($accounts as $acc)
<!-- Edit Modal -->
<div class="modal fade" id="editCustomerModal{{ $acc->id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('admin.pigmi.customers.update', $acc) }}" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title">Update Pigmi Account — {{ $acc->customer?->name }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Assigned Collection Agent</label>
                    <select name="assigned_agent_id" class="form-select">
                        <option value="">-- Unassigned --</option>
                        @foreach($pigmiAgents as $ag)
                            <option value="{{ $ag->id }}" {{ (int) $acc->assigned_agent_id === (int) $ag->id ? 'selected' : '' }}>
                                {{ $ag->name }} ({{ $ag->agent_id }})
                            </option>
                        @endforeach
                    </select>
                </div>
                @php $hasTarget = (float) $acc->target_amount > 0; @endphp
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label mb-0">Target / Committed Balance (₹)</label>
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="enable_target" value="0">
                            <input class="form-check-input pigmi-target-toggle" type="checkbox" name="enable_target"
                                   id="editTargetToggle{{ $acc->id }}" value="1"
                                   data-target="#editTargetWrap{{ $acc->id }}"
                                   data-hint="#editTargetOffHint{{ $acc->id }}"
                                   {{ $hasTarget ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="editTargetToggle{{ $acc->id }}">ON / OFF</label>
                        </div>
                    </div>
                    <div id="editTargetOffHint{{ $acc->id }}" class="small text-muted {{ $hasTarget ? 'd-none' : '' }}">
                        Target is <strong>OFF</strong> — open-ended daily Pigmi (Verified so far: ₹{{ number_format((float) $acc->total_verified_deposits, 2) }}).
                    </div>
                    <div id="editTargetWrap{{ $acc->id }}" class="{{ $hasTarget ? '' : 'd-none' }} mt-1">
                        <input type="number" step="0.01" min="0" name="target_amount" value="{{ $hasTarget ? (float) $acc->target_amount : '' }}" class="form-control" placeholder="Enter target amount (₹)">
                        <div class="form-text">Verified so far: ₹{{ number_format((float) $acc->total_verified_deposits, 2) }}.</div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Suggested Daily Amount (₹) <span class="text-muted small">(Optional)</span></label>
                    <input type="number" step="0.01" min="0" name="daily_expected_amount" value="{{ $acc->daily_expected_amount }}" class="form-control" placeholder="Optional">
                </div>
                <div class="mb-3">
                    <label class="form-label">Interest Rate (% p.a.)</label>
                    <input type="number" step="0.01" min="0" max="100" name="interest_rate" value="{{ number_format((float) ($acc->interest_rate ?? 0), 2, '.', '') }}" class="form-control" placeholder="0.00">
                </div>
                <div class="mb-3">
                    <label class="form-label">Account Status</label>
                    <select name="status" class="form-select" required>
                        <option value="ACTIVE" {{ $acc->status === 'ACTIVE' ? 'selected' : '' }}>ACTIVE</option>
                        <option value="COMPLETED" {{ $acc->status === 'COMPLETED' ? 'selected' : '' }}>COMPLETED</option>
                        <option value="INACTIVE" {{ $acc->status === 'INACTIVE' ? 'selected' : '' }}>INACTIVE</option>
                    </select>
                </div>
                <div class="mb-0">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" rows="2" class="form-control">{{ $acc->notes }}</textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
@endforeach

<!-- Add Separate Pigmi Customer Modal -->
<div class="modal fade" id="addPigmiCustomerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('admin.pigmi.customers.store') }}" class="modal-content">
            @csrf
            <input type="hidden" name="creation_mode" value="new">
            <div class="modal-header">
                <h5 class="modal-title">Add Pigmi Customer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Customer Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required placeholder="Full name">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Mobile Number <span class="text-danger">*</span></label>
                        <input type="text" name="mobile" class="form-control" required minlength="10" maxlength="20" placeholder="10-digit mobile">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Email (for receipts)</label>
                        <input type="email" name="email" class="form-control" placeholder="customer@example.com">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Assign Collection Agent</label>
                        <select name="assigned_agent_id" class="form-select">
                            <option value="">-- Assign Later --</option>
                            @foreach($pigmiAgents as $ag)
                                <option value="{{ $ag->id }}">{{ $ag->name }} ({{ $ag->agent_id }})</option>
                            @endforeach
                        </select>
                    </div>
                    @if(!$restrictedBranchId)
                        <div class="col-md-6">
                            <label class="form-label">Branch</label>
                            <select name="branch_id" class="form-select">
                                <option value="">-- Free Field / Agent Branch --</option>
                                @foreach($branches as $br)
                                    <option value="{{ $br->id }}">{{ $br->name }} ({{ $br->code }})</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="col-md-4">
                        <label class="form-label">Suggested Daily Amount (₹)</label>
                        <input type="number" step="0.01" min="0" name="daily_expected_amount" value="" class="form-control" placeholder="Varies daily (optional)">
                    </div>
                    <div class="col-md-4">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label mb-0">Target Balance (₹)</label>
                            <div class="form-check form-switch mb-0">
                                <input type="hidden" name="enable_target" value="0">
                                <input class="form-check-input pigmi-target-toggle" type="checkbox" name="enable_target"
                                       id="addCustomerTargetToggle" value="1"
                                       data-target="#addCustomerTargetWrap"
                                       data-hint="#addCustomerTargetOffHint">
                                <label class="form-check-label small fw-semibold" for="addCustomerTargetToggle">ON/OFF</label>
                            </div>
                        </div>
                        <div id="addCustomerTargetOffHint" class="small text-muted py-1">Target <strong>OFF</strong> (Open-ended)</div>
                        <div id="addCustomerTargetWrap" class="d-none">
                            <input type="number" step="0.01" min="0" name="target_amount" value="" class="form-control" placeholder="Enter target (₹)">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Interest Rate (% p.a.)</label>
                        <input type="number" step="0.01" min="0" max="100" name="interest_rate" value="{{ number_format((float) ($defaultInterestRate ?? 0), 2, '.', '') }}" class="form-control" placeholder="e.g. 6.00">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Address</label>
                        <input type="text" name="address" class="form-control" placeholder="Area / street / landmark">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Pin Code</label>
                        <input type="text" name="pin_code" class="form-control" maxlength="20" placeholder="e.g. 671315">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="2" class="form-control" placeholder="Optional notes"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary">Create Pigmi Customer</button>
            </div>
        </form>
    </div>
</div>

<!-- Enroll Existing Customer Modal -->
<div class="modal fade" id="enrollCustomerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('admin.pigmi.customers.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Enroll Existing Customer in Pigmi Collection</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                @if($availableCustomers->isEmpty())
                    <div class="alert alert-info mb-0">All active customers in scope are already enrolled in Pigmi Collection.</div>
                @else
                    <div class="mb-3">
                        <label class="form-label">Existing Customer <span class="text-danger">*</span></label>
                        <select name="customer_id" class="form-select" required>
                            <option value="">Select Customer...</option>
                            @foreach($availableCustomers as $cust)
                                <option value="{{ $cust->id }}">{{ $cust->name }} ({{ $cust->customer_number }} &bull; {{ $cust->mobile }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Assign Collection Agent</label>
                        <select name="assigned_agent_id" class="form-select">
                            <option value="">-- Assign Later --</option>
                            @foreach($pigmiAgents as $ag)
                                <option value="{{ $ag->id }}">{{ $ag->name }} ({{ $ag->agent_id }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label mb-0">Target / Committed Balance (₹)</label>
                            <div class="form-check form-switch mb-0">
                                <input type="hidden" name="enable_target" value="0">
                                <input class="form-check-input pigmi-target-toggle" type="checkbox" name="enable_target"
                                       id="enrollCustomerTargetToggle" value="1"
                                       data-target="#enrollCustomerTargetWrap"
                                       data-hint="#enrollCustomerTargetOffHint">
                                <label class="form-check-label small fw-semibold" for="enrollCustomerTargetToggle">ON / OFF</label>
                            </div>
                        </div>
                        <div id="enrollCustomerTargetOffHint" class="small text-muted">Target is <strong>OFF</strong> (open-ended daily Pigmi).</div>
                        <div id="enrollCustomerTargetWrap" class="d-none mt-1">
                            <input type="number" step="0.01" min="0" name="target_amount" value="" class="form-control" placeholder="Enter target amount (₹)">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Suggested Daily Collection (₹)</label>
                        <input type="number" step="0.01" min="0" name="daily_expected_amount" value="" class="form-control" placeholder="Varies daily (optional)">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Interest Rate (% p.a.)</label>
                        <input type="number" step="0.01" min="0" max="100" name="interest_rate" value="{{ number_format((float) ($defaultInterestRate ?? 0), 2, '.', '') }}" class="form-control" placeholder="e.g. 6.00">
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="2" class="form-control" placeholder="Optional enrollment notes"></textarea>
                    </div>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                @if($availableCustomers->isNotEmpty())
                    <button type="submit" class="btn btn-primary">Enroll Customer</button>
                @endif
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.pigmi-target-toggle').forEach(function(toggle) {
    toggle.addEventListener('change', function() {
        var wrap = document.querySelector(this.dataset.target);
        var hint = document.querySelector(this.dataset.hint);
        if (wrap) wrap.classList.toggle('d-none', !this.checked);
        if (hint) hint.classList.toggle('d-none', this.checked);
    });
});
</script>
@endpush
