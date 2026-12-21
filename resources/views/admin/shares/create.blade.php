@extends('superadmin.layouts.app')

@section('page-title', 'Purchase / Allocate Shares')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Purchase &amp; Allocate Shares</h1>
        <div class="page-breadcrumb">
            <a href="{{ route('admin.shares.index') }}" class="text-decoration-none text-muted">Share Management</a> / Record Share Purchase
        </div>
    </div>
    <a href="{{ route('admin.shares.index') }}" class="btn btn-outline-dark btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back to Shareholders
    </a>
</div>

@if ($errors->any())
    <div class="alert alert-danger py-2 px-3 small mb-3">
        <div class="fw-semibold mb-1">Please fix the following errors:</div>
        <ul class="mb-0 ps-3">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ route('admin.shares.store') }}" id="sharePurchaseForm">
    @csrf
    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">

    <div class="row g-4 align-items-start">
        <div class="col-lg-8">
            <div class="card border">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-pie-chart me-1 text-success"></i> Shareholder &amp; Purchase Details</h6>
                </div>
                <div class="card-body p-4">
                    <div class="row g-3">
                        <!-- Holder Type -->
                        <div class="col-md-4">
                            <label for="holder_type" class="form-label fw-medium">Shareholder Type <span class="text-danger">*</span></label>
                            <select name="holder_type" id="holder_type" class="form-select @error('holder_type') is-invalid @enderror" required>
                                <option value="AGENT" {{ old('holder_type', $preselectedType) === 'AGENT' ? 'selected' : '' }}>Field Agent (Min 5 Initial)</option>
                                <option value="CUSTOMER" {{ old('holder_type', $preselectedType) === 'CUSTOMER' ? 'selected' : '' }}>Customer / Member (Min 1 Initial)</option>
                            </select>
                            @error('holder_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <!-- Holder Selector (Agent) -->
                        <div class="col-md-8" id="agentSelectWrap">
                            <label for="agent_holder_id" class="form-label fw-medium">Select Active Agent <span class="text-danger">*</span></label>
                            <select id="agent_holder_id" class="form-select @error('holder_id') is-invalid @enderror">
                                <option value="">— Choose Agent —</option>
                                @foreach($agents as $ag)
                                    @php $agShares = (int) ($ag->shareAccount?->total_shares ?? 0); @endphp
                                    <option value="{{ $ag->id }}"
                                            data-shares="{{ $agShares }}"
                                            data-account="{{ $ag->shareAccount?->share_account_number ?? 'New Account' }}"
                                            data-pending-initial="{{ ($ag->pending_initial_count ?? 0) > 0 && $agShares === 0 ? '1' : '0' }}"
                                            {{ old('holder_type', $preselectedType) === 'AGENT' && (string) old('holder_id', $preselectedId) === (string) $ag->id ? 'selected' : '' }}>
                                        {{ $ag->name }} ({{ $ag->member_code ?? $ag->agent_id }}) — {{ $agShares }} shares
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Holder Selector (Customer) -->
                        <div class="col-md-8 d-none" id="customerSelectWrap">
                            <label for="customer_holder_id" class="form-label fw-medium">Select Active Customer <span class="text-danger">*</span></label>
                            <select id="customer_holder_id" class="form-select @error('holder_id') is-invalid @enderror">
                                <option value="">— Choose Customer —</option>
                                @foreach($customers as $cust)
                                    @php $custShares = (int) ($cust->shareAccount?->total_shares ?? 0); @endphp
                                    <option value="{{ $cust->id }}"
                                            data-shares="{{ $custShares }}"
                                            data-account="{{ $cust->shareAccount?->share_account_number ?? 'New Account' }}"
                                            data-pending-initial="{{ ($cust->pending_initial_count ?? 0) > 0 && $custShares === 0 ? '1' : '0' }}"
                                            {{ old('holder_type', $preselectedType) === 'CUSTOMER' && (string) old('holder_id', $preselectedId) === (string) $cust->id ? 'selected' : '' }}>
                                        {{ $cust->name }} ({{ $cust->customer_number }}) — {{ $custShares }} shares
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <input type="hidden" name="holder_id" id="holder_id" value="{{ old('holder_id', $preselectedId) }}">
                        @error('holder_id')<div class="col-12"><div class="text-danger small">{{ $message }}</div></div>@enderror

                        <!-- Shares Count -->
                        <div class="col-md-4">
                            <label for="shares_count" class="form-label fw-medium">Number of Shares <span class="text-danger">*</span></label>
                            <input type="number" name="shares_count" id="shares_count" min="1" step="1"
                                   class="form-control fw-bold num-tabular @error('shares_count') is-invalid @enderror"
                                   value="{{ old('shares_count', $preselectedType === 'AGENT' ? 5 : 1) }}" required>
                            <div class="form-text" id="minShareHint">Minimum initial requirement: 5 shares (₹500.00).</div>
                            @error('shares_count')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <!-- Auto-Calculated Amount -->
                        <div class="col-md-4">
                            <label class="form-label fw-medium">Share Value (Fixed)</label>
                            <input type="text" class="form-control bg-light num-tabular" value="₹100.00 / Share" readonly>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-medium">Calculated Total Amount</label>
                            <input type="text" id="calculated_amount_display" class="form-control bg-light fw-bold text-success num-tabular" value="₹500.00" readonly>
                        </div>

                        <!-- Payment Mode -->
                        <div class="col-md-4">
                            <label for="payment_mode" class="form-label fw-medium">Payment Mode <span class="text-danger">*</span></label>
                            <select name="payment_mode" id="payment_mode" class="form-select @error('payment_mode') is-invalid @enderror" required>
                                @foreach(\App\Models\ShareTransaction::PAYMENT_MODES as $mode)
                                    <option value="{{ $mode }}" {{ old('payment_mode', 'CASH') === $mode ? 'selected' : '' }}>
                                        {{ str_replace('_', ' ', $mode) }}
                                    </option>
                                @endforeach
                            </select>
                            @error('payment_mode')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <!-- Payment Reference -->
                        <div class="col-md-4">
                            <label for="payment_reference" class="form-label fw-medium">
                                Payment Reference / UTR <span class="text-danger d-none" id="refRequiredStar">*</span>
                            </label>
                            <input type="text" name="payment_reference" id="payment_reference"
                                   class="form-control font-monospace @error('payment_reference') is-invalid @enderror"
                                   value="{{ old('payment_reference') }}" placeholder="UTR / Cheque / UPI Ref">
                            @error('payment_reference')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <!-- Payment Date -->
                        <div class="col-md-4">
                            <label for="payment_date" class="form-label fw-medium">Payment Date <span class="text-danger">*</span></label>
                            <input type="date" name="payment_date" id="payment_date"
                                   class="form-control @error('payment_date') is-invalid @enderror"
                                   value="{{ old('payment_date', date('Y-m-d')) }}" required>
                            @error('payment_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <!-- Remarks -->
                        <div class="col-12">
                            <label for="remarks" class="form-label fw-medium">Remarks / Narration</label>
                            <textarea name="remarks" id="remarks" rows="2" class="form-control @error('remarks') is-invalid @enderror" placeholder="Optional notes regarding this share allotment or payment...">{{ old('remarks') }}</textarea>
                            @error('remarks')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
                <div class="card-footer bg-white py-3 d-flex justify-content-end gap-2">
                    <a href="{{ route('admin.shares.index') }}" class="btn btn-outline-dark btn-sm">Cancel</a>
                    <button type="submit" class="btn btn-primary btn-sm" id="submitShareBtn">
                        <i class="bi bi-check2-circle me-1"></i> Record Share Purchase &amp; Issue Receipt
                    </button>
                </div>
            </div>
        </div>

        <!-- Live Calculation Summary Panel -->
        <div class="col-lg-4">
            <div class="card border">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold">Live Allocation Summary</h6>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Share Account</span>
                        <span class="fw-semibold font-monospace" id="sumAccount">—</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Purchase Type</span>
                        <span class="badge bg-light text-dark border" id="sumPurchaseType">INITIAL</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Current Balance</span>
                        <span class="fw-semibold num-tabular" id="sumCurrentShares">0 shares</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">New Shares</span>
                        <span class="fw-bold text-primary num-tabular" id="sumNewShares">5 shares</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Projected Balance</span>
                        <span class="fw-bold num-tabular" id="sumProjectedShares">5 shares</span>
                    </div>
                    <div class="d-flex justify-content-between pt-3">
                        <span class="fw-semibold">Payable Amount</span>
                        <span class="fs-5 fw-bold text-success num-tabular" id="sumAmount">₹500.00</span>
                    </div>
                    <div class="alert alert-warning small py-2 px-3 mt-3 mb-0 d-none" id="pendingInitialWarning">
                        <i class="bi bi-hourglass-split me-1"></i>
                        This shareholder already has a pending initial share purchase awaiting verification or approval.
                    </div>
                    <div class="alert alert-light border small mt-3 mb-0">
                        <strong>Governance Rules:</strong>
                        <ul class="mb-0 ps-3 mt-1">
                            <li>Face value: ₹100.00 per share.</li>
                            <li>Agent initial minimum: 5 shares (₹500).</li>
                            <li>Customer initial minimum: 1 share (₹100).</li>
                            <li>Additional purchases allowed from 1 share upward.</li>
                            <li>Digital certificate issued upon approval.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const sharePrice = 100;
    const holderTypeEl = document.getElementById('holder_type');
    const agentWrap = document.getElementById('agentSelectWrap');
    const custWrap = document.getElementById('customerSelectWrap');
    const agentSelect = document.getElementById('agent_holder_id');
    const custSelect = document.getElementById('customer_holder_id');
    const holderIdEl = document.getElementById('holder_id');
    const sharesInput = document.getElementById('shares_count');
    const amountDisplay = document.getElementById('calculated_amount_display');
    const minShareHint = document.getElementById('minShareHint');
    const paymentModeEl = document.getElementById('payment_mode');
    const refInput = document.getElementById('payment_reference');
    const refStar = document.getElementById('refRequiredStar');

    const sumAccount = document.getElementById('sumAccount');
    const sumPurchaseType = document.getElementById('sumPurchaseType');
    const sumCurrentShares = document.getElementById('sumCurrentShares');
    const sumNewShares = document.getElementById('sumNewShares');
    const sumProjectedShares = document.getElementById('sumProjectedShares');
    const sumAmount = document.getElementById('sumAmount');
    const pendingInitialWarning = document.getElementById('pendingInitialWarning');
    const hasOldShares = {{ old('shares_count') !== null ? 'true' : 'false' }};

    const formatINR = (num) => '₹' + Number(num || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function getActiveSelect() {
        return holderTypeEl.value === 'AGENT' ? agentSelect : custSelect;
    }

    function syncVisibility(adjustMin = true) {
        const isAgent = holderTypeEl.value === 'AGENT';
        agentWrap.classList.toggle('d-none', !isAgent);
        custWrap.classList.toggle('d-none', isAgent);
        agentSelect.required = isAgent;
        custSelect.required = !isAgent;
        const active = getActiveSelect();
        holderIdEl.value = active.value || '';
        updateSummary(adjustMin);
    }

    function syncPaymentRefRequired() {
        const needsRef = paymentModeEl.value !== 'CASH';
        refStar.classList.toggle('d-none', !needsRef);
        refInput.required = needsRef;
    }

    function updateSummary(adjustMinIfUntouched = false) {
        const active = getActiveSelect();
        const opt = active.options[active.selectedIndex];
        holderIdEl.value = active.value || '';

        const currentShares = opt && opt.value ? parseInt(opt.dataset.shares || '0', 10) : 0;
        const accountNo = opt && opt.value ? (opt.dataset.account || 'New Account') : '—';
        const hasPendingInitial = opt && opt.value && opt.dataset.pendingInitial === '1';
        const isInitial = currentShares === 0;
        const minRequired = isInitial ? (holderTypeEl.value === 'AGENT' ? 5 : 1) : 1;

        if (pendingInitialWarning) {
            pendingInitialWarning.classList.toggle('d-none', !hasPendingInitial);
        }

        if (adjustMinIfUntouched && (!sharesInput.dataset.userEdited || parseInt(sharesInput.value || '0', 10) < minRequired)) {
            sharesInput.value = minRequired;
        }
        sharesInput.min = minRequired;

        const newShares = Math.max(0, parseInt(sharesInput.value || '0', 10));
        const totalAmt = newShares * sharePrice;

        amountDisplay.value = formatINR(totalAmt);
        sumAccount.textContent = accountNo;
        sumPurchaseType.textContent = isInitial ? 'INITIAL' : 'ADDITIONAL';
        sumCurrentShares.textContent = currentShares.toLocaleString('en-IN') + ' shares';
        sumNewShares.textContent = newShares.toLocaleString('en-IN') + ' shares';
        sumProjectedShares.textContent = (currentShares + newShares).toLocaleString('en-IN') + ' shares';
        sumAmount.textContent = formatINR(totalAmt);

        if (isInitial) {
            minShareHint.textContent = `Minimum initial requirement for ${holderTypeEl.value === 'AGENT' ? 'Agents' : 'Customers'}: ${minRequired} ${minRequired === 1 ? 'share' : 'shares'} (${formatINR(minRequired * sharePrice)}).`;
        } else {
            minShareHint.textContent = 'Additional share purchase: minimum 1 share (₹100.00).';
        }
    }

    holderTypeEl.addEventListener('change', () => syncVisibility(true));
    agentSelect.addEventListener('change', () => updateSummary(true));
    custSelect.addEventListener('change', () => updateSummary(true));
    sharesInput.addEventListener('input', () => {
        sharesInput.dataset.userEdited = '1';
        updateSummary(false);
    });
    paymentModeEl.addEventListener('change', syncPaymentRefRequired);

    syncVisibility(!hasOldShares);
    syncPaymentRefRequired();
});
</script>
@endsection
