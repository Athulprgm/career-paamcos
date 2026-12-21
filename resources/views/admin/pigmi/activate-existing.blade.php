@extends('superadmin.layouts.app')

@section('page-title', 'Activate Existing Agent for Pigmi')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Option A: Activate Existing Agent</h1>
        <div class="page-breadcrumb">Pigmi Collection / Enable Existing Agents, Configure Limits &amp; Assign Customers</div>
    </div>
    <a href="{{ route('admin.pigmi.agents') }}" class="btn btn-outline-dark btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back to Pigmi Agents
    </a>
</div>

@include('admin.pigmi._nav')

<form method="POST" action="{{ route('admin.pigmi.agents.activate-existing.store') }}" class="card">
    @csrf
    <div class="card-body">
        <div class="row g-4">
            <div class="col-lg-6">
                <h6 class="fw-bold mb-3">1. Select Existing Agent</h6>
                <div class="mb-3">
                    <label class="form-label">Existing Active Agent <span class="text-danger">*</span></label>
                    <select name="agent_id" id="existingAgentSelect" class="form-select" required>
                        <option value="">Choose an existing agent...</option>
                        @foreach($existingAgents as $ag)
                            <option value="{{ $ag->id }}"
                                data-enabled="{{ $ag->pigmiSetting?->is_pigmi_enabled ? '1' : '0' }}"
                                data-pertxn="{{ $ag->pigmiSetting?->per_transaction_limit ?? 5000 }}"
                                data-daily="{{ $ag->pigmiSetting?->daily_collection_limit ?? 50000 }}"
                                data-monthly="{{ $ag->pigmiSetting?->monthly_collection_limit ?? 1000000 }}"
                                data-txncount="{{ $ag->pigmiSetting?->daily_transaction_limit ?? 50 }}"
                                {{ (old('agent_id', $selectedAgent?->id) == $ag->id) ? 'selected' : '' }}>
                                {{ $ag->name }} ({{ $ag->agent_id }}) — {{ $ag->branch?->name ?? 'Free Field' }}
                                {{ $ag->pigmiSetting?->is_pigmi_enabled ? '[Already Enabled]' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">Existing agents keep their current login credentials and full portal access, plus Pigmi Collection.</div>
                </div>

                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="is_pigmi_enabled" value="0">
                    <input class="form-check-input" type="checkbox" name="is_pigmi_enabled" id="isPigmiEnabled" value="1" {{ old('is_pigmi_enabled', $selectedAgent?->pigmiSetting?->is_pigmi_enabled ?? true) ? 'checked' : '' }}>
                    <label class="form-check-label fw-semibold" for="isPigmiEnabled">Enable Pigmi Collection Permission</label>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-4 mb-2">
                    <h6 class="fw-bold mb-0">2. Individual Collection Limits</h6>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="enable_limits" value="0">
                        <input class="form-check-input" type="checkbox" name="enable_limits" id="activateEnableLimits" value="1"
                               {{ old('enable_limits', ($selectedAgent?->pigmiSetting && ($selectedAgent->pigmiSetting->per_transaction_limit !== null || $selectedAgent->pigmiSetting->daily_collection_limit !== null || $selectedAgent->pigmiSetting->monthly_collection_limit !== null || $selectedAgent->pigmiSetting->daily_transaction_limit !== null)) ? '1' : '0') == '1' ? 'checked' : '' }}>
                        <label class="form-check-label small fw-semibold" for="activateEnableLimits">ON / OFF</label>
                    </div>
                </div>
                <div id="activateLimitsOffHint" class="small text-muted mb-3">Limits are <strong>OFF</strong> (Unlimited). Turn ON to set caps.</div>
                <div id="activateLimitsFields" class="row g-3 d-none">
                    <div class="col-sm-6">
                        <label class="form-label">Per Transaction Limit (₹)</label>
                        <input type="number" step="0.01" min="0" name="per_transaction_limit" id="perTxnInput" value="{{ old('per_transaction_limit') }}" class="form-control" placeholder="Unlimited (optional)">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Daily Collection Limit (₹)</label>
                        <input type="number" step="0.01" min="0" name="daily_collection_limit" id="dailyInput" value="{{ old('daily_collection_limit') }}" class="form-control" placeholder="Unlimited (optional)">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Monthly Collection Limit (₹)</label>
                        <input type="number" step="0.01" min="0" name="monthly_collection_limit" id="monthlyInput" value="{{ old('monthly_collection_limit') }}" class="form-control" placeholder="Unlimited (optional)">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Daily Transaction Count Limit</label>
                        <input type="number" min="0" name="daily_transaction_limit" id="txnCountInput" value="{{ old('daily_transaction_limit') }}" class="form-control" placeholder="Unlimited (optional)">
                    </div>
                </div>

                <div class="mt-3">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" rows="2" class="form-control" placeholder="Optional activation notes">{{ old('notes') }}</textarea>
                </div>
            </div>

            <div class="col-lg-6">
                <h6 class="fw-bold mb-3">3. Assign Pigmi Customers (Optional)</h6>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label mb-0">Default Pigmi Target Balance (₹)</label>
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="enable_target" value="0">
                            <input class="form-check-input" type="checkbox" name="enable_target" id="activateEnableTarget" value="1" {{ old('enable_target', '0') == '1' ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="activateEnableTarget">ON / OFF</label>
                        </div>
                    </div>
                    <div id="activateTargetOffHint" class="small text-muted">Target is <strong>OFF</strong> (open-ended daily Pigmi).</div>
                    <div id="activateTargetWrap" class="d-none mt-1">
                        <input type="number" step="0.01" min="0" name="default_target_amount" value="{{ old('default_target_amount') }}" class="form-control" placeholder="Enter target amount (₹)">
                    </div>
                </div>
                <div class="mb-2">
                    <input type="text" id="customerFilterInput" class="form-control form-control-sm" placeholder="Filter customers by name, code, or mobile...">
                </div>
                <div class="border rounded p-2" id="customerCheckboxList" style="max-height: 320px; overflow-y: auto;">
                    @forelse($customers as $cust)
                        <label class="d-flex align-items-center justify-content-between p-2 border-bottom small cursor-pointer customer-assign-row"
                               data-search="{{ strtolower($cust->name.' '.$cust->customer_number.' '.$cust->mobile) }}">
                            <span class="d-flex align-items-center gap-2">
                                <input type="checkbox" name="customer_ids[]" value="{{ $cust->id }}" class="form-check-input mt-0" {{ in_array($cust->id, old('customer_ids', [])) ? 'checked' : '' }}>
                                <span>
                                    <strong>{{ $cust->name }}</strong>
                                    <span class="text-muted font-monospace">({{ $cust->customer_number }})</span>
                                    @if($cust->pigmiAccount)
                                        <span class="badge bg-light text-dark border ms-1">{{ $cust->pigmiAccount->pigmi_account_number }}</span>
                                    @endif
                                </span>
                            </span>
                            <span class="text-muted">{{ $cust->mobile }}</span>
                        </label>
                    @empty
                        <div class="p-3 text-muted small text-center">No active customers available.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white d-flex justify-content-end gap-2">
        <a href="{{ route('admin.pigmi.agents') }}" class="btn btn-light">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Save &amp; Activate Agent</button>
    </div>
</form>

<script>
function syncActivateToggles() {
    var limToggle = document.getElementById('activateEnableLimits');
    var limFields = document.getElementById('activateLimitsFields');
    var limHint = document.getElementById('activateLimitsOffHint');
    if (limToggle && limFields && limHint) {
        limFields.classList.toggle('d-none', !limToggle.checked);
        limHint.classList.toggle('d-none', limToggle.checked);
    }
    var tgtToggle = document.getElementById('activateEnableTarget');
    var tgtWrap = document.getElementById('activateTargetWrap');
    var tgtHint = document.getElementById('activateTargetOffHint');
    if (tgtToggle && tgtWrap && tgtHint) {
        tgtWrap.classList.toggle('d-none', !tgtToggle.checked);
        tgtHint.classList.toggle('d-none', tgtToggle.checked);
    }
}
document.getElementById('activateEnableLimits')?.addEventListener('change', syncActivateToggles);
document.getElementById('activateEnableTarget')?.addEventListener('change', syncActivateToggles);
syncActivateToggles();

document.getElementById('existingAgentSelect')?.addEventListener('change', function() {
    const opt = this.options[this.selectedIndex];
    if (!opt || !opt.value) return;
    document.getElementById('perTxnInput').value = opt.dataset.pertxn || '';
    document.getElementById('dailyInput').value = opt.dataset.daily || '';
    document.getElementById('monthlyInput').value = opt.dataset.monthly || '';
    document.getElementById('txnCountInput').value = opt.dataset.txncount || '';
    var hasLimits = Boolean(opt.dataset.pertxn || opt.dataset.daily || opt.dataset.monthly || opt.dataset.txncount);
    var limToggle = document.getElementById('activateEnableLimits');
    if (limToggle) {
        limToggle.checked = hasLimits;
        syncActivateToggles();
    }
});

document.getElementById('customerFilterInput')?.addEventListener('input', function() {
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('.customer-assign-row').forEach(function(row) {
        row.style.display = !q || (row.dataset.search || '').includes(q) ? '' : 'none';
    });
});
</script>
@endsection
