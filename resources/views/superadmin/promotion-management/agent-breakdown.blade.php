@extends('superadmin.layouts.app')

@section('page-title', 'Promotion Breakdown — ' . $agent->name)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h4 fw-bold text-dark mb-1">{{ $agent->name }} — Promotion Breakdown</h1>
        <p class="text-muted small mb-0">
            {{ $agent->member_code ?? $agent->agent_id }} &middot; {{ $agent->branch?->name ?? 'Free Field' }} &middot;
            Rule v{{ $progressPayload['rule_version'] }} &middot; Period: {{ $progressPayload['period_key'] }}
        </p>
    </div>
    <div class="d-flex gap-2">
        <form method="POST" action="{{ route('superadmin.promotion-management.agents.recalculate', $agent) }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-arrow-repeat me-1"></i>Sync &amp; Recalculate
            </button>
        </form>
        @if($pendingRequest)
        <a href="{{ route('admin.career.requests.show', $pendingRequest) }}" class="btn btn-success btn-sm">Review Pending Request</a>
        @endif
        <a href="{{ route('superadmin.promotion-management.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
</div>

@include('superadmin.promotion-management._nav')

@if(session('success'))
<div class="alert alert-success py-2 small">{{ session('success') }}</div>
@endif
@if($errors->any())
<div class="alert alert-danger py-2 small"><ul class="mb-0">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul></div>
@endif

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="card border h-100"><div class="card-body py-3">
        <div class="text-muted small">Current &rarr; Next</div>
        <div class="fw-bold">{{ $progressPayload['current_rank']['name'] ?? '—' }} &rarr; {{ $progressPayload['next_rank']['name'] ?? 'Max Rank' }}</div>
        <div class="small mt-1"><span class="badge {{ $progressPayload['is_eligible'] ? 'bg-success' : 'bg-secondary' }}">{{ strtoupper(str_replace('_', ' ', $progressPayload['eligibility_status'])) }}</span></div>
    </div></div></div>
    <div class="col-md-3"><div class="card border h-100"><div class="card-body py-3">
        <div class="text-muted small">Weighted Achieved / Target</div>
        <div class="h5 fw-bold mb-0">₹{{ number_format($progressPayload['total_achieved_amount'], 2) }}</div>
        <div class="small text-muted">of ₹{{ number_format($progressPayload['required_target_amount'], 2) }} ({{ number_format($progressPayload['progress_percentage'], 2) }}%)</div>
    </div></div></div>
    <div class="col-md-3"><div class="card border h-100"><div class="card-body py-3">
        <div class="text-muted small">FD / RD Qualification</div>
        <div class="small">FD: <strong>₹{{ number_format($progressPayload['composition']['fd_weighted_amount'], 2) }}</strong> / ₹{{ number_format($progressPayload['composition']['fd_required_amount'], 2) }}</div>
        <div class="small">RD: <strong>₹{{ number_format($progressPayload['composition']['rd_weighted_amount'], 2) }}</strong> / ₹{{ number_format($progressPayload['composition']['rd_required_amount'], 2) }}</div>
    </div></div></div>
    <div class="col-md-3"><div class="card border h-100"><div class="card-body py-3">
        <div class="text-muted small">Personal / Team / Adjustments</div>
        <div class="small">Personal: ₹{{ number_format($progressPayload['personal_contribution'], 2) }}</div>
        <div class="small">Downline: ₹{{ number_format($progressPayload['downline_contribution'], 2) }} &middot; Adj: ₹{{ number_format($progressPayload['manual_adjustment_amount'], 2) }}</div>
    </div></div></div>
</div>

@if(!empty($progressPayload['pending_requirements']))
<div class="alert alert-warning py-2 small mb-4">
    <strong>Pending Requirements:</strong>
    <ul class="mb-0 mt-1">@foreach($progressPayload['pending_requirements'] as $req)<li>{{ $req }}</li>@endforeach</ul>
</div>
@endif

<div class="card border mb-4">
    <div class="card-header bg-white py-2 fw-semibold small">Lead-wise Promotion Contributions</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Customer / Lead</th>
                    <th>Deposit / Scheme</th>
                    <th>Source / Type</th>
                    <th class="text-end">Eligible Amt</th>
                    <th class="text-end">Weight %</th>
                    <th class="text-end">Credit</th>
                    <th>Basis / Ver.</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                @forelse($contributions as $c)
                <tr>
                    <td>
                        <div class="fw-semibold">{{ $c->customer?->name ?? 'N/A' }}</div>
                        <div class="text-muted">{{ $c->lead_id ? 'LD-'.$c->lead_id : 'Direct' }}</div>
                    </td>
                    <td>
                        <div class="fw-semibold">{{ $c->deposit?->deposit_number ?? '—' }}</div>
                        <div class="text-muted">{{ $c->scheme?->name ?? $c->scheme_type }} ({{ $c->tenure_years }}Y)</div>
                    </td>
                    <td>
                        <span class="badge {{ $c->contribution_type === 'personal' ? 'bg-primary' : 'bg-info text-dark' }}">{{ ucfirst($c->contribution_type) }}</span>
                        <div class="text-muted">{{ $c->sourceAgent?->name }}</div>
                    </td>
                    <td class="text-end">₹{{ number_format((float) $c->eligible_deposit_amount, 2) }}</td>
                    <td class="text-end">{{ number_format((float) $c->weightage_percentage, 2) }}%</td>
                    <td class="text-end fw-semibold">₹{{ number_format((float) $c->credited_amount, 2) }}</td>
                    <td>{{ $c->calculation_basis }}<div class="text-muted">v{{ $c->rule_version }}{{ $c->is_finalized ? ' (Finalized)' : '' }}</div></td>
                    <td>
                        <span class="badge {{ $c->status === 'credited' ? 'bg-success' : 'bg-danger' }}">{{ strtoupper($c->status) }}</span>
                        @if($c->requires_post_promotion_review)<div class="small text-danger">Review: {{ $c->post_promotion_review_status }}</div>@endif
                    </td>
                    <td>{{ $c->transaction_date?->format('d M Y') }}</td>
                </tr>
                @empty
                <tr><td colspan="9" class="text-center text-muted py-3">No promotion contributions recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($contributions->hasPages())<div class="card-footer bg-white py-2">{{ $contributions->links() }}</div>@endif
</div>

<div class="card border mb-4">
    <div class="card-header bg-white py-2 fw-semibold small">Manual Adjustment (Mandatory Reason)</div>
    <div class="card-body">
        <form method="POST" action="{{ route('superadmin.promotion-management.adjustments.store', $agent) }}" class="row g-2 mb-3">
            @csrf
            <div class="col-md-2">
                <select name="bucket" class="form-select form-select-sm" required>
                    <option value="general">General</option>
                    <option value="fd">FD</option>
                    <option value="rd">RD</option>
                    <option value="dd">DD</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="adjustment_type" class="form-select form-select-sm" required>
                    <option value="credit">Credit (+)</option>
                    <option value="debit">Debit (-)</option>
                </select>
            </div>
            <div class="col-md-2">
                <input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" placeholder="Amount ₹" required>
            </div>
            <div class="col-md-4">
                <input type="text" name="reason" class="form-control form-control-sm" placeholder="Mandatory justification reason..." required>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100">Apply Adjustment</button>
            </div>
        </form>

        @if($adjustments->isNotEmpty())
        <table class="table table-sm small mb-0">
            <thead class="table-light"><tr><th>Ref</th><th>Bucket</th><th>Type</th><th class="text-end">Amount</th><th>Reason</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @foreach($adjustments as $adj)
                <tr>
                    <td>{{ $adj->adjustment_number }}</td>
                    <td>{{ strtoupper($adj->bucket) }}</td>
                    <td>{{ ucfirst($adj->adjustment_type) }}</td>
                    <td class="text-end">₹{{ number_format((float) $adj->amount, 2) }}</td>
                    <td>{{ $adj->reason }}</td>
                    <td><span class="badge {{ $adj->status === 'active' ? 'bg-success' : 'bg-secondary' }}">{{ strtoupper($adj->status) }}</span></td>
                    <td class="text-end">
                        @if($adj->status === 'active')
                        <form method="POST" action="{{ route('superadmin.promotion-management.adjustments.reverse', $adj) }}" class="d-inline-flex gap-1">
                            @csrf
                            <input type="text" name="reason" class="form-control form-control-sm" placeholder="Reversal reason" required style="width:140px;">
                            <button type="submit" class="btn btn-outline-danger btn-sm">Reverse</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>
@endsection
