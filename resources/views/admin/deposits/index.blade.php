@extends('superadmin.layouts.app')

@section('page-title', 'Term & Recurring Deposit Accounts')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Term & Recurring Deposit Accounts</h1>
        <div class="page-breadcrumb">Deposit Operations / All Deposit Accounts</div>
    </div>
    <div class="d-flex gap-2">
        @if(auth()->check() && !auth()->user()->isAgent())
        @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('view-deposits') || auth()->user()->hasPermission('manage-deposits'))
        <a href="{{ route('admin.deposits.history') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-clock-history me-1"></i> Audit Trail Log
        </a>
        @endif
        @endif
        <a href="{{ route('admin.deposits.create') }}" class="btn btn-dark btn-sm">
            <i class="bi bi-plus-circle me-1"></i> Open New Deposit Account
        </a>
    </div>
</div>

<!-- Filters Card -->
<div class="card mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('admin.deposits.index') }}" class="d-flex gap-2 flex-wrap align-items-end">
            <!-- Search -->
            <div style="min-width:200px;">
                <label class="form-label text-muted small mb-1">Search Accounts</label>
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="A/C #, customer, advisor..." value="{{ request('search') }}">
            </div>

            <!-- Branch (for superadmin or multi-branch) -->
            @if(is_null($restrictedBranchId))
            <div style="min-width:180px;">
                <label class="form-label text-muted small mb-1">Operating Branch</label>
                <select name="branch_id" class="form-select form-select-sm">
                    <option value="">All Branches</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ request('branch_id') == $b->id ? 'selected' : '' }}>
                            {{ $b->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            @endif

            <!-- Agent -->
            @if(is_null($restrictedAgentId))
            <div style="min-width:180px;">
                <label class="form-label text-muted small mb-1">Sourcing Advisor</label>
                <select name="agent_id" class="form-select form-select-sm">
                    <option value="">All Sourcing Advisors</option>
                    @foreach($agents as $ag)
                        @php
                            $agRank = $ag->rank?->name ?? $ag->careerLevel?->name;
                        @endphp
                        <option value="{{ $ag->id }}" {{ request('agent_id') == $ag->id ? 'selected' : '' }}>
                            {{ $ag->name }}@if($agRank) [{{ $agRank }}]@endif
                        </option>
                    @endforeach
                </select>
            </div>
            @endif

            <!-- Scheme -->
            <div style="min-width:200px;">
                <label class="form-label text-muted small mb-1">Deposit Product / Scheme</label>
                <select name="scheme_id" class="form-select form-select-sm">
                    <option value="">All Schemes</option>
                    @foreach(($schemes ?? []) as $sch)
                        <option value="{{ $sch->id }}" {{ request('scheme_id') == $sch->id ? 'selected' : '' }}>
                            {{ $sch->code }} - {{ $sch->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Status -->
            <div style="min-width:175px;">
                <label class="form-label text-muted small mb-1">Account Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="DRAFT" {{ request('status') === 'DRAFT' ? 'selected' : '' }}>DRAFT</option>
                    <option value="PENDING_APPROVAL" {{ request('status') === 'PENDING_APPROVAL' ? 'selected' : '' }}>PENDING APPROVAL</option>
                    <option value="APPROVED" {{ request('status') === 'APPROVED' ? 'selected' : '' }}>APPROVED</option>
                    <option value="ACTIVE" {{ request('status') === 'ACTIVE' ? 'selected' : '' }}>ACTIVE</option>
                    <option value="MATURED" {{ request('status') === 'MATURED' ? 'selected' : '' }}>MATURED</option>
                    <option value="CLOSED" {{ request('status') === 'CLOSED' ? 'selected' : '' }}>CLOSED</option>
                    <option value="REJECTED" {{ request('status') === 'REJECTED' ? 'selected' : '' }}>REJECTED</option>
                </select>
            </div>

            <!-- Date Range -->
            <div style="min-width:130px;">
                <label class="form-label text-muted small mb-1">Opening Date (From)</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="{{ request('from_date') }}">
            </div>
            <div style="min-width:130px;">
                <label class="form-label text-muted small mb-1">Opening Date (To)</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="{{ request('to_date') }}">
            </div>

            <div>
                <button type="submit" class="btn btn-dark btn-sm">
                    <i class="bi bi-search me-1"></i> Apply Filter
                </button>
                <a href="{{ route('admin.deposits.index') }}" class="btn btn-outline-dark btn-sm">
                    <i class="bi bi-x-circle me-1"></i> Reset Filters
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Table Card -->
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 140px;">Account No.</th>
                        <th>Primary Account Holder</th>
                        <th>Operating Branch</th>
                        <th>Sourcing Advisor</th>
                        <th>Deposit Product / Plan</th>
                        <th class="text-end" style="width: 130px;">Principal (₹)</th>
                        <th style="width: 110px;">Value Date</th>
                        <th style="width: 110px;">Maturity Date</th>
                        <th style="width: 120px;">Account Status</th>
                        <th class="text-end" style="width: 110px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($deposits as $dep)
                        <tr>
                            <td class="fw-bold">
                                <a href="{{ route('admin.deposits.show', $dep) }}" class="text-dark text-decoration-none">
                                    {{ $dep->deposit_number }}
                                </a>
                            </td>
                            <td>
                                @if($dep->customer)
                                    <span class="text-dark fw-medium">
                                        {{ $dep->customer->name }}
                                    </span>
                                    <small class="text-muted d-block">{{ $dep->customer->customer_number }}</small>
                                @else
                                    <span class="text-muted">N/A</span>
                                @endif
                            </td>
                            <td>
                                <small class="text-secondary">{{ $dep->branch?->name ?? 'N/A' }}</small>
                            </td>
                            <td>
                                @if($dep->agent)
                                    <a href="{{ route('admin.agents.show', $dep->agent) }}" class="fw-semibold text-dark text-decoration-none" title="View Sourcing Advisor Profile">
                                        {{ $dep->agent->name }}
                                    </a>
                                    <div class="d-flex align-items-center gap-1 mt-1">
                                        <span class="text-muted" style="font-size:0.75rem;">{{ $dep->agent->member_code ?? $dep->agent->agent_id }}</span>
                                        <a href="{{ route('admin.targets.agents.show', $dep->agent) }}" class="text-success text-decoration-none" title="View Target Progress">
                                            <i class="bi bi-crosshair" style="font-size:0.75rem;"></i>
                                        </a>
                                    </div>
                                @else
                                    <small class="text-secondary">N/A</small>
                                @endif
                            </td>
                            <td>
                                <div><span class="badge bg-light text-dark border">{{ $dep->scheme?->code ?? 'N/A' }}</span></div>
                                <small class="badge bg-secondary-subtle text-secondary border mt-1">{{ $dep->deposit_type ?? $dep->scheme?->scheme_type ?? 'FD' }}</small>
                                @if($dep->isKsp())
                                    @php
                                        $rowKsp = $dep->getKspDetails();
                                    @endphp
                                    <div>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle mt-1">
                                            <i class="bi bi-shield-check me-1"></i>KSP &bull; Ins: ₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($rowKsp['insurance_coverage'] ?? 300000, 0) }}
                                        </span>
                                    </div>
                                @endif
                                @if($dep->isDouble())
                                    <div><span class="badge bg-warning-subtle text-dark border border-warning mt-1"><i class="bi bi-stars text-warning me-1"></i>2x Doubling</span></div>
                                @endif
                                @if($dep->isSeniorCitizen())
                                    <div><span class="badge bg-danger-subtle text-danger border border-danger-subtle mt-1"><i class="bi bi-person-heart me-1"></i>Senior Citizen</span></div>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="fw-bold num-tabular">₹{{ number_format($dep->amount, 2) }}{{ $dep->isKsp() ? '/yr' : '' }}</div>
                                @if($dep->maturity_amount)
                                    <small class="text-success d-block num-tabular" style="font-size:0.75rem;">{{ $dep->isKsp() ? 'Total Return:' : 'Maturity:' }} ₹{{ number_format($dep->maturity_amount, 2) }}</small>
                                @endif
                            </td>
                            <td class="num-tabular text-nowrap">
                                <small>{{ $dep->start_date?->format('d M Y') ?? 'N/A' }}</small>
                            </td>
                            <td class="num-tabular text-nowrap">
                                <small class="fw-semibold">{{ $dep->maturity_date?->format('d M Y') ?? 'N/A' }}</small>
                            </td>
                            <td>
                                <span class="{{ $dep->getStatusBadgeClass() }}">
                                    {{ str_replace('_', ' ', $dep->status) }}
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex gap-1 align-items-center justify-content-end">
                                    <a href="{{ route('admin.deposits.show', $dep) }}" class="btn btn-sm btn-outline-dark" title="View Account Details">
                                        <i class="bi bi-eye"></i>
                                    </a>

                                    @if(auth()->check() && auth()->user()->isSuperAdmin())
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="modal"
                                                data-bs-target="#depositEmailIndexModal"
                                                data-deposit-email-trigger="1"
                                                data-email-url="{{ route('superadmin.mail-delivery.deposits.send', $dep) }}"
                                                data-deposit-number="{{ $dep->deposit_number }}"
                                                data-recipient-email="{{ $dep->customer?->email ?? $dep->lead?->email ?? '' }}"
                                                title="Send Deposit Email">
                                            <i class="bi bi-envelope"></i>
                                        </button>
                                    @endif

                                    @if(auth()->check() && !auth()->user()->isAgent())
                                        @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('create-deposits') || auth()->user()->hasPermission('manage-deposits'))
                                            @if(!in_array($dep->status, ['CLOSED', 'MATURED', 'REJECTED'], true) || auth()->user()->isSuperAdmin())
                                                <a href="{{ route('admin.deposits.edit', $dep) }}" class="btn btn-sm btn-outline-secondary" title="Edit Deposit Terms">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                            @endif
                                        @endif

                                        @if($dep->isPendingApproval() && !$dep->isVerified() && (auth()->user()->isAdmin() || auth()->user()->hasPermission('manage-deposits') || auth()->user()->hasPermission('verify-deposits')))
                                            <form action="{{ route('admin.deposits.verify', $dep) }}" method="POST" class="d-inline m-0"
                                                  data-confirm="Verify deposit account {{ $dep->deposit_number }} and forward for final approval?"
                                                  data-confirm-title="Verify Deposit Application"
                                                  data-confirm-type="info"
                                                  data-confirm-btn="Verify">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-primary" title="Verify Deposit Application">
                                                    <i class="bi bi-shield-check"></i>
                                                </button>
                                            </form>
                                        @endif

                                        @if(auth()->user()->isAdmin() && $dep->canBeApproved())
                                            <form action="{{ route('admin.deposits.approve', $dep) }}" method="POST" class="d-inline m-0"
                                                  data-confirm="Approve deposit account {{ $dep->deposit_number }}?"
                                                  data-confirm-title="Approve Deposit Account"
                                                  data-confirm-type="success"
                                                  data-confirm-btn="Approve Deposit Account">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Approve Deposit Account">
                                                    <i class="bi bi-check-lg"></i>
                                                </button>
                                            </form>
                                        @endif

                                        @if($dep->canBeRejected() && (auth()->user()->isAdmin() || auth()->user()->hasPermission('manage-deposits')))
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#depositRejectIndexModal"
                                                    data-deposit-reject-trigger="1"
                                                    data-reject-url="{{ route('admin.deposits.reject', $dep) }}"
                                                    data-deposit-number="{{ $dep->deposit_number }}"
                                                    title="Reject Deposit Application">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        @endif

                                        @if(auth()->user()->isAdmin() && $dep->canBeActivated())
                                            <form action="{{ route('admin.deposits.activate', $dep) }}" method="POST" class="d-inline m-0"
                                                  data-confirm="Activate deposit account {{ $dep->deposit_number }}?"
                                                  data-confirm-title="Activate Deposit Account"
                                                  data-confirm-type="success"
                                                  data-confirm-btn="Activate Deposit">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-success" title="Activate Deposit Account">
                                                    <i class="bi bi-lightning-charge"></i>
                                                </button>
                                            </form>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-4 text-muted">
                                <i class="bi bi-inbox fs-3 d-block mb-1 text-secondary"></i>
                                No deposit accounts found matching the specified criteria.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if($deposits->hasPages())
    <div class="card-footer bg-white border-top py-2 px-3">
        {{ $deposits->links() }}
    </div>
    @endif
</div>

@if(auth()->check() && (auth()->user()->isAdmin() || auth()->user()->hasPermission('manage-deposits')))
<div class="modal fade" id="depositRejectIndexModal" tabindex="-1" aria-labelledby="depositRejectIndexModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="depositRejectIndexModalForm" method="POST" action="">
            @csrf
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="depositRejectIndexModalLabel">
                        <i class="bi bi-x-circle me-2"></i>Reject Deposit <span id="depositRejectIndexModalNumber" class="font-monospace"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-0">
                        <label for="depositRejectIndexReasonInput" class="form-label fw-bold">
                            Rejection Reason <span class="text-danger">*</span>
                        </label>
                        <textarea name="rejection_reason"
                                  id="depositRejectIndexReasonInput"
                                  class="form-control"
                                  rows="3"
                                  required
                                  maxlength="1000"
                                  placeholder="Explain why this deposit application is being rejected..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm">
                        <i class="bi bi-x-circle me-1"></i> Reject Application
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

@pushOnce('scripts')
<script>
(function() {
    function populateDepositRejectModal(trigger) {
        if (!trigger) {
            return;
        }
        const form = document.getElementById('depositRejectIndexModalForm');
        const numSpan = document.getElementById('depositRejectIndexModalNumber');
        const reasonInput = document.getElementById('depositRejectIndexReasonInput');
        if (form) {
            form.setAttribute('action', trigger.getAttribute('data-reject-url') || '');
        }
        if (numSpan) {
            const num = trigger.getAttribute('data-deposit-number') || '';
            numSpan.textContent = num ? ('(' + num + ')') : '';
        }
        if (reasonInput) {
            reasonInput.value = '';
        }
    }

    document.addEventListener('click', function(event) {
        const trigger = event.target.closest('[data-deposit-reject-trigger]');
        if (trigger) {
            populateDepositRejectModal(trigger);
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        const modalEl = document.getElementById('depositRejectIndexModal');
        if (!modalEl) {
            return;
        }
        modalEl.addEventListener('show.bs.modal', function(event) {
            populateDepositRejectModal(event.relatedTarget);
        });
    });
})();
</script>
@endPushOnce
@endif

@if(auth()->check() && auth()->user()->isSuperAdmin())
<div class="modal fade" id="depositEmailIndexModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="depositEmailIndexModalForm" method="POST" action="">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold">
                        <i class="bi bi-envelope-paper text-primary me-1"></i>Send Email <span id="depositEmailIndexModalNumber" class="font-monospace"></span>
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Email Type</label>
                        <select name="mail_kind" class="form-select form-select-sm" required>
                            <option value="details">Deposit Account Details</option>
                            <option value="due_reminder">Upcoming Payment Due Reminder</option>
                            <option value="overdue_reminder">Overdue Payment Reminder</option>
                            <option value="maturity_reminder">Maturity Reminder</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Recipient Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" id="depositEmailIndexRecipientInput" class="form-control form-control-sm" required placeholder="customer@example.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Custom Note (Optional)</label>
                        <textarea name="custom_message" class="form-control form-control-sm" rows="2" maxlength="1000" placeholder="Optional note for the customer..."></textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="cc_agent" value="1" id="depositEmailIndexCcAgent" checked>
                        <label class="form-check-label small" for="depositEmailIndexCcAgent">CC sourcing advisor (if email on file)</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-send me-1"></i> Send Email</button>
                </div>
            </div>
        </form>
    </div>
</div>

@pushOnce('scripts')
<script>
(function() {
    function populateDepositEmailModal(trigger) {
        if (!trigger) {
            return;
        }
        const form = document.getElementById('depositEmailIndexModalForm');
        const numSpan = document.getElementById('depositEmailIndexModalNumber');
        const emailInput = document.getElementById('depositEmailIndexRecipientInput');
        if (form) {
            form.setAttribute('action', trigger.getAttribute('data-email-url') || '');
        }
        if (numSpan) {
            const num = trigger.getAttribute('data-deposit-number') || '';
            numSpan.textContent = num ? ('— ' + num) : '';
        }
        if (emailInput) {
            emailInput.value = trigger.getAttribute('data-recipient-email') || '';
        }
    }

    document.addEventListener('click', function(event) {
        const trigger = event.target.closest('[data-deposit-email-trigger]');
        if (trigger) {
            populateDepositEmailModal(trigger);
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        const modalEl = document.getElementById('depositEmailIndexModal');
        if (!modalEl) {
            return;
        }
        modalEl.addEventListener('show.bs.modal', function(event) {
            populateDepositEmailModal(event.relatedTarget);
        });
    });
})();
</script>
@endPushOnce
@endif
@endsection