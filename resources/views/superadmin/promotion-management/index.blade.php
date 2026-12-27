@extends('superadmin.layouts.app')

@section('page-title', 'Promotion Management')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
    <div>
        <h1 class="h4 fw-bold text-dark mb-1">Promotion Management</h1>
        <p class="text-muted small mb-0">
            Versioned scheme weightages, Rank 12 (Deputy Director) overrides, FD/RD composition checks, and promotion monitoring.
        </p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <form method="POST" action="{{ route('superadmin.promotion-management.recalculate-all') }}" class="d-inline">
            @csrf
            @foreach(['branch_id', 'rank_id', 'status', 'eligible_only', 'search'] as $filterKey)
                @if(request()->filled($filterKey))
                    <input type="hidden" name="{{ $filterKey }}" value="{{ request()->query($filterKey) }}">
                @endif
            @endforeach
            <button type="submit" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-arrow-repeat me-1"></i>Recalculate All
            </button>
        </form>
        <a href="{{ route('superadmin.promotion-management.export.csv', request()->query()) }}" class="btn btn-outline-success btn-sm">
            <i class="bi bi-filetype-csv me-1"></i>Export CSV
        </a>
        <a href="{{ route('superadmin.promotion-management.export.pdf', request()->query()) }}" class="btn btn-outline-danger btn-sm" target="_blank">
            <i class="bi bi-filetype-pdf me-1"></i>Export PDF
        </a>
    </div>
</div>

@include('superadmin.promotion-management._nav')

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show py-2 small" role="alert">
    <i class="bi bi-check-circle-fill me-1"></i>{{ session('success') }}
    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
</div>
@endif

<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3">
        <div class="card border h-100"><div class="card-body py-3">
            <div class="text-muted small">Monitored Agents</div>
            <div class="h4 fw-bold mb-0">{{ number_format($stats['monitored_agents']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card border h-100"><div class="card-body py-3">
            <div class="text-muted small">Eligible for Promotion</div>
            <div class="h4 fw-bold text-success mb-0">{{ number_format($stats['eligible_agents']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card border h-100"><div class="card-body py-3">
            <div class="text-muted small">Pending Approvals</div>
            <div class="h4 fw-bold text-warning mb-0">{{ number_format($stats['pending_approvals']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card border h-100"><div class="card-body py-3">
            <div class="text-muted small">Reversal Reviews</div>
            <div class="h4 fw-bold text-danger mb-0">{{ number_format($stats['reversal_reviews']) }}</div>
            <div class="small text-muted">Total Credit: ₹{{ number_format((float) $stats['total_credited'], 2) }}</div>
        </div></div>
    </div>
</div>

<div class="card border mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('superadmin.promotion-management.index') }}" class="row g-2 align-items-center">
            <div class="col-12 col-md-3">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Search agent name or code..." value="{{ request('search') }}">
            </div>
            <div class="col-6 col-md-2">
                <select name="branch_id" class="form-select form-select-sm">
                    <option value="">All Branches</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ (string) request('branch_id') === (string) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select name="rank_id" class="form-select form-select-sm">
                    <option value="">All Ranks</option>
                    @foreach($ranks as $r)
                        <option value="{{ $r->id }}" {{ (string) request('rank_id') === (string) $r->id ? 'selected' : '' }}>L{{ $r->level ?? $r->sort_order }} {{ $r->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="eligible" {{ request('status') === 'eligible' ? 'selected' : '' }}>Eligible</option>
                    <option value="in_progress" {{ request('status') === 'in_progress' ? 'selected' : '' }}>In Progress</option>
                    <option value="pending_review" {{ request('status') === 'pending_review' ? 'selected' : '' }}>Pending Review</option>
                    <option value="review_required" {{ request('status') === 'review_required' ? 'selected' : '' }}>Reversal Review</option>
                    <option value="max_rank" {{ request('status') === 'max_rank' ? 'selected' : '' }}>Max Rank</option>
                </select>
            </div>
            <div class="col-12 col-xl-auto ms-xl-auto d-flex flex-wrap align-items-center justify-content-end gap-2">
                <div class="form-check mb-0 me-1">
                    <input class="form-check-input" type="checkbox" name="eligible_only" value="1" id="eligibleOnly" {{ request()->boolean('eligible_only') ? 'checked' : '' }}>
                    <label class="form-check-label small text-nowrap" for="eligibleOnly">Eligible Only</label>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                <a href="{{ route('superadmin.promotion-management.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card border mb-4">
    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
        <span class="fw-semibold small">Agent-wise Promotion Progress</span>
        <span class="small text-muted">
            Policy: FD {{ $policy['mandatory_fd_percentage'] }}% / RD {{ $policy['mandatory_rd_percentage'] }}%
            ({{ $policy['composition_enabled'] ? $policy['composition_basis'].' / '.$policy['composition_mode'] : 'disabled' }})
            &middot; Scope: {{ strtoupper($policy['contribution_scope']) }}
            &middot; RD Basis: {{ str_replace('_', ' ', $policy['rd_calculation_basis']) }}
            &middot; Auto-Promote: {{ $policy['auto_promotion_enabled'] ? 'ON' : 'OFF' }}
        </span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Agent</th>
                    <th>Branch</th>
                    <th>Current &rarr; Next Rank</th>
                    <th class="text-end">Target</th>
                    <th class="text-end">Achieved (Weighted)</th>
                    <th class="text-end">Remaining</th>
                    <th style="width:140px;">Progress</th>
                    <th class="text-end">FD / RD</th>
                    <th class="text-end">Personal / Team</th>
                    <th class="text-center">Leads</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($progressRows as $row)
                @php
                    $barPct = min(100, max(0, (float) $row->progress_percentage));
                    $badgeClass = match($row->eligibility_status) {
                        'eligible' => 'bg-success',
                        'pending_review' => 'bg-warning text-dark',
                        'review_required' => 'bg-danger',
                        'max_rank' => 'bg-dark',
                        default => 'bg-secondary',
                    };
                @endphp
                <tr>
                    <td>
                        <div class="fw-semibold">{{ $row->agent?->name ?? 'N/A' }}</div>
                        <div class="text-muted">{{ $row->agent?->member_code ?? $row->agent?->agent_id }}</div>
                    </td>
                    <td>{{ $row->branch?->name ?? 'Free Field' }}</td>
                    <td>
                        <div>{{ $row->currentRank?->name ?? '—' }}</div>
                        <div class="text-muted">&rarr; {{ $row->targetRank?->name ?? 'Max Rank' }} (v{{ $row->rule_version }})</div>
                    </td>
                    <td class="text-end">₹{{ number_format((float) $row->required_target_amount, 2) }}</td>
                    <td class="text-end fw-semibold">₹{{ number_format((float) $row->total_achieved_amount, 2) }}</td>
                    <td class="text-end">₹{{ number_format((float) $row->remaining_target_amount, 2) }}</td>
                    <td>
                        <div class="d-flex justify-content-between small mb-1">
                            <span>{{ number_format((float) $row->progress_percentage, 1) }}%</span>
                            <span>{{ $row->composition_met ? 'Comp OK' : 'Comp Pending' }}</span>
                        </div>
                        <div class="progress" style="height:6px;">
                            <div class="progress-bar {{ $row->is_eligible ? 'bg-success' : 'bg-primary' }}" style="width: {{ $barPct }}%"></div>
                        </div>
                    </td>
                    <td class="text-end">
                        <div>FD: ₹{{ number_format((float) $row->fd_weighted_amount, 0) }}</div>
                        <div>RD: ₹{{ number_format((float) $row->rd_weighted_amount, 0) }}</div>
                    </td>
                    <td class="text-end">
                        <div>P: ₹{{ number_format((float) $row->personal_weighted_amount, 0) }}</div>
                        <div>T: ₹{{ number_format((float) $row->downline_weighted_amount, 0) }}</div>
                    </td>
                    <td class="text-center">{{ $row->eligible_lead_count }}</td>
                    <td><span class="badge {{ $badgeClass }}">{{ strtoupper(str_replace('_', ' ', $row->eligibility_status)) }}</span></td>
                    <td class="text-end">
                        @if($row->agent)
                        <a href="{{ route('superadmin.promotion-management.agents.show', $row->agent) }}" class="btn btn-outline-primary btn-sm">
                            Breakdown
                        </a>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="12" class="text-center text-muted py-4">No promotion progress records match the current filters.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($progressRows->hasPages())
    <div class="card-footer bg-white py-2">{{ $progressRows->links() }}</div>
    @endif
</div>

@if($pendingRequests->isNotEmpty())
<div class="card border">
    <div class="card-header bg-white py-2 fw-semibold small">Pending Promotion Approvals</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Request</th><th>Agent</th><th>Branch</th><th>Transition</th><th>Date</th><th class="text-end">Action</th></tr>
            </thead>
            <tbody>
                @foreach($pendingRequests as $req)
                <tr>
                    <td class="fw-semibold">{{ $req->request_number }}</td>
                    <td>{{ $req->agent?->name }}</td>
                    <td>{{ $req->agent?->branch?->name ?? 'Free Field' }}</td>
                    <td>{{ $req->currentLevel?->name }} &rarr; {{ $req->proposedLevel?->name }}</td>
                    <td>{{ $req->request_date?->format('d M Y') }}</td>
                    <td class="text-end">
                        <a href="{{ route('admin.career.requests.show', $req) }}" class="btn btn-outline-success btn-sm">Review / Approve</a>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
