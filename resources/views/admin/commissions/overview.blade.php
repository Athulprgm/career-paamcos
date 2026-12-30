@extends('superadmin.layouts.app')

@section('page-title', 'Commission Overview')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Commission Overview</h1>
        <div class="page-breadcrumb">Commission / Performance & Payout Analytics</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if(auth()->check() && auth()->user()->isSuperAdmin())
        <a href="{{ route('superadmin.fd-commissions.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-percent me-1"></i> Deposit Commissions
        </a>
        @endif
        <a href="{{ route('admin.commissions.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-list-check me-1"></i> All Commissions
        </a>
        <a href="{{ route('admin.commissions.pending') }}" class="btn btn-outline-warning btn-sm">
            <i class="bi bi-hourglass-split me-1"></i> Pending ({{ $pendingCount }})
        </a>
        <a href="{{ route('admin.commissions.approved') }}" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-check2-circle me-1"></i> Approved ({{ $approvedCount }})
        </a>
        <a href="{{ route('admin.commissions.payable') }}" class="btn btn-outline-success btn-sm">
            <i class="bi bi-wallet2 me-1"></i> Payable ({{ $payableCount }})
        </a>
        <a href="{{ route('admin.commissions.paid') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-cash-coin me-1"></i> Paid ({{ $paidCount }})
        </a>
    </div>
</div>

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
    <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

@if(session('error'))
<div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
    <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

<!-- Filters Card -->
<div class="card mb-4">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('admin.commissions.overview') }}" class="d-flex gap-2 flex-wrap align-items-end">
            <!-- Branch filter -->
            @if(is_null($restrictedBranchId))
            <div style="min-width:180px;">
                <label class="form-label text-muted small mb-1">Branch</label>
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

            <!-- Agent filter -->
            @if(is_null($restrictedAgentId))
            <div style="min-width:180px;">
                <label class="form-label text-muted small mb-1">Agent</label>
                <select name="agent_id" class="form-select form-select-sm">
                    <option value="">All Agents</option>
                    @foreach($agents as $ag)
                        <option value="{{ $ag->id }}" {{ request('agent_id') == $ag->id ? 'selected' : '' }}>
                            {{ $ag->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            @endif

            <!-- Scheme filter -->
            <div style="min-width:200px;">
                <label class="form-label text-muted small mb-1">Deposit Scheme</label>
                <select name="scheme_id" class="form-select form-select-sm">
                    <option value="">All Schemes</option>
                    @foreach($schemes as $sch)
                        <option value="{{ $sch->id }}" {{ request('scheme_id') == $sch->id ? 'selected' : '' }}>
                            {{ $sch->code }} - {{ $sch->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Period filter -->
            <div style="min-width:150px;">
                <label class="form-label text-muted small mb-1">Period</label>
                <select name="period" class="form-select form-select-sm">
                    <option value="">All Periods</option>
                    @foreach($periods as $p)
                        <option value="{{ $p }}" {{ request('period') === $p ? 'selected' : '' }}>
                            {{ $p }}
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Allocation Type filter -->
            <div style="min-width:165px;">
                <label class="form-label text-muted small mb-1">Allocation Type</label>
                <select name="allocation_type" class="form-select form-select-sm">
                    <option value="">All Allocations</option>
                    <option value="direct" {{ request('allocation_type') === 'direct' ? 'selected' : '' }}>Direct Commission</option>
                    <option value="override" {{ request('allocation_type') === 'override' ? 'selected' : '' }}>Hierarchy Override</option>
                    <option value="gap" {{ request('allocation_type') === 'gap' ? 'selected' : '' }}>Gap Commission</option>
                </select>
            </div>

            <div class="d-flex gap-1 align-self-end">
                <button type="submit" class="btn btn-dark btn-sm">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
                <a href="{{ route('admin.commissions.overview') }}" class="btn btn-outline-secondary btn-sm" title="Reset Filters">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Real Database Metrics Grid -->
<div class="row g-3 mb-4">
    <!-- 1. Pending -->
    <div class="col-sm-6 col-md-4 col-xxl-2">
        <a href="{{ route('admin.commissions.pending') }}" class="text-decoration-none text-reset d-block">
            <div class="stat-card">
                <div class="stat-icon grey" style="background:var(--status-pending-bg);color:var(--status-pending-text);">
                    <i class="bi bi-hourglass-split"></i>
                </div>
                <div>
                    <div class="stat-value text-warning">₹{{ number_format($pendingAmount, 2) }}</div>
                    <div class="stat-label">Pending ({{ $pendingCount }})</div>
                </div>
            </div>
        </a>
    </div>

    <!-- 2. Approved -->
    <div class="col-sm-6 col-md-4 col-xxl-2">
        <a href="{{ route('admin.commissions.approved') }}" class="text-decoration-none text-reset d-block">
            <div class="stat-card">
                <div class="stat-icon dark">
                    <i class="bi bi-check2-circle"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:var(--color-primary);">₹{{ number_format($approvedAmount, 2) }}</div>
                    <div class="stat-label">Approved ({{ $approvedCount }})</div>
                </div>
            </div>
        </a>
    </div>

    <!-- 3. Payable -->
    <div class="col-sm-6 col-md-4 col-xxl-2">
        <a href="{{ route('admin.commissions.payable') }}" class="text-decoration-none text-reset d-block">
            <div class="stat-card">
                <div class="stat-icon emerald">
                    <i class="bi bi-wallet2"></i>
                </div>
                <div>
                    <div class="stat-value text-success">₹{{ number_format($payableAmount, 2) }}</div>
                    <div class="stat-label">Payable ({{ $payableCount }})</div>
                </div>
            </div>
        </a>
    </div>

    <!-- 4. Paid -->
    <div class="col-sm-6 col-md-4 col-xxl-2">
        <a href="{{ route('admin.commissions.paid') }}" class="text-decoration-none text-reset d-block">
            <div class="stat-card">
                <div class="stat-icon teal">
                    <i class="bi bi-cash-coin"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:var(--color-accent);">₹{{ number_format($paidAmount, 2) }}</div>
                    <div class="stat-label">Paid ({{ $paidCount }})</div>
                </div>
            </div>
        </a>
    </div>

    <!-- 5. Current Period (YYYY-MM) -->
    <div class="col-sm-6 col-md-4 col-xxl-2">
        <div class="stat-card">
            <div class="stat-icon black">
                <i class="bi bi-calendar-month"></i>
            </div>
            <div>
                <div class="stat-value">₹{{ number_format($currentPeriodAmount, 2) }}</div>
                <div class="stat-label">{{ $currentPeriod }} ({{ $currentPeriodCount }})</div>
            </div>
        </div>
    </div>

    <!-- 6. Total Commission -->
    <div class="col-sm-6 col-md-4 col-xxl-2">
        <div class="stat-card">
            <div class="stat-icon light">
                <i class="bi bi-pie-chart"></i>
            </div>
            <div>
                <div class="stat-value">₹{{ number_format($totalCommissionAmount, 2) }}</div>
                <div class="stat-label">Total Commission</div>
            </div>
        </div>
    </div>
</div>

<!-- Direct vs Override vs Gap Breakdown Strip -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <a href="{{ route('admin.commissions.index', ['allocation_type' => 'direct']) }}" class="text-decoration-none text-reset d-block">
            <div class="stat-card">
                <div class="stat-icon emerald"><i class="bi bi-person-check-fill"></i></div>
                <div>
                    <div class="stat-value text-success">₹{{ number_format($directCommissionAmount ?? 0, 2) }}</div>
                    <div class="stat-label">Direct Commission ({{ $directCommissionCount ?? 0 }})</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-md-4">
        <a href="{{ route('admin.commissions.index', ['allocation_type' => 'override']) }}" class="text-decoration-none text-reset d-block">
            <div class="stat-card">
                <div class="stat-icon dark"><i class="bi bi-diagram-3-fill"></i></div>
                <div>
                    <div class="stat-value text-primary">₹{{ number_format($overrideCommissionAmount ?? 0, 2) }}</div>
                    <div class="stat-label">Hierarchy Override ({{ $overrideCommissionCount ?? 0 }})</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-md-4">
        <a href="{{ route('admin.commissions.index', ['allocation_type' => 'gap']) }}" class="text-decoration-none text-reset d-block">
            <div class="stat-card">
                <div class="stat-icon grey" style="background:var(--bs-warning-bg-subtle);color:var(--bs-warning-text-emphasis);"><i class="bi bi-layers-half"></i></div>
                <div>
                    <div class="stat-value text-warning-emphasis">₹{{ number_format($gapCommissionAmount ?? 0, 2) }}</div>
                    <div class="stat-label">Gap Commission ({{ $gapCommissionCount ?? 0 }})</div>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Recent Commissions Table Card -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-clock-history text-primary"></i>
            <span>Recent Commission Records</span>
            <span class="badge bg-light text-dark border ms-1">{{ $recentCommissions->count() }}</span>
        </div>
        <a href="{{ route('admin.commissions.index') }}" class="btn btn-sm btn-outline-dark">View All</a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Commission #</th>
                        <th>Agent</th>
                        <th>Customer / Deposit</th>
                        <th>Rule / Type</th>
                        <th class="text-end">Base Amount (₹)</th>
                        <th class="text-end">Rate</th>
                        <th class="text-end">Commission (₹)</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentCommissions as $comm)
                    <tr>
                        <td>
                            <a href="{{ route('admin.commissions.show', $comm) }}" class="fw-semibold text-decoration-none" style="color:var(--color-primary);">
                                {{ $comm->commission_number }}
                            </a>
                            <div class="small text-muted">Period: {{ $comm->period }}</div>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-1 flex-wrap mb-1">
                                <span class="{{ $comm->getAllocationTypeBadgeClass() }}" style="font-size:0.64rem;">{{ $comm->isGap() ? 'GAP' : ($comm->is_override ? 'OVERRIDE' : 'DIRECT') }}</span>
                                <span class="fw-semibold">{{ $comm->agent?->name ?? 'N/A' }}</span>
                            </div>
                            <div class="small text-muted">
                                {{ $comm->agent?->member_code ?? $comm->agent?->agent_id ?? $comm->member_code ?? '—' }}
                                @if($comm->recipient_rank_level) &bull; Rank {{ $comm->recipient_rank_level }} @endif
                            </div>
                            @if($comm->sourceAgent && (int) $comm->source_agent_id !== (int) $comm->agent_id)
                                <div class="small text-muted">From: {{ $comm->sourceAgent?->name ?? 'N/A' }}</div>
                            @endif
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $comm->customer?->name ?? 'N/A' }}</div>
                            <div class="small text-muted">
                                @if($comm->deposit) Dep #{{ $comm->deposit->deposit_number }} @endif
                                @if($comm->lead_id) &bull; Lead #{{ $comm->lead_id }} @endif
                            </div>
                            @if($comm->isGap())
                                <div class="small text-warning-emphasis">Missing: {{ $comm->getMissingRanksSummary() }}</div>
                            @elseif(($comm->isDirect() || $comm->isSelfOverride()) && ($ovDirectSummary = $comm->getRankComponentSummary())['has_dual_components'])
                                <div class="small text-success-emphasis" title="{{ $comm->allocation_reason }}">{{ $comm->isSelfOverride() ? 'Override' : 'Cumulative' }} {{ $ovDirectSummary['ranks_summary'] }}</div>
                            @endif
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $comm->rule?->name ?? 'Standard Rule' }}</div>
                            <div class="small text-muted">{{ $comm->rule?->commission_type ?? 'PERCENTAGE' }}</div>
                        </td>
                        <td class="text-end fw-semibold">₹{{ number_format($comm->base_amount, 2) }}</td>
                        <td class="text-end">
                            {{ $comm->rule?->commission_type === 'FIXED' ? 'Flat' : $comm->rate . '%' }}
                        </td>
                        <td class="text-end text-success fw-bold">₹{{ number_format($comm->calculated_amount, 2) }}</td>
                        <td class="text-center">
                            @php $st = strtoupper((string) $comm->status); @endphp
                            @if($st === 'PENDING')
                                <span class="badge-pending">PENDING</span>
                            @elseif($st === 'APPROVED')
                                <span class="badge bg-primary text-white">APPROVED</span>
                            @elseif($st === 'PAYABLE')
                                <span class="badge-active">PAYABLE</span>
                            @elseif($st === 'PAID')
                                <span class="badge-paid">PAID</span>
                            @elseif($st === 'REJECTED')
                                <span class="badge-rejected">REJECTED</span>
                            @else
                                <span class="badge bg-light text-dark border">{{ $st }}</span>
                            @endif
                        </td>
                        <td class="text-center">
                            @include('partials.commission-action-buttons', ['commission' => $comm])
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-2 d-block mb-2 text-muted"></i>
                            No commission records found matching criteria.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@include('partials.commission-reject-modal')
@endsection
