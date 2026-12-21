@extends('superadmin.layouts.app')

@section('page-title', 'Rank Targets & Policy')

@section('content')
<div class="mb-3">
    <h1 class="h4 fw-bold text-dark mb-1">Rank-wise Targets &amp; Composition Policy</h1>
    <p class="text-muted small mb-0">
        Configure mandatory FD/RD composition, RD calculation basis, personal/downline contribution scope, carry-forward behavior, and versioned rank promotion targets.
    </p>
</div>

@include('superadmin.promotion-management._nav')

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show py-2 small" role="alert">
    <i class="bi bi-check-circle-fill me-1"></i>{{ session('success') }}
    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
</div>
@endif
@if($errors->any())
<div class="alert alert-danger py-2 small"><ul class="mb-0">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul></div>
@endif

<div class="card border mb-4">
    <div class="card-header bg-white py-2 fw-semibold small">Global Promotion Calculation Policy</div>
    <div class="card-body">
        <form method="POST" action="{{ route('superadmin.promotion-management.policy.update') }}" class="row g-3">
            @csrf
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Mandatory FD %</label>
                <input type="number" step="0.01" min="0" max="100" name="mandatory_fd_percentage" class="form-control form-control-sm" value="{{ $policy['mandatory_fd_percentage'] }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Mandatory RD %</label>
                <input type="number" step="0.01" min="0" max="100" name="mandatory_rd_percentage" class="form-control form-control-sm" value="{{ $policy['mandatory_rd_percentage'] }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Ratio Basis</label>
                <select name="composition_basis" class="form-select form-select-sm">
                    <option value="weighted" {{ $policy['composition_basis'] === 'weighted' ? 'selected' : '' }}>Weighted Credit</option>
                    <option value="actual" {{ $policy['composition_basis'] === 'actual' ? 'selected' : '' }}>Actual Deposit</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Ratio Mode</label>
                <select name="composition_mode" class="form-select form-select-sm">
                    <option value="minimum" {{ $policy['composition_mode'] === 'minimum' ? 'selected' : '' }}>Minimum Required</option>
                    <option value="exact" {{ $policy['composition_mode'] === 'exact' ? 'selected' : '' }}>Exact Composition</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">RD Calculation Basis</label>
                <select name="rd_calculation_basis" class="form-select form-select-sm">
                    <option value="contracted_amount" {{ $policy['rd_calculation_basis'] === 'contracted_amount' ? 'selected' : '' }}>Contracted Deposit</option>
                    <option value="verified_installments" {{ $policy['rd_calculation_basis'] === 'verified_installments' ? 'selected' : '' }}>Verified Installments</option>
                    <option value="total_installment_schedule" {{ $policy['rd_calculation_basis'] === 'total_installment_schedule' ? 'selected' : '' }}>Installment Schedule Total</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Contribution Scope</label>
                <select name="contribution_scope" class="form-select form-select-sm">
                    <option value="both" {{ $policy['contribution_scope'] === 'both' ? 'selected' : '' }}>Personal + Downline</option>
                    <option value="personal" {{ $policy['contribution_scope'] === 'personal' ? 'selected' : '' }}>Personal Only</option>
                    <option value="downline" {{ $policy['contribution_scope'] === 'downline' ? 'selected' : '' }}>Downline Only</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Downline Max Depth</label>
                <input type="number" min="1" max="20" name="downline_max_depth" class="form-control form-control-sm" value="{{ $policy['downline_max_depth'] }}" placeholder="Unlimited">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Carry Forward</label>
                <select name="carry_forward_mode" class="form-select form-select-sm">
                    <option value="full" {{ $policy['carry_forward_mode'] === 'full' ? 'selected' : '' }}>Full Cumulative</option>
                    <option value="excess_only" {{ $policy['carry_forward_mode'] === 'excess_only' ? 'selected' : '' }}>Excess Over Target</option>
                    <option value="none" {{ $policy['carry_forward_mode'] === 'none' ? 'selected' : '' }}>Reset After Promotion</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Post-Promotion Reversal Policy</label>
                <select name="post_promotion_reversal_policy" class="form-select form-select-sm">
                    <option value="manual_review" {{ $policy['post_promotion_reversal_policy'] === 'manual_review' ? 'selected' : '' }}>Manual Review (No Auto Downgrade)</option>
                    <option value="flag_only" {{ $policy['post_promotion_reversal_policy'] === 'flag_only' ? 'selected' : '' }}>Flag Only</option>
                    <option value="deduct_next_cycle" {{ $policy['post_promotion_reversal_policy'] === 'deduct_next_cycle' ? 'selected' : '' }}>Deduct Next Cycle (Upon Review)</option>
                </select>
            </div>
            <div class="col-md-5 d-flex flex-wrap align-items-end gap-3 pb-1">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="composition_enabled" value="1" id="compEnabled" {{ $policy['composition_enabled'] ? 'checked' : '' }}>
                    <label class="form-check-label small" for="compEnabled">Enable FD/RD Composition</label>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="require_payment_verification" value="1" id="reqPayVer" {{ $policy['require_payment_verification'] ? 'checked' : '' }}>
                    <label class="form-check-label small" for="reqPayVer">Require Payment Verification</label>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="require_converted_lead" value="1" id="reqLead" {{ $policy['require_converted_lead'] ? 'checked' : '' }}>
                    <label class="form-check-label small" for="reqLead">Require Converted Lead</label>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="auto_promotion_enabled" value="1" id="autoPromo" {{ $policy['auto_promotion_enabled'] ? 'checked' : '' }}>
                    <label class="form-check-label small" for="autoPromo">Enable Automatic Promotion</label>
                </div>
            </div>
            <div class="col-12 text-end">
                <button type="submit" class="btn btn-primary btn-sm px-4">Save Policy Settings</button>
            </div>
        </form>
    </div>
</div>

<div class="card border mb-4">
    <div class="card-header bg-white py-2 fw-semibold small">Active Rank-wise Promotion Targets (All 12 Ranks from Database)</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Transition</th><th>Ver.</th><th class="text-end">Required Target</th><th>FD / RD</th><th>Basis / Mode</th><th>Scope</th><th>RD Basis</th><th>Carry Forward</th><th>Auto</th><th>Effective</th></tr>
            </thead>
            <tbody>
                @forelse($rankTargets as $t)
                <tr>
                    <td class="fw-semibold">L{{ $t->fromRank?->level }} {{ $t->fromRank?->name }} &rarr; L{{ $t->toRank?->level }} {{ $t->toRank?->name }}</td>
                    <td>v{{ $t->rule_version }}</td>
                    <td class="text-end fw-semibold">₹{{ number_format((float) $t->required_promotion_target, 2) }}</td>
                    <td>{{ $t->composition_enabled ? "{$t->mandatory_fd_percentage}% / {$t->mandatory_rd_percentage}%" : 'Off' }}</td>
                    <td>{{ $t->composition_basis }} / {{ $t->composition_mode }}</td>
                    <td>{{ $t->contribution_scope }}{{ $t->downline_max_depth ? " (≤{$t->downline_max_depth})" : '' }}</td>
                    <td>{{ str_replace('_', ' ', $t->rd_calculation_basis) }}</td>
                    <td>{{ $t->carry_forward_mode }}</td>
                    <td><span class="badge {{ $t->auto_promote ? 'bg-warning text-dark' : 'bg-secondary' }}">{{ $t->auto_promote ? 'Auto' : 'Manual' }}</span></td>
                    <td>{{ $t->effective_from?->format('d M Y') ?? '—' }}</td>
                </tr>
                @empty
                <tr><td colspan="10" class="text-center text-muted py-3">No versioned rank targets found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card border">
    <div class="card-header bg-white py-2 fw-semibold small">Create New Versioned Rank Target</div>
    <div class="card-body">
        <form method="POST" action="{{ route('superadmin.promotion-management.targets.store') }}" class="row g-3">
            @csrf
            <div class="col-md-3">
                <label class="form-label small fw-semibold">From Rank</label>
                <select name="from_rank_id" class="form-select form-select-sm" required>
                    @foreach($ranks as $r)
                        <option value="{{ $r->id }}">L{{ $r->level ?? $r->sort_order }} — {{ $r->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">To Rank</label>
                <select name="to_rank_id" class="form-select form-select-sm" required>
                    @foreach($ranks as $r)
                        <option value="{{ $r->id }}" {{ ($r->level ?? 0) === 2 ? 'selected' : '' }}>L{{ $r->level ?? $r->sort_order }} — {{ $r->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Financial Year</label>
                <select name="financial_year_id" class="form-select form-select-sm">
                    <option value="">Global</option>
                    @foreach($financialYears as $fy)
                        <option value="{{ $fy->id }}">{{ $fy->code }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Target Amount (₹)</label>
                <input type="number" step="0.01" min="0" name="required_promotion_target" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Effective From</label>
                <input type="date" name="effective_from" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">FD %</label>
                <input type="number" step="0.01" name="mandatory_fd_percentage" class="form-control form-control-sm" value="90.00" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">RD %</label>
                <input type="number" step="0.01" name="mandatory_rd_percentage" class="form-control form-control-sm" value="10.00" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Basis</label>
                <select name="composition_basis" class="form-select form-select-sm">
                    <option value="weighted">Weighted</option>
                    <option value="actual">Actual</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Mode</label>
                <select name="composition_mode" class="form-select form-select-sm">
                    <option value="minimum">Minimum</option>
                    <option value="exact">Exact</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">RD Basis</label>
                <select name="rd_calculation_basis" class="form-select form-select-sm">
                    <option value="contracted_amount">Contracted</option>
                    <option value="verified_installments">Verified Inst.</option>
                    <option value="total_installment_schedule">Schedule Total</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Scope</label>
                <select name="contribution_scope" class="form-select form-select-sm">
                    <option value="both">Both</option>
                    <option value="personal">Personal</option>
                    <option value="downline">Downline</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Period</label>
                <select name="target_period" class="form-select form-select-sm">
                    <option value="all_time">All Time</option>
                    <option value="financial_year">Financial Year</option>
                    <option value="calendar_year">Calendar Year</option>
                    <option value="current_month">Current Month</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Carry Forward</label>
                <select name="carry_forward_mode" class="form-select form-select-sm">
                    <option value="full">Full</option>
                    <option value="excess_only">Excess Only</option>
                    <option value="none">None</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Specific Levels</label>
                <input type="text" name="downline_levels" class="form-control form-control-sm" placeholder="e.g. 1,2">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Reversal Policy</label>
                <select name="post_promotion_reversal_policy" class="form-select form-select-sm">
                    <option value="manual_review">Manual Review</option>
                    <option value="flag_only">Flag Only</option>
                    <option value="deduct_next_cycle">Deduct Next</option>
                </select>
            </div>
            <div class="col-md-4 d-flex align-items-end gap-3 pb-1">
                <div class="form-check"><input class="form-check-input" type="checkbox" name="composition_enabled" value="1" checked id="rtComp"><label class="form-check-label small" for="rtComp">Comp On</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="require_payment_verification" value="1" checked id="rtPay"><label class="form-check-label small" for="rtPay">Verify Pay</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="require_converted_lead" value="1" id="rtLead"><label class="form-check-label small" for="rtLead">Req Lead</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="auto_promote" value="1" id="rtAuto"><label class="form-check-label small" for="rtAuto">Auto</label></div>
            </div>
            <div class="col-md-9">
                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Version change reason / notes...">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary btn-sm w-100">Create Target Version</button>
            </div>
        </form>
    </div>
</div>
@endsection
