@extends('superadmin.layouts.app')

@section('page-title', $pageTitle)

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="page-title mb-1">{{ $pageTitle }}</h1>
        <div class="page-breadcrumb text-muted">Commission / {{ $status }} Records</div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <a href="{{ route('admin.commissions.overview') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-speedometer2 me-1"></i> Overview
        </a>
        <a href="{{ route('admin.commissions.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-list-check me-1"></i> All Commissions
        </a>
        <a href="{{ route('admin.commissions.pending') }}" class="btn {{ $status === 'PENDING' ? 'btn-warning text-dark' : 'btn-outline-warning' }} btn-sm">
            Pending
        </a>
        <a href="{{ route('admin.commissions.approved') }}" class="btn {{ $status === 'APPROVED' ? 'btn-primary' : 'btn-outline-primary' }} btn-sm">
            Approved
        </a>
        <a href="{{ route('admin.commissions.payable') }}" class="btn {{ $status === 'PAYABLE' ? 'btn-success' : 'btn-outline-success' }} btn-sm">
            Payable
        </a>
        <a href="{{ route('admin.commissions.paid') }}" class="btn {{ $status === 'PAID' ? 'btn-dark' : 'btn-outline-dark' }} btn-sm">
            Paid
        </a>
        @if(auth()->check() && auth()->user()->isSuperAdmin())
        <a href="{{ route('superadmin.fd-commissions.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-percent me-1"></i> Deposit Commissions
        </a>
        @endif
    </div>
</div>

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show mb-3 py-2 px-3 small" role="alert">
    <i class="bi bi-check-circle me-1"></i> {{ session('success') }}
    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
</div>
@endif

@if(session('error'))
<div class="alert alert-danger alert-dismissible fade show mb-3 py-2 px-3 small" role="alert">
    <i class="bi bi-exclamation-triangle me-1"></i> {{ session('error') }}
    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
</div>
@endif

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ url()->current() }}" class="d-flex gap-2 flex-wrap align-items-center">
            <div style="min-width: 180px;" class="flex-grow-1">
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Search COM#, Deposit#, Agent, Customer…" value="{{ request('search') }}">
            </div>

            @if(is_null($restrictedBranchId))
            <div style="min-width: 180px;">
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

            @if(is_null($restrictedAgentId))
            <div style="min-width: 180px;">
                <select name="agent_id" class="form-select form-select-sm">
                    <option value="">All Agents</option>
                    @foreach($agents as $a)
                        <option value="{{ $a->id }}" {{ request('agent_id') == $a->id ? 'selected' : '' }}>
                            {{ $a->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            @endif

            <div style="min-width: 150px;">
                <select name="period" class="form-select form-select-sm">
                    <option value="">Period</option>
                    @foreach($periods as $p)
                        <option value="{{ $p }}" {{ request('period') === $p ? 'selected' : '' }}>{{ $p }}</option>
                    @endforeach
                </select>
            </div>

            <div style="min-width: 150px;">
                <select name="commission_type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <option value="spot" {{ request('commission_type') === 'spot' ? 'selected' : '' }}>Spot Commission</option>
                    <option value="regular" {{ request('commission_type') === 'regular' ? 'selected' : '' }}>Regular Commission</option>
                </select>
            </div>

            <div style="min-width: 165px;">
                <select name="allocation_type" class="form-select form-select-sm">
                    <option value="">All Allocations</option>
                    <option value="direct" {{ request('allocation_type') === 'direct' ? 'selected' : '' }}>Direct Commission</option>
                    <option value="override" {{ request('allocation_type') === 'override' ? 'selected' : '' }}>Hierarchy Override</option>
                    <option value="gap" {{ request('allocation_type') === 'gap' ? 'selected' : '' }}>Gap Commission</option>
                </select>
            </div>

            <button type="submit" class="btn btn-dark btn-sm">
                <i class="bi bi-funnel me-1"></i> Filter
            </button>
            @if(request()->hasAny(['search', 'branch_id', 'agent_id', 'period', 'commission_type', 'allocation_type']))
                <a href="{{ url()->current() }}" class="btn btn-outline-secondary btn-sm" title="Clear Filters">
                    <i class="bi bi-x"></i>
                </a>
            @endif
        </form>
    </div>
</div>

<!-- Commissions Table -->
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead>
                    <tr>
                        <th class="ps-3" style="width: 150px;">Commission #</th>
                        <th style="width: 90px;">Year</th>
                        <th>Agent</th>
                        <th>Customer</th>
                        <th>Branch</th>
                        <th>Rate / Scheme</th>
                        <th class="text-end">Base (₹)</th>
                        <th class="text-end">Commission (₹)</th>
                        <th class="text-center">Status</th>
                        <th class="text-end pe-3">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $groupedCommissions = $commissions->groupBy(function($comm) {
                            return $comm->deposit_id ? 'dep_' . $comm->deposit_id : 'standalone_' . $comm->id;
                        });
                    @endphp

                    @forelse($groupedCommissions as $groupKey => $groupItems)
                        @php
                            $firstComm = $groupItems->first();
                            $deposit = $firstComm->deposit;
                            $customer = $firstComm->customer ?? $deposit?->customer;
                            // Deposit sourcing agent (direct agent who registered the lead / deposit)
                            $depositSourcingAgent = $deposit?->agent ?? $firstComm->agent;
                            $directAgentId = $deposit?->agent_id;
                            $agent = $firstComm->agent ?? $deposit?->agent;
                            $branch = $firstComm->branch ?? $deposit?->branch;
                            $scheme = $deposit?->scheme ?? $firstComm->scheme;
                            $tenureDisplay = $deposit ? $deposit->getShortTenureDisplay() : (($groupItems->max('payout_year') ?: 1).' Yr(s)');
                            $depositAmount = $deposit ? $deposit->amount : $firstComm->base_amount;
                            $totalCommission = $groupItems->sum('calculated_amount');
                        @endphp

                        @if($deposit)
                            {{-- Minimal Deposit Header (Shows First: Deposit Details, Date & Time, Customer, Agent, Scheme, Principal & Total Commission) --}}
                            <tr class="table-light border-top" style="background-color: var(--surface-subtle); border-top: 2px solid var(--border-color) !important;">
                                <td colspan="10" class="py-2 px-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <a href="{{ route('admin.deposits.show', $deposit) }}" class="fw-bold font-monospace text-dark text-decoration-none" style="font-size: 0.85rem;" title="View Deposit">
                                                <i class="bi bi-shield-check text-success me-1"></i>{{ $deposit->deposit_number }}
                                            </a>
                                            <span class="text-muted">&bull;</span>
                                            <span class="fw-semibold text-dark">{{ $scheme->name ?? 'Deposit' }}</span>
                                            <span class="badge bg-light text-dark border" style="font-size: 0.72rem;">{{ $tenureDisplay }} Tenure</span>
                                            <span class="text-muted" style="font-size: 0.75rem;">
                                                <i class="bi bi-clock me-1"></i>{{ ($deposit->created_at ?? $firstComm->created_at)->format('d M Y, h:i A') }}
                                            </span>
                                            <span class="text-muted" style="font-size: 0.75rem;">
                                                &bull; Cust: <strong class="text-dark">{{ $customer?->name ?? 'N/A' }}</strong>
                                            </span>
                                            <span class="text-muted" style="font-size: 0.75rem;">
                                                &bull; Sourcing Agent: <strong class="text-dark">{{ $depositSourcingAgent?->name ?? 'N/A' }}</strong>
                                            </span>
                                        </div>
                                        <div class="d-flex align-items-center gap-3" style="font-size: 0.8rem;">
                                            <span class="text-muted">Deposit: <strong class="text-dark">₹{{ number_format($depositAmount, 2) }}</strong></span>
                                            <span class="text-muted">Total Comm: <strong class="text-success fw-bold">₹{{ number_format($totalCommission, 2) }}</strong></span>
                                        </div>
                                    </div>
                                </td>
                            </tr>

                            {{-- Year-wise Commission Rows Underneath the Main Deposit Row --}}
                            @php
                                $sortedGroupItems = $groupItems->sortBy([
                                    ['payout_year', 'asc'],
                                    ['period', 'asc'],
                                    [fn($c) => $c->isDirect() ? 0 : 1, 'asc'],
                                    [fn($c) => $c->recipient_rank_level ?? $c->agent?->careerLevel?->level ?? ($c->isGap() ? 99 : 50), 'asc'],
                                    ['is_gap', 'asc'],
                                    ['id', 'asc'],
                                ]);
                                $itemsByYear = $sortedGroupItems->groupBy(fn($c) => (int) ($c->payout_year ?? 1));
                                $hasMultipleYears = $itemsByYear->count() > 1;
                            @endphp
                            @foreach($itemsByYear as $yearNum => $yearItems)
                            @php
                                $yearActiveSum = (float) $yearItems->reject(fn($c) => strtoupper((string) $c->status) === 'REJECTED')->sum('calculated_amount');
                                $yearRateSum = (float) $yearItems->reject(fn($c) => strtoupper((string) $c->status) === 'REJECTED')->sum('rate');
                            @endphp
                            @if($hasMultipleYears)
                            <tr class="bg-light border-top border-bottom">
                                <td colspan="5" class="ps-3 py-1">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Year {{ $yearNum }}</span>
                                    <span class="small fw-semibold text-dark ms-1">Year {{ $yearNum }} Commission Subtotal</span>
                                    <span class="text-muted small">({{ $yearItems->count() }} {{ \Illuminate\Support\Str::plural('entry', $yearItems->count()) }})</span>
                                </td>
                                <td class="py-1 font-monospace fw-semibold small text-dark">{{ number_format($yearRateSum, 2) }}%</td>
                                <td class="py-1"></td>
                                <td class="text-end py-1 font-monospace fw-bold text-success small">₹{{ number_format($yearActiveSum, 2) }}</td>
                                <td colspan="2" class="py-1 text-muted small">Year {{ $yearNum }} Total</td>
                            </tr>
                            @endif
                            @foreach($yearItems as $comm)
                            @php
                                $commAgent = $comm->agent;
                                $commAgentLevel = $comm->recipient_rank_level ?? $commAgent?->careerLevel?->level ?? $commAgent?->rank?->level ?? 0;
                                $isDirect = $comm->isDirect();
                                $isSelfOverride = $comm->isSelfOverride();
                                $isDd = $commAgentLevel >= 12;
                                $hasCombinedSuperAdminGap = $comm->hasCombinedSuperAdminOwnRank();
                                $gapSummary = $hasCombinedSuperAdminGap ? $comm->getGapComponentSummary() : null;
                                $directSummary = ($isDirect || $isSelfOverride) ? $comm->getRankComponentSummary() : ['has_dual_components' => false, 'components' => []];
                            @endphp
                            <tr>
                                <td class="ps-3 font-monospace">
                                    <a href="{{ route('admin.commissions.show', $comm) }}" class="text-dark text-decoration-none fw-semibold">
                                        {{ $comm->commission_number }}
                                    </a>
                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $comm->period }}</div>
                                </td>
                                <td>
                                    <div class="d-flex flex-column align-items-start gap-1">
                                        <span class="badge bg-primary text-white py-0 px-2" style="font-size: 0.75rem;">
                                            Year {{ $comm->payout_year ?? 1 }}
                                        </span>
                                        @if($comm->isSpot())
                                            <span class="badge pill-spot" style="font-size: 0.62rem; border-radius: 4px; padding: 1px 5px;">Spot</span>
                                        @else
                                            <span class="badge pill-regular" style="font-size: 0.62rem; border-radius: 4px; padding: 1px 5px;">Regular</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-1 flex-wrap mb-1">
                                        @if($hasCombinedSuperAdminGap)
                                            <span class="badge pill-dd" style="font-size: 0.62rem; border-radius: 4px; padding: 1px 5px;" title="{{ $comm->allocation_reason }}">Super Admin + Gap</span>
                                        @else
                                            @if($comm->isGap())
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.62rem; border-radius: 4px; padding: 1px 5px;" title="{{ $comm->allocation_reason }}">Gap</span>
                                            @endif
                                            @if($isDirect)
                                                <span class="badge pill-direct" style="font-size: 0.62rem; border-radius: 4px; padding: 1px 5px;">Direct</span>
                                            @elseif($isDd)
                                                <span class="badge pill-dd" style="font-size: 0.62rem; border-radius: 4px; padding: 1px 5px;">DD</span>
                                            @elseif(!$comm->isGap())
                                                <span class="badge pill-override" style="font-size: 0.62rem; border-radius: 4px; padding: 1px 5px;">Override</span>
                                            @endif
                                        @endif
                                        <span class="fw-medium text-dark">{{ $commAgent?->name ?? 'N/A' }}</span>
                                    </div>
                                    <div class="text-muted" style="font-size: 0.72rem;">
                                        {{ $commAgent?->member_code ?? $commAgent?->agent_id ?? $comm->member_code ?? '' }}
                                        @if($comm->recipient_rank_level) &bull; R{{ $comm->recipient_rank_level }} @endif
                                    </div>
                                    @if($hasCombinedSuperAdminGap && $gapSummary)
                                        <div class="text-warning-emphasis" style="font-size: 0.68rem;">
                                            R{{ $gapSummary['own_rank_level'] }} ({{ number_format($gapSummary['own_rate'], 2) }}%: ₹{{ number_format($gapSummary['own_amount'], 2) }}) + Gap {{ $comm->getMissingRanksSummary() }} ({{ number_format($gapSummary['gap_rate'], 2) }}%: ₹{{ number_format($gapSummary['gap_amount'], 2) }})
                                        </div>
                                    @elseif($directSummary['has_dual_components'])
                                        <div class="text-success-emphasis" style="font-size: 0.68rem;" title="{{ $comm->allocation_reason }}">
                                            @if(count($directSummary['components']) > 2)
                                                {{ $isSelfOverride ? 'Override' : 'Cumulative' }} {{ $directSummary['ranks_summary'] }} ({{ number_format((float) $comm->rate, 2) }}%: ₹{{ number_format((float) $comm->calculated_amount, 2) }})
                                            @else
                                                {{ implode(' + ', array_map(fn ($c) => ($c['is_facilitator'] ? 'Facilitator ' : ($c['component_type'] === 'own_rank' ? 'Own ' : '')) . "R{$c['rank_level']} (" . number_format($c['rate'], 2) . '%: ₹' . number_format($c['allocated_amount'], 2) . ')', $directSummary['components'])) }}
                                            @endif
                                        </div>
                                    @elseif($comm->isGap())
                                        <div class="text-warning-emphasis" style="font-size: 0.68rem;">Missing: {{ $comm->getMissingRanksSummary() }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="text-dark">{{ $customer->name ?? 'N/A' }}</div>
                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $customer->customer_number ?? '' }}</div>
                                </td>
                                <td>
                                    <span class="small text-muted">{{ $branch->name ?? 'N/A' }}</span>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        @if($comm->rule && strtoupper((string) $comm->rule->commission_type) === 'FIXED')
                                            Flat ₹{{ number_format((float) $comm->rate, 2) }}
                                        @else
                                            {{ $comm->rate }}%
                                        @endif
                                    </span>
                                    <span class="text-muted ms-1" style="font-size: 0.72rem;">{{ $scheme->name ?? 'Rate' }}</span>
                                </td>
                                <td class="text-end fw-medium text-dark">
                                    ₹{{ number_format($comm->base_amount, 2) }}
                                </td>
                                <td class="text-end fw-bold text-success">
                                    ₹{{ number_format($comm->calculated_amount, 2) }}
                                </td>
                                <td class="text-center">
                                    @if($status === 'PENDING')
                                        <span class="badge-pending">PENDING</span>
                                    @elseif($status === 'APPROVED')
                                        <span class="badge-approved">APPROVED</span>
                                    @elseif($status === 'PAYABLE')
                                        <span class="badge-payable">PAYABLE</span>
                                    @elseif($status === 'PAID')
                                        <span class="badge-paid">PAID</span>
                                    @else
                                        <span class="badge bg-light text-dark border">{{ $status }}</span>
                                    @endif
                                </td>
                                <td class="text-end pe-3">
                                    @include('partials.commission-action-buttons', ['commission' => $comm])
                                </td>
                            </tr>
                            @endforeach
                            @endforeach
                        @else
                            {{-- Standalone Commission --}}
                            <tr>
                                <td class="ps-3 font-monospace">
                                    <a href="{{ route('admin.commissions.show', $firstComm) }}" class="text-dark text-decoration-none fw-semibold">
                                        {{ $firstComm->commission_number }}
                                    </a>
                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $firstComm->period }}</div>
                                </td>
                                <td>
                                    <span class="text-muted" style="font-size: 0.75rem;">—</span>
                                </td>
                                <td>
                                    <div class="fw-medium text-dark">{{ $firstComm->agent?->name ?? $agent?->name ?? 'N/A' }}</div>
                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $firstComm->agent?->member_code ?? $firstComm->agent?->agent_id ?? $firstComm->member_code ?? '' }}</div>
                                </td>
                                <td>
                                    <div class="text-dark">{{ $customer->name ?? 'N/A' }}</div>
                                </td>
                                <td>
                                    <span class="small text-muted">{{ $branch->name ?? 'N/A' }}</span>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        @if($firstComm->rule && strtoupper((string) $firstComm->rule->commission_type) === 'FIXED')
                                            Flat ₹{{ number_format((float) $firstComm->rate, 2) }}
                                        @else
                                            {{ $firstComm->rate }}%
                                        @endif
                                    </span>
                                </td>
                                <td class="text-end fw-medium text-dark">
                                    ₹{{ number_format($firstComm->base_amount, 2) }}
                                </td>
                                <td class="text-end fw-bold text-success">
                                    ₹{{ number_format($firstComm->calculated_amount, 2) }}
                                </td>
                                <td class="text-center">
                                    @if($status === 'PENDING')
                                        <span class="badge-pending">PENDING</span>
                                    @elseif($status === 'APPROVED')
                                        <span class="badge-approved">APPROVED</span>
                                    @elseif($status === 'PAYABLE')
                                        <span class="badge-payable">PAYABLE</span>
                                    @elseif($status === 'PAID')
                                        <span class="badge-paid">PAID</span>
                                    @else
                                        <span class="badge bg-light text-dark border">{{ $status }}</span>
                                    @endif
                                </td>
                                <td class="text-end pe-3">
                                    @include('partials.commission-action-buttons', ['commission' => $firstComm])
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-2 d-block mb-2 text-muted"></i>
                                No commission records found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if($commissions->hasPages())
    <div class="card-footer py-2 px-3 d-flex justify-content-between align-items-center">
        <span class="small text-muted">
            Showing {{ $commissions->firstItem() }} to {{ $commissions->lastItem() }} of {{ $commissions->total() }} records
        </span>
        <div>
            {{ $commissions->links() }}
        </div>
    </div>
    @endif
</div>

@include('partials.commission-reject-modal')
@endsection
