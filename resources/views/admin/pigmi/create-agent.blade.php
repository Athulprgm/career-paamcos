@extends('superadmin.layouts.app')

@section('page-title', 'Create New Pigmi Collection Agent')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Option B: Create New Collection Agent</h1>
        <div class="page-breadcrumb">Pigmi Collection / Dedicated Pigmi Agent with Pigmi-Only Permissions &amp; Generated Credentials</div>
    </div>
    <a href="{{ route('admin.pigmi.agents') }}" class="btn btn-outline-dark btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back to Pigmi Agents
    </a>
</div>

@include('admin.pigmi._nav')

<form method="POST" action="{{ route('admin.pigmi.agents.create-collection-agent.store') }}" class="card">
    @csrf
    <div class="card-body">
        <div class="alert alert-info small mb-4">
            <i class="bi bi-info-circle me-1"></i>
            Dedicated Collection Agents are created with <strong>Pigmi Collection permissions only</strong> and can sign in directly on the existing Flutter Mobile App.
        </div>

        <div class="row g-4">
            <div class="col-lg-6">
                <h6 class="fw-bold mb-3">1. Agent Details &amp; Login Credentials</h6>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Agent ID / Code</label>
                        <input type="text" name="agent_id" value="{{ old('agent_id', $suggestedAgentId) }}" class="form-control font-monospace @error('agent_id') is-invalid @enderror">
                        @error('agent_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Login Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required>
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Phone <span class="text-danger">*</span></label>
                        <input type="text" name="phone" value="{{ old('phone') }}" class="form-control @error('phone') is-invalid @enderror" required>
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Password (leave blank to auto-generate)</label>
                        <input type="text" name="password" value="{{ old('password') }}" class="form-control @error('password') is-invalid @enderror" placeholder="Auto-generated strong password (min 6 chars)">
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Branch</label>
                        <select name="branch_id" class="form-select">
                            <option value="">Free Field (Cross Branch)</option>
                            @foreach($branches as $br)
                                <option value="{{ $br->id }}" {{ old('branch_id') == $br->id ? 'selected' : '' }}>{{ $br->name }} ({{ $br->code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Place / Area</label>
                        <input type="text" name="place" value="{{ old('place') }}" class="form-control">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Joining Date</label>
                        <input type="date" name="joining_date" value="{{ old('joining_date', now()->toDateString()) }}" class="form-control">
                    </div>
                </div>

                <div class="form-check mt-3">
                    <input type="hidden" name="send_welcome_email" value="0">
                    <input class="form-check-input" type="checkbox" name="send_welcome_email" id="sendWelcomeEmail" value="1" {{ old('send_welcome_email', '1') == '1' ? 'checked' : '' }}>
                    <label class="form-check-label small" for="sendWelcomeEmail">Send welcome email with generated login credentials</label>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-4 mb-2">
                    <h6 class="fw-bold mb-0">2. Individual Collection Limits</h6>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="enable_limits" value="0">
                        <input class="form-check-input" type="checkbox" name="enable_limits" id="createEnableLimits" value="1" {{ old('enable_limits', '0') == '1' ? 'checked' : '' }}>
                        <label class="form-check-label small fw-semibold" for="createEnableLimits">ON / OFF</label>
                    </div>
                </div>
                <div id="createLimitsOffHint" class="small text-muted mb-3">Limits are <strong>OFF</strong> (Unlimited). Turn ON to set caps.</div>
                <div id="createLimitsFields" class="row g-3 d-none">
                    <div class="col-sm-6">
                        <label class="form-label">Per Transaction Limit (₹)</label>
                        <input type="number" step="0.01" min="0" name="per_transaction_limit" value="{{ old('per_transaction_limit') }}" class="form-control" placeholder="Unlimited (optional)">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Daily Collection Limit (₹)</label>
                        <input type="number" step="0.01" min="0" name="daily_collection_limit" value="{{ old('daily_collection_limit') }}" class="form-control" placeholder="Unlimited (optional)">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Monthly Collection Limit (₹)</label>
                        <input type="number" step="0.01" min="0" name="monthly_collection_limit" value="{{ old('monthly_collection_limit') }}" class="form-control" placeholder="Unlimited (optional)">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Daily Transaction Count Limit</label>
                        <input type="number" min="0" name="daily_transaction_limit" value="{{ old('daily_transaction_limit') }}" class="form-control" placeholder="Unlimited (optional)">
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <h6 class="fw-bold mb-3">3. Assign Pigmi Customers (Optional)</h6>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label mb-0">Default Pigmi Target Balance (₹)</label>
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="enable_target" value="0">
                            <input class="form-check-input" type="checkbox" name="enable_target" id="createEnableTarget" value="1" {{ old('enable_target', '0') == '1' ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="createEnableTarget">ON / OFF</label>
                        </div>
                    </div>
                    <div id="createTargetOffHint" class="small text-muted">Target is <strong>OFF</strong> (open-ended daily Pigmi).</div>
                    <div id="createTargetWrap" class="d-none mt-1">
                        <input type="number" step="0.01" min="0" name="default_target_amount" value="{{ old('default_target_amount') }}" class="form-control" placeholder="Enter target amount (₹)">
                    </div>
                </div>
                <div class="mb-2">
                    <input type="text" id="createAgentCustomerFilter" class="form-control form-control-sm" placeholder="Filter customers by name, code, or mobile...">
                </div>
                <div class="border rounded p-2" style="max-height: 390px; overflow-y: auto;">
                    @forelse($customers as $cust)
                        <label class="d-flex align-items-center justify-content-between p-2 border-bottom small cursor-pointer create-agent-customer-row"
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
        <button type="submit" class="btn btn-primary"><i class="bi bi-person-plus me-1"></i> Create Collection Agent</button>
    </div>
</form>

<script>
function syncCreateAgentToggles() {
    var limToggle = document.getElementById('createEnableLimits');
    var limFields = document.getElementById('createLimitsFields');
    var limHint = document.getElementById('createLimitsOffHint');
    if (limToggle && limFields && limHint) {
        limFields.classList.toggle('d-none', !limToggle.checked);
        limHint.classList.toggle('d-none', limToggle.checked);
    }
    var tgtToggle = document.getElementById('createEnableTarget');
    var tgtWrap = document.getElementById('createTargetWrap');
    var tgtHint = document.getElementById('createTargetOffHint');
    if (tgtToggle && tgtWrap && tgtHint) {
        tgtWrap.classList.toggle('d-none', !tgtToggle.checked);
        tgtHint.classList.toggle('d-none', tgtToggle.checked);
    }
}
document.getElementById('createEnableLimits')?.addEventListener('change', syncCreateAgentToggles);
document.getElementById('createEnableTarget')?.addEventListener('change', syncCreateAgentToggles);
syncCreateAgentToggles();

document.getElementById('createAgentCustomerFilter')?.addEventListener('input', function() {
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('.create-agent-customer-row').forEach(function(row) {
        row.style.display = !q || (row.dataset.search || '').includes(q) ? '' : 'none';
    });
});
</script>
@endsection
