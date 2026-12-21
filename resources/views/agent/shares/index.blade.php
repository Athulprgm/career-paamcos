@extends('superadmin.layouts.app')

@section('page-title', 'My Shares & Member Shareholding')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">My Shareholding &amp; Certificates</h1>
        <div class="page-breadcrumb">Agent Workspace / Share Capital (₹100.00 / Share)</div>
    </div>
    <a href="{{ route('agent.dashboard') }}" class="btn btn-outline-dark btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
    </a>
</div>

@if ($errors->any())
    <div class="alert alert-danger py-2 px-3 small mb-3">
        <ul class="mb-0 ps-3">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card h-100">
            <div class="stat-icon brand"><i class="bi bi-pie-chart-fill"></i></div>
            <div>
                <div class="stat-value num-tabular text-success">{{ number_format($myAccount?->total_shares ?? 0) }}</div>
                <div class="stat-label">My Approved Shares</div>
                <div class="small text-muted font-monospace">{{ $myAccount?->share_account_number ?? 'Not yet allotted' }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card h-100">
            <div class="stat-icon brand"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="stat-value num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($myAccount?->total_amount ?? 0, 2) }}</div>
                <div class="stat-label">My Share Capital</div>
                <div class="small text-muted">Face Value: ₹100.00 / share</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card h-100">
            <div class="stat-icon"><i class="bi bi-shield-check"></i></div>
            <div>
                <div class="stat-value num-tabular">{{ $minAgentShares }} Shares</div>
                <div class="stat-label">Minimum Next Purchase</div>
                <div class="small text-muted">₹{{ number_format($minAgentShares * 100, 2) }} (Agent min initial: 5)</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 align-items-start">
    <!-- Submit Share Purchase Form -->
    <div class="col-lg-4">
        <div class="card border">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">Request Share Purchase</h6>
            </div>
            <form method="POST" action="{{ route('agent.shares.store') }}">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Purchase For</label>
                        <select name="holder_type" id="agent_holder_type" class="form-select form-select-sm"
                                data-agent-shares="{{ (int) ($myAccount?->total_shares ?? 0) }}"
                                data-agent-min="{{ $minAgentShares }}"
                                data-agent-pending-initial="{{ ($hasPendingAgentInitial ?? false) ? '1' : '0' }}">
                            <option value="AGENT" {{ old('holder_type', 'AGENT') === 'AGENT' ? 'selected' : '' }}>Myself ({{ $agent->name }})</option>
                            @if($introducedCustomers->isNotEmpty())
                                <option value="CUSTOMER" {{ old('holder_type') === 'CUSTOMER' ? 'selected' : '' }}>My Customer</option>
                            @endif
                        </select>
                    </div>

                    @if($introducedCustomers->isNotEmpty())
                    <div class="mb-3 {{ old('holder_type') === 'CUSTOMER' ? '' : 'd-none' }}" id="agent_customer_wrap">
                        <label class="form-label small fw-medium">Select Customer <span class="text-danger">*</span></label>
                        <select name="customer_id" id="agent_customer_id" class="form-select form-select-sm">
                            <option value="">— Select Customer —</option>
                            @foreach($introducedCustomers as $cust)
                                @php
                                    $custShares = (int) ($cust->shareAccount?->total_shares ?? 0);
                                    $custMin = $custShares > 0 ? 1 : \App\Models\ShareAccount::MIN_CUSTOMER_INITIAL_SHARES;
                                @endphp
                                <option value="{{ $cust->id }}"
                                        data-shares="{{ $custShares }}"
                                        data-min="{{ $custMin }}"
                                        data-pending-initial="{{ ($cust->pending_initial_count ?? 0) > 0 && $custShares === 0 ? '1' : '0' }}"
                                        {{ (string) old('customer_id') === (string) $cust->id ? 'selected' : '' }}>
                                    {{ $cust->name }} ({{ $cust->customer_number }}) — {{ $custShares }} shares
                                </option>
                            @endforeach
                        </select>
                    </div>
                    @endif

                    <div class="alert alert-warning py-2 px-2 small d-none" id="agent_pending_initial_alert">
                        <i class="bi bi-hourglass-split me-1"></i>
                        An initial share purchase is already pending verification or approval for this shareholder.
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-medium">Shares Count <span class="text-danger">*</span></label>
                        <input type="number" name="shares_count" id="agent_shares_count" min="1" step="1"
                               value="{{ old('shares_count', $minAgentShares) }}" class="form-control form-control-sm fw-bold" required>
                        <div class="form-text" id="agent_amount_preview">Amount: ₹{{ number_format($minAgentShares * 100, 2) }}</div>
                        <div class="form-text text-muted" id="agent_min_hint">Minimum required: {{ $minAgentShares }} {{ $minAgentShares === 1 ? 'share' : 'shares' }} (₹{{ number_format($minAgentShares * 100, 2) }})</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-medium">Payment Mode <span class="text-danger">*</span></label>
                        <select name="payment_mode" id="agent_payment_mode" class="form-select form-select-sm">
                            @foreach(\App\Models\ShareTransaction::PAYMENT_MODES as $mode)
                                <option value="{{ $mode }}" {{ old('payment_mode', 'CASH') === $mode ? 'selected' : '' }}>{{ str_replace('_', ' ', $mode) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-medium">
                            Payment Reference / UTR <span class="text-danger d-none" id="agent_ref_star">*</span>
                        </label>
                        <input type="text" name="payment_reference" id="agent_payment_reference" value="{{ old('payment_reference') }}" class="form-control form-control-sm font-monospace" placeholder="Required for non-cash payments">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-medium">Payment Date</label>
                        <input type="date" name="payment_date" value="{{ old('payment_date', date('Y-m-d')) }}" class="form-control form-control-sm" required>
                    </div>

                    <div class="mb-0">
                        <label class="form-label small fw-medium">Remarks</label>
                        <textarea name="remarks" rows="2" class="form-control form-control-sm">{{ old('remarks') }}</textarea>
                    </div>
                </div>
                <div class="card-footer bg-white py-3">
                    <button type="submit" class="btn btn-primary btn-sm w-100">Submit Share Purchase Request</button>
                </div>
            </form>
        </div>
    </div>

    <!-- History & Certificates -->
    <div class="col-lg-8">
        <div class="card border">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h6 class="mb-0 fw-bold">Share Purchase History, Receipts &amp; Certificates</h6>
                <span class="small text-muted">{{ $transactions->total() }} {{ Str::plural('record', $transactions->total()) }}</span>
            </div>
            <div class="card-body border-bottom py-2 px-3 bg-light-subtle">
                <form method="GET" action="{{ route('agent.shares.index') }}" class="d-flex flex-wrap gap-2 align-items-end">
                    <div class="flex-grow-1" style="min-width: 170px;">
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search Txn #, Receipt #, Cert #, Customer...">
                    </div>
                    <div style="min-width: 120px;">
                        <select name="holder_type" class="form-select form-select-sm">
                            <option value="">All Holders</option>
                            <option value="AGENT" {{ strtoupper((string) request('holder_type')) === 'AGENT' ? 'selected' : '' }}>My Shares</option>
                            <option value="CUSTOMER" {{ strtoupper((string) request('holder_type')) === 'CUSTOMER' ? 'selected' : '' }}>Customers</option>
                        </select>
                    </div>
                    <div style="min-width: 155px;">
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All Statuses</option>
                            <option value="PENDING_VERIFICATION" {{ strtoupper((string) request('status')) === 'PENDING_VERIFICATION' ? 'selected' : '' }}>PENDING VERIFICATION</option>
                            <option value="VERIFIED" {{ strtoupper((string) request('status')) === 'VERIFIED' ? 'selected' : '' }}>VERIFIED</option>
                            <option value="APPROVED" {{ strtoupper((string) request('status')) === 'APPROVED' ? 'selected' : '' }}>APPROVED</option>
                            <option value="REJECTED" {{ strtoupper((string) request('status')) === 'REJECTED' ? 'selected' : '' }}>REJECTED</option>
                        </select>
                    </div>
                    <div class="d-flex gap-1">
                        <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i> Filter</button>
                        <a href="{{ route('agent.shares.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                    </div>
                </form>
            </div>
            <div class="card-body p-0">
                @if($transactions->isNotEmpty())
                    <div class="table-responsive border-0">
                        <table class="table table-hover align-middle mb-0 text-nowrap">
                            <thead>
                                <tr>
                                    <th>Txn # / Receipt</th>
                                    <th>Holder</th>
                                    <th class="text-end">Shares</th>
                                    <th class="text-end">Amount (₹)</th>
                                    <th>Payment / Certificate</th>
                                    <th>Status</th>
                                    <th class="text-end">Documents</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($transactions as $tx)
                                    <tr>
                                        <td>
                                            <div class="fw-bold font-monospace">{{ $tx->transaction_number }}</div>
                                            <div class="small text-muted font-monospace">{{ $tx->receipt_number }}</div>
                                        </td>
                                        <td>
                                            <div class="fw-semibold">{{ $tx->holder_name }}</div>
                                            <div class="small text-muted">{{ $tx->holder_type }} &bull; {{ $tx->purchase_type }}</div>
                                        </td>
                                        <td class="text-end fw-bold num-tabular">{{ number_format($tx->shares_count) }}</td>
                                        <td class="text-end fw-bold num-tabular">₹{{ \App\Services\CurrencyFormatter::formatIndianNumber($tx->amount, 2) }}</td>
                                        <td class="small">
                                            <div>{{ str_replace('_', ' ', $tx->payment_mode) }} &bull; {{ $tx->payment_date?->format('d M Y') }}</div>
                                            @if($tx->payment_reference)
                                                <div class="text-muted font-monospace">Ref: {{ $tx->payment_reference }}</div>
                                            @endif
                                            @if($tx->certificate_number)
                                                <div class="text-success font-monospace fw-semibold">
                                                    Cert: {{ $tx->certificate_number }}
                                                    @if($tx->distinctive_range_label)
                                                        (# {{ $tx->distinctive_range_label }})
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="{{ $tx->getStatusBadgeClass() }}">{{ str_replace('_', ' ', $tx->status) }}</span>
                                            @if($tx->isRejected() && $tx->rejection_reason)
                                                <div class="small text-danger mt-1 text-wrap" style="max-width: 190px;">{{ $tx->rejection_reason }}</div>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            <div class="d-inline-flex gap-1">
                                                <a href="{{ route('agent.shares.receipt', $tx) }}" target="_blank" class="btn btn-outline-dark btn-sm">
                                                    <i class="bi bi-receipt me-1"></i> Receipt
                                                </a>
                                                @if($tx->isApproved() && $tx->certificate_number)
                                                    <a href="{{ route('agent.shares.certificate', $tx) }}" target="_blank" class="btn btn-outline-success btn-sm">
                                                        <i class="bi bi-award me-1"></i> Certificate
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
                        {{ $transactions->links() }}
                    </div>
                @else
                    <div class="text-center py-4 text-muted small">No share purchases recorded yet.</div>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const typeEl = document.getElementById('agent_holder_type');
    const custWrap = document.getElementById('agent_customer_wrap');
    const custSelect = document.getElementById('agent_customer_id');
    const sharesEl = document.getElementById('agent_shares_count');
    const previewEl = document.getElementById('agent_amount_preview');
    const minHintEl = document.getElementById('agent_min_hint');
    const pendingAlertEl = document.getElementById('agent_pending_initial_alert');
    const paymentModeEl = document.getElementById('agent_payment_mode');
    const refEl = document.getElementById('agent_payment_reference');
    const refStarEl = document.getElementById('agent_ref_star');
    const hasOldShares = {{ old('shares_count') !== null ? 'true' : 'false' }};

    function formatINR(num) {
        return '₹' + Number(num || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function updatePreview() {
        const count = Math.max(0, parseInt(sharesEl.value || '0', 10));
        previewEl.textContent = 'Amount: ' + formatINR(count * 100);
    }

    function syncHolderRequirements(adjustValue) {
        if (!typeEl) return;
        const isCustomer = typeEl.value === 'CUSTOMER';

        if (custWrap) {
            custWrap.classList.toggle('d-none', !isCustomer);
        }
        if (custSelect) {
            custSelect.required = isCustomer;
        }

        let minShares = parseInt(typeEl.dataset.agentMin || '5', 10);
        let hasPendingInitial = typeEl.dataset.agentPendingInitial === '1';

        if (isCustomer) {
            const opt = custSelect && custSelect.selectedIndex >= 0 ? custSelect.options[custSelect.selectedIndex] : null;
            if (opt && opt.value) {
                minShares = parseInt(opt.dataset.min || '1', 10);
                hasPendingInitial = opt.dataset.pendingInitial === '1';
            } else {
                minShares = 1;
                hasPendingInitial = false;
            }
        }

        if (sharesEl) {
            sharesEl.min = minShares;
            if (adjustValue && !sharesEl.dataset.userEdited) {
                sharesEl.value = minShares;
            }
        }
        if (minHintEl) {
            minHintEl.textContent = `Minimum required: ${minShares} ${minShares === 1 ? 'share' : 'shares'} (${formatINR(minShares * 100)})`;
        }
        if (pendingAlertEl) {
            pendingAlertEl.classList.toggle('d-none', !hasPendingInitial);
        }

        updatePreview();
    }

    function syncPaymentRefRequired() {
        if (!paymentModeEl || !refEl) return;
        const needsRef = paymentModeEl.value !== 'CASH';
        refEl.required = needsRef;
        if (refStarEl) {
            refStarEl.classList.toggle('d-none', !needsRef);
        }
    }

    if (typeEl) {
        typeEl.addEventListener('change', () => syncHolderRequirements(true));
    }
    if (custSelect) {
        custSelect.addEventListener('change', () => syncHolderRequirements(true));
    }
    if (sharesEl) {
        sharesEl.addEventListener('input', () => {
            sharesEl.dataset.userEdited = '1';
            updatePreview();
        });
    }
    if (paymentModeEl) {
        paymentModeEl.addEventListener('change', syncPaymentRefRequired);
    }

    syncHolderRequirements(!hasOldShares);
    syncPaymentRefRequired();
});
</script>
@endsection
