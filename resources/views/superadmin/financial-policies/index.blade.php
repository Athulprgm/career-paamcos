@extends('superadmin.layouts.app')

@section('page-title', 'Closure & Penalty Rules')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Closure &amp; Penalty Rules</h1>
        <div class="page-breadcrumb">Deposit Settings / Early Closure &amp; RD Late Fees</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newPreclosurePolicyModal">
            <i class="bi bi-plus-lg me-1"></i> Add Pre-Closure Rule
        </button>
        <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#newPenaltyPolicyModal">
            <i class="bi bi-sliders me-1"></i> Update RD Late Fee
        </button>
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger small mb-4" role="alert">
        <strong>The rule was not saved.</strong>
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="alert alert-light border small text-muted mb-4">
    <i class="bi bi-info-circle text-primary me-1"></i>
    Changes apply only to <strong>new deposits</strong> opened from the chosen start date. Existing deposits automatically keep their original rules.
</div>

<!-- Simple Category Tabs -->
<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="{{ route('superadmin.financial-policies.index') }}" class="btn btn-sm {{ $categoryFilter === '' ? 'btn-dark' : 'btn-outline-dark' }}">All</a>
    <a href="{{ route('superadmin.financial-policies.index', ['category' => 'FD']) }}" class="btn btn-sm {{ $categoryFilter === 'FD' ? 'btn-primary' : 'btn-outline-dark' }}">Fixed Deposit (FD)</a>
    <a href="{{ route('superadmin.financial-policies.index', ['category' => 'RD']) }}" class="btn btn-sm {{ $categoryFilter === 'RD' ? 'btn-success' : 'btn-outline-dark' }}">Recurring Deposit (RD)</a>
    <a href="{{ route('superadmin.financial-policies.index', ['category' => 'DD']) }}" class="btn btn-sm {{ $categoryFilter === 'DD' ? 'btn-warning text-dark' : 'btn-outline-dark' }}">Daily / Pigmy (DD)</a>
</div>

<!-- Early Closure Rules Table -->
<div class="card border mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold">Early Closure Rules</h6>
        <span class="badge bg-light text-dark border">{{ $preclosurePolicies->count() }} {{ Str::plural('Rule', $preclosurePolicies->count()) }}</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 text-nowrap small">
                <thead class="table-light">
                    <tr>
                        <th>Deposit Type</th>
                        <th>Plan Duration</th>
                        <th>Minimum Period</th>
                        <th>If Closed Early</th>
                        <th>After Minimum Period</th>
                        <th>Effective From</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($preclosurePolicies as $policy)
                        <tr>
                            <td>
                                <span class="badge {{ $policy->scheme_category === 'FD' ? 'bg-primary-subtle text-primary' : ($policy->scheme_category === 'RD' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-dark') }} border">
                                    {{ $policy->scheme_category === 'FD' ? 'Fixed Deposit (FD)' : ($policy->scheme_category === 'RD' ? 'Recurring Deposit (RD)' : 'Daily / Pigmy (DD)') }}
                                </span>
                                @if($policy->scheme)
                                    <div class="text-muted" style="font-size:0.72rem;">Only {{ $policy->scheme->name }}</div>
                                @endif
                            </td>
                            <td class="fw-semibold">{{ $policy->tenure_years }} {{ Str::plural('Year', $policy->tenure_years) }}</td>
                            <td class="fw-semibold">{{ $policy->holding_period_months }} Months</td>
                            <td class="text-danger fw-semibold">
                                {{ number_format((float) $policy->pre_eligibility_deduction_percent, 2) }}% deducted
                            </td>
                            <td>
                                @if($policy->eligible_payout_mode === \App\Models\DepositPreclosurePolicy::PAYOUT_PRINCIPAL_ONLY)
                                    <span class="badge bg-secondary-subtle text-dark border">Principal only (0% interest)</span>
                                @else
                                    <span class="text-success fw-bold">{{ number_format((float) $policy->eligible_interest_rate, 2) }}% interest</span>
                                @endif
                            </td>
                            <td class="text-muted">
                                {{ $policy->effective_from?->format('d M Y') }}
                                @if($policy->effective_to)
                                    &rarr; {{ $policy->effective_to->format('d M Y') }}
                                @endif
                                <span class="badge bg-light text-muted border ms-1">v{{ $policy->policy_version }}</span>
                            </td>
                            <td>
                                <span class="{{ $policy->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $policy->is_active ? 'ACTIVE' : 'INACTIVE' }}</span>
                            </td>
                            <td class="text-end">
                                <form action="{{ route('superadmin.financial-policies.preclosure.toggle', $policy) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-secondary btn-sm py-0 px-2">
                                        {{ $policy->is_active ? 'Disable' : 'Enable' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted">No early closure rules found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- RD Late Fee Rules Table -->
<div class="card border">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold">RD Late Installment Fee Rules</h6>
        <span class="badge bg-light text-dark border">{{ $penaltyPolicies->count() }} {{ Str::plural('Rule', $penaltyPolicies->count()) }}</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 text-nowrap small">
                <thead class="table-light">
                    <tr>
                        <th>Applies To</th>
                        <th>Free Grace Period</th>
                        <th>Late Fee</th>
                        <th>Charged On</th>
                        <th>Effective From</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($penaltyPolicies as $pp)
                        <tr>
                            <td class="fw-semibold">{{ $pp->scheme ? $pp->scheme->name : 'All RD Schemes' }}</td>
                            <td>
                                <strong>{{ $pp->grace_period_days }} Days</strong>
                                <span class="text-muted">(fee starts Day {{ $pp->grace_period_days + 1 }})</span>
                            </td>
                            <td class="text-danger fw-bold">{{ number_format((float) $pp->penalty_percent, 2) }}% one-time</td>
                            <td class="text-muted">{{ $pp->calculation_base === 'UNPAID_SHORTFALL' ? 'Unpaid amount' : 'Full installment' }}</td>
                            <td class="text-muted">
                                {{ $pp->effective_from?->format('d M Y') }}
                                @if($pp->effective_to)
                                    &rarr; {{ $pp->effective_to->format('d M Y') }}
                                @endif
                                <span class="badge bg-light text-muted border ms-1">v{{ $pp->policy_version }}</span>
                            </td>
                            <td>
                                <span class="{{ $pp->is_active ? 'badge-active' : 'badge-inactive' }}">{{ $pp->is_active ? 'ACTIVE' : 'INACTIVE' }}</span>
                            </td>
                            <td class="text-end">
                                <form action="{{ route('superadmin.financial-policies.penalty.toggle', $pp) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-secondary btn-sm py-0 px-2">
                                        {{ $pp->is_active ? 'Disable' : 'Enable' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">No RD late fee rules found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: Add Pre-Closure Rule -->
<div class="modal fade" id="newPreclosurePolicyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="{{ route('superadmin.financial-policies.preclosure.store') }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Add Early Closure Rule</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 small">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Deposit Type <span class="text-danger">*</span></label>
                        <select name="scheme_category" class="form-select form-select-sm" required>
                            <option value="FD">Fixed Deposit (FD)</option>
                            <option value="RD">Recurring Deposit (RD)</option>
                            <option value="DD">Daily / Pigmy (DD)</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Plan Duration (Years) <span class="text-danger">*</span></label>
                        <input type="number" name="tenure_years" min="1" max="20" value="1" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Minimum Period (Months) <span class="text-danger">*</span></label>
                        <input type="number" name="holding_period_months" min="0" max="240" value="6" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Deduction if Closed Early (%) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0" max="50" name="pre_eligibility_deduction_percent" value="2.00" class="form-control form-control-sm" required>
                        <div class="form-text">Before minimum period</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">After Minimum Period <span class="text-danger">*</span></label>
                        <select name="eligible_payout_mode" id="modal_payout_mode" class="form-select form-select-sm" required onchange="syncPolicyPayoutMode()">
                            <option value="SIMPLE_INTEREST">Pay Interest</option>
                            <option value="PRINCIPAL_ONLY">Return Principal Only (0%)</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Early Closure Interest (%) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0" max="30" name="eligible_interest_rate" id="modal_eligible_rate" value="5.00" class="form-control form-control-sm" required>
                        <div class="form-text">After minimum period</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Apply From Date <span class="text-danger">*</span></label>
                        <input type="date" name="effective_from" value="{{ date('Y-m-d') }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Specific Scheme (Optional)</label>
                        <select name="deposit_scheme_id" class="form-select form-select-sm">
                            <option value="">All schemes in this type</option>
                            @foreach($schemes as $s)
                                <option value="{{ $s->id }}">{{ $s->code }} — {{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">End Date (Optional)</label>
                        <input type="date" name="effective_to" class="form-control form-control-sm">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Note (Optional)</label>
                        <textarea name="notes" rows="2" class="form-control form-control-sm" placeholder="Short note about this rule change..."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Save Rule</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Update RD Late Fee -->
<div class="modal fade" id="newPenaltyPolicyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form action="{{ route('superadmin.financial-policies.penalty.store') }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Update RD Late Fee Rule</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 small">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Free Grace Period (Days) <span class="text-danger">*</span></label>
                        <input type="number" name="grace_period_days" min="0" max="90" value="15" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Late Fee (%) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0" max="25" name="penalty_percent" value="2.00" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Charged On <span class="text-danger">*</span></label>
                        <select name="calculation_base" class="form-select form-select-sm" required>
                            <option value="UNPAID_SHORTFALL">Unpaid amount only</option>
                            <option value="INSTALLMENT_DUE">Full installment amount</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Apply From Date <span class="text-danger">*</span></label>
                        <input type="date" name="effective_from" value="{{ date('Y-m-d') }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Specific RD Scheme (Optional)</label>
                        <select name="deposit_scheme_id" class="form-select form-select-sm">
                            <option value="">All RD Schemes</option>
                            @foreach($schemes->where('scheme_type', 'RD') as $s)
                                <option value="{{ $s->id }}">{{ $s->code }} — {{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Note (Optional)</label>
                        <textarea name="notes" rows="2" class="form-control form-control-sm" placeholder="Short note about this update..."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-dark btn-sm">Save Late Fee Rule</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
function syncPolicyPayoutMode() {
    const modeEl = document.getElementById('modal_payout_mode');
    const rateEl = document.getElementById('modal_eligible_rate');
    if (!modeEl || !rateEl) return;

    if (modeEl.value === 'PRINCIPAL_ONLY') {
        rateEl.value = '0.00';
        rateEl.readOnly = true;
        rateEl.classList.add('bg-light');
    } else {
        rateEl.readOnly = false;
        rateEl.classList.remove('bg-light');
    }
}
document.addEventListener('DOMContentLoaded', syncPolicyPayoutMode);
</script>
@endpush
