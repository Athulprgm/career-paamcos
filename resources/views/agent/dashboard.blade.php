@extends('superadmin.layouts.app')

@section('page-title', 'Agent Operational Dashboard')

@section('content')
<!-- Mobile App Minimal & Premium Agent Header (< 768px) -->
<div class="d-md-none mb-3">
    <div class="agent-minimal-card">
        <!-- Top Agent Profile Row -->
        <div class="d-flex align-items-center gap-3">
            <div class="position-relative flex-shrink-0">
                @if($agent->profile_image_url)
                    <img src="{{ $agent->profile_image_url }}" alt="{{ $agent->name }}" class="agent-minimal-avatar object-fit-cover">
                @else
                    <div class="agent-minimal-avatar agent-minimal-avatar-text">
                        {{ strtoupper(substr($agent->name, 0, 1)) }}
                    </div>
                @endif
            </div>
            <div class="min-w-0 flex-grow-1">
                <div class="d-flex align-items-center gap-1 flex-wrap mb-1">
                    <span class="agent-minimal-code">
                        <i class="bi bi-shield-check me-1 text-success"></i>{{ $agent->member_code ?? $agent->agent_id }}
                    </span>
                    <span class="agent-minimal-rank">
                        <i class="bi bi-award me-1"></i>{{ $agent->rank?->name ?? 'Agent' }} &bull; Lvl {{ $agent->rank?->level ?? 1 }}
                    </span>
                </div>
                <h5 class="agent-minimal-name text-truncate mb-0">{{ ucwords($agent->name) }}</h5>
                <div class="agent-minimal-sub text-truncate">
                    <i class="bi bi-geo-alt me-1 text-primary"></i>Field Operations
                </div>
            </div>
            <!-- Quick Notification Bell on Mobile Card -->
            <button type="button" class="topbar-icon-btn position-relative flex-shrink-0" onclick="openAgentNotificationPopup(event)" title="Notifications">
                <i class="bi bi-bell"></i>
                @if(($agentUnreadNotifCount ?? 0) > 0)
                    <span class="agent-notif-pill">{{ ($agentUnreadNotifCount ?? 0) > 99 ? '99+' : $agentUnreadNotifCount }}</span>
                @endif
            </button>
        </div>

        <!-- 4 Minimal Quick Actions -->
        <div class="agent-minimal-actions">
            <a href="{{ route('agent.leads.create') }}" class="agent-action-chip primary">
                <div class="agent-action-icon">
                    <i class="bi bi-plus-lg"></i>
                </div>
                <span>Add Lead</span>
            </a>
            <a href="{{ route('agent.leads.index') }}" class="agent-action-chip">
                <div class="agent-action-icon">
                    <i class="bi bi-briefcase"></i>
                </div>
                <span>My Leads</span>
            </a>
            <a href="{{ route('agent.agents.index') }}" class="agent-action-chip">
                <div class="agent-action-icon">
                    <i class="bi bi-people"></i>
                </div>
                <span>My Team</span>
            </a>
            <a href="{{ route('agent.performance') }}" class="agent-action-chip">
                <div class="agent-action-icon">
                    <i class="bi bi-trophy"></i>
                </div>
                <span>Career</span>
            </a>
        </div>

        <a href="{{ route('agent.shares.index') }}" class="mt-2 pt-2 border-top d-flex align-items-center justify-content-between text-decoration-none">
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-success-subtle text-success border border-success-subtle">
                    <i class="bi bi-pie-chart me-1"></i>My Shares: {{ number_format($shareAccount?->total_shares ?? 0) }}
                </span>
                @if(($pendingSharesCount ?? 0) > 0)
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">{{ $pendingSharesCount }} Pending</span>
                @endif
            </div>
            <span class="small fw-semibold text-primary">Manage <i class="bi bi-chevron-right"></i></span>
        </a>
        @if($agent->isPigmiEnabled())
        <a href="{{ route('agent.pigmi.dashboard') }}" class="mt-2 pt-2 border-top d-flex align-items-center justify-content-between text-decoration-none">
            <span class="badge bg-dark text-white">
                <i class="bi bi-wallet2 me-1"></i>Pigmi &amp; Deposit Collection Portal
            </span>
            <span class="small fw-semibold text-success">Open <i class="bi bi-chevron-right"></i></span>
        </a>
        @endif
    </div>
</div>

<!-- Desktop Page Header (Visible on Desktop >= 768px) -->
<div class="page-header d-none d-md-flex flex-wrap justify-content-between align-items-sm-center align-items-start gap-2 mb-3 mb-md-4">
    <div class="min-w-0">
        <h1 class="page-title mb-1 text-truncate">Agent Operational Dashboard</h1>
        <div class="page-breadcrumb text-muted text-break">
            <span>Agent Workspace</span> /
            <span class="text-dark fw-semibold">{{ $agent->name }}</span>
            <span class="badge bg-light text-secondary border ms-1">{{ $agent->member_code ?? $agent->agent_id }}</span>
            @if($agent->branch)
                / <i class="bi bi-building ms-1 me-1"></i>{{ $agent->branch->name }}
            @else
                / <span class="badge bg-light text-primary border ms-1"><i class="bi bi-geo-alt me-1"></i>Free Field</span>
            @endif
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 w-100 w-sm-auto">
        <a href="{{ route('agent.performance') }}" class="btn btn-outline-success btn-sm flex-fill flex-sm-grow-0 text-nowrap">
            <i class="bi bi-award me-1"></i> Career Progression
        </a>
        <a href="{{ route('agent.shares.index') }}" class="btn btn-outline-dark btn-sm flex-fill flex-sm-grow-0 text-nowrap">
            <i class="bi bi-pie-chart me-1"></i> My Shares ({{ number_format($shareAccount?->total_shares ?? 0) }})
        </a>
        @if($agent->isPigmiEnabled())
        <a href="{{ route('agent.pigmi.dashboard') }}" class="btn btn-success btn-sm flex-fill flex-sm-grow-0 text-nowrap">
            <i class="bi bi-wallet2 me-1"></i> Pigmi Collection
        </a>
        @endif
        <a href="{{ route('agent.leads.create') }}" class="btn btn-primary btn-sm flex-fill flex-sm-grow-0 text-nowrap">
            <i class="bi bi-plus-lg me-1"></i> Add Lead
        </a>
        <a href="{{ route('agent.leads.index') }}" class="btn btn-outline-dark btn-sm flex-fill flex-sm-grow-0 text-nowrap">
            <i class="bi bi-briefcase me-1"></i> View My Leads
        </a>
        <button type="button" class="btn btn-outline-dark btn-sm flex-fill flex-sm-grow-0 text-nowrap position-relative" onclick="openAgentNotificationPopup(event)">
            <i class="bi bi-bell me-1"></i> Notifications
            @if(($agentUnreadNotifCount ?? 0) > 0)
                <span class="badge bg-danger rounded-pill ms-1 font-monospace" id="dashboardNotifBadge">{{ $agentUnreadNotifCount }}</span>
            @endif
        </button>
    </div>
</div>

@if(($agentUnreadNotifCount ?? 0) > 0)
<div class="alert alert-light border border-success-subtle bg-success-subtle bg-opacity-25 d-flex align-items-center justify-content-between flex-wrap gap-2 p-2.5 px-3 rounded-3 mb-3 mb-md-4 shadow-sm">
    <div class="d-flex align-items-center gap-2 min-w-0">
        <span class="badge bg-success text-white rounded-circle p-1.5 flex-shrink-0 d-inline-flex align-items-center justify-content-center" style="width:24px; height:24px;">
            <i class="bi bi-bell-fill" style="font-size:0.75rem;"></i>
        </span>
        <div class="min-w-0">
            <span class="fw-semibold text-dark small">Actionable Alerts:</span>
            <span class="text-secondary small">You have {{ $agentUnreadNotifCount }} unread notification{{ $agentUnreadNotifCount > 1 ? 's' : '' }} requiring review.</span>
        </div>
    </div>
    <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-sm btn-success py-1 px-3 fw-semibold" style="font-size:0.78rem;" onclick="openAgentNotificationPopup(event)">
            <i class="bi bi-eye me-1"></i> Quick View
        </button>
        <a href="{{ route('agent.notifications') }}" class="btn btn-sm btn-outline-dark py-1 px-2 text-nowrap" style="font-size:0.78rem;">
            Full Center
        </a>
    </div>
</div>
@endif

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show mb-3 mb-md-4 border" role="alert">
    <i class="bi bi-check2 me-2"></i>{{ session('success') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

<!-- Key Operational Metrics -->
<div class="row g-2 g-sm-3 mb-3 mb-md-4">
    <!-- Total Business Leads -->
    <div class="col-6 col-xl-3">
        <a href="{{ route('agent.leads.index') }}" class="text-decoration-none">
            <div class="stat-card h-100">
                <div class="stat-top-row d-flex align-items-center justify-content-between w-100 mb-2">
                    <div class="stat-icon brand"><i class="bi bi-briefcase"></i></div>
                    <span class="badge bg-success-subtle text-success border border-success-subtle small d-md-none" style="font-size: 0.65rem; padding: 2px 6px;">
                        +{{ number_format($newLeadsCount) }} new
                    </span>
                </div>
                <div class="min-w-0 flex-grow-1 w-100">
                    <div class="stat-value num-tabular">{{ number_format($myLeadsCount) }}</div>
                    <div class="stat-label text-truncate">My Business Leads <span class="d-none d-md-inline text-muted">(+{{ number_format($newLeadsCount) }} new)</span></div>
                </div>
            </div>
        </a>
    </div>

    <!-- Converted Leads -->
    <div class="col-6 col-xl-3">
        <a href="{{ route('agent.leads.index') }}" class="text-decoration-none">
            <div class="stat-card h-100">
                <div class="stat-top-row d-flex align-items-center justify-content-between w-100 mb-2">
                    <div class="stat-icon brand"><i class="bi bi-check2-circle"></i></div>
                    <span class="badge bg-light text-secondary border small d-md-none" style="font-size: 0.65rem; padding: 2px 6px;">
                        Active
                    </span>
                </div>
                <div class="min-w-0 flex-grow-1 w-100">
                    <div class="stat-value text-success num-tabular">{{ number_format($convertedLeadsCount) }}</div>
                    <div class="stat-label text-truncate">Converted Leads</div>
                </div>
            </div>
        </a>
    </div>

    <!-- First-Year Spot Commission Card -->
    <div class="col-6 col-xl-3">
        <a href="{{ route('admin.commissions.overview', ['commission_type' => 'spot']) }}" class="text-decoration-none">
            <div class="stat-card h-100">
                <div class="stat-top-row d-flex align-items-center justify-content-between w-100 mb-2">
                    <div class="stat-icon" style="background: rgba(147, 51, 234, 0.1); color: #7e22ce;"><i class="bi bi-lightning-charge-fill"></i></div>
                    <span class="badge pill-override small" style="font-size: 0.65rem; padding: 2px 6px;">
                        Spot (Yr 1)
                    </span>
                </div>
                <div class="min-w-0 flex-grow-1 w-100">
                    <div class="stat-value text-purple num-tabular" style="color: #7e22ce;">₹{{ number_format($spotPaidAmount, 2) }}</div>
                    <div class="stat-label text-truncate" style="font-size: 0.72rem;">
                        Paid: <strong class="text-dark">{{ $spotPaidCount }}</strong> &bull; Pending: <strong class="text-warning-emphasis">₹{{ number_format($spotPendingAmount, 2) }}</strong>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <!-- Regular Commission Card -->
    <div class="col-6 col-xl-3">
        <a href="{{ route('admin.commissions.overview', ['commission_type' => 'regular']) }}" class="text-decoration-none">
            <div class="stat-card h-100">
                <div class="stat-top-row d-flex align-items-center justify-content-between w-100 mb-2">
                    <div class="stat-icon brand"><i class="bi bi-cash-stack"></i></div>
                    <span class="badge bg-success-subtle text-success border border-success-subtle small" style="font-size: 0.65rem; padding: 2px 6px;">
                        Regular
                    </span>
                </div>
                <div class="min-w-0 flex-grow-1 w-100">
                    <div class="stat-value text-success num-tabular">₹{{ number_format($regularPaidAmount, 2) }}</div>
                    <div class="stat-label text-truncate" style="font-size: 0.72rem;">
                        Paid: <strong class="text-dark">{{ $regularPaidCount }}</strong> &bull; Pending: <strong class="text-warning-emphasis">₹{{ number_format($regularPendingAmount, 2) }}</strong>
                    </div>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Direct, Gap, Total Earnings, Pending & Approved Summary Strip -->
<div class="row g-2 g-sm-3 mb-3 mb-md-4">
    <div class="col-6 col-md">
        <a href="{{ route('agent.dashboard', ['allocation_type' => 'direct']) }}" class="text-decoration-none">
            <div class="stat-card h-100">
                <div class="min-w-0 w-100">
                    <div class="stat-label small">Direct Commission</div>
                    <div class="stat-value text-success num-tabular fs-5">₹{{ number_format($directCommissionAmount ?? 0, 2) }}</div>
                    <div class="text-muted" style="font-size:0.7rem;">{{ $directCommissionCount ?? 0 }} record(s)</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md">
        <a href="{{ route('agent.dashboard', ['allocation_type' => 'gap']) }}" class="text-decoration-none">
            <div class="stat-card h-100">
                <div class="min-w-0 w-100">
                    <div class="stat-label small">Gap Commission</div>
                    <div class="stat-value text-warning-emphasis num-tabular fs-5">₹{{ number_format($gapCommissionAmount ?? 0, 2) }}</div>
                    <div class="text-muted" style="font-size:0.7rem;">{{ $gapCommissionCount ?? 0 }} record(s)</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card h-100">
            <div class="min-w-0 w-100">
                <div class="stat-label small">Total Earnings</div>
                <div class="stat-value text-dark num-tabular fs-5">₹{{ number_format($totalCommissionEarnings ?? 0, 2) }}</div>
                <div class="text-muted" style="font-size:0.7rem;">Direct + Override + Gap</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card h-100">
            <div class="min-w-0 w-100">
                <div class="stat-label small">Pending Commission</div>
                <div class="stat-value text-warning num-tabular fs-5">₹{{ number_format($pendingCommissionAmount ?? 0, 2) }}</div>
                <div class="text-muted" style="font-size:0.7rem;">{{ $pendingCommissionCount ?? 0 }} awaiting review</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card h-100">
            <div class="min-w-0 w-100">
                <div class="stat-label small">Approved Commission</div>
                <div class="stat-value text-primary num-tabular fs-5">₹{{ number_format($approvedOnlyCommissionAmount ?? 0, 2) }}</div>
                <div class="text-muted" style="font-size:0.7rem;">Earned total: ₹{{ number_format($totalEarnedCommission ?? 0, 2) }}</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <!-- Commissions Ledger & Status -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <i class="bi bi-coin text-warning fs-5 flex-shrink-0"></i>
                    <h6 class="card-title m-0 fw-bold text-truncate">My Commissions &amp; Status</h6>
                </div>
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <div class="btn-group btn-group-sm" role="group" aria-label="Commission Type Filter">
                        <a href="{{ route('agent.dashboard', request()->except('commission_type')) }}" class="btn btn-sm {{ !request('commission_type') ? 'btn-dark' : 'btn-outline-secondary' }}" style="font-size:0.75rem;">All</a>
                        <a href="{{ route('agent.dashboard', array_merge(request()->query(), ['commission_type' => 'spot'])) }}" class="btn btn-sm {{ request('commission_type') === 'spot' ? 'btn-dark' : 'btn-outline-secondary' }}" style="font-size:0.75rem;">Spot</a>
                        <a href="{{ route('agent.dashboard', array_merge(request()->query(), ['commission_type' => 'regular'])) }}" class="btn btn-sm {{ request('commission_type') === 'regular' ? 'btn-dark' : 'btn-outline-secondary' }}" style="font-size:0.75rem;">Regular</a>
                    </div>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Allocation Type Filter">
                        <a href="{{ route('agent.dashboard', array_merge(request()->query(), ['allocation_type' => 'direct'])) }}" class="btn btn-sm {{ request('allocation_type') === 'direct' ? 'btn-success' : 'btn-outline-success' }}" style="font-size:0.75rem;">Direct</a>
                        <a href="{{ route('agent.dashboard', array_merge(request()->query(), ['allocation_type' => 'gap'])) }}" class="btn btn-sm {{ request('allocation_type') === 'gap' ? 'btn-warning' : 'btn-outline-warning' }}" style="font-size:0.75rem;">Gap</a>
                    </div>
                    <a href="{{ route('admin.commissions.overview') }}" class="btn btn-sm btn-outline-dark text-nowrap">View Overview</a>
                </div>
            </div>
            <div class="card-body p-0">
                @if($recentCommissions->isNotEmpty())
                <!-- Desktop Table View -->
                <div class="d-none d-md-block table-responsive border-0">
                    <table class="table table-hover align-middle mb-0 text-nowrap">
                        <thead>
                            <tr>
                                <th>Commission #</th>
                                <th>Deposit / Lead</th>
                                <th class="text-end">Base Amount</th>
                                <th class="text-center">Rate</th>
                                <th class="text-end">Commission</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recentCommissions as $comm)
                            @php
                                $dashSched = \App\Services\CommissionService::describeScheduleEntry($comm, $comm->deposit);
                            @endphp
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center flex-wrap gap-1 mb-0.5">
                                        <a href="{{ route('admin.commissions.show', $comm) }}" class="fw-bold font-monospace small text-dark text-decoration-none">{{ $comm->commission_number }}</a>
                                        <span class="badge bg-primary text-white" style="font-size:0.62rem; border-radius:4px; padding:1px 5px;">Yr {{ $dashSched['payout_year'] }}</span>
                                        @if($dashSched['month_number'] !== null)
                                            <span class="badge bg-dark text-white" style="font-size:0.62rem; border-radius:4px; padding:1px 5px;">Month {{ $dashSched['month_number'] }} &bull; {{ $dashSched['period_label'] }}</span>
                                        @elseif($comm->period)
                                            <span class="badge bg-light text-dark border" style="font-size:0.62rem; border-radius:4px; padding:1px 5px;">{{ $dashSched['period_label'] }}</span>
                                        @endif
                                        @if($comm->isGap())
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size:0.62rem; border-radius:4px; padding:1px 5px;" title="{{ $comm->allocation_reason }}">Gap</span>
                                        @elseif($comm->is_override)
                                            <span class="badge pill-override" style="font-size:0.62rem; border-radius:4px; padding:1px 5px;">Override</span>
                                        @endif
                                        @if($comm->isSpot())
                                            <span class="badge pill-override" style="font-size:0.62rem; border-radius:4px; padding:1px 5px;">Spot</span>
                                        @else
                                            <span class="badge" style="font-size:0.62rem; background:#ccfbf1; color:#0f766e; border:1px solid #99f6e4; border-radius:4px; padding:1px 5px;">Regular</span>
                                        @endif
                                    </div>
                                    <div class="text-muted" style="font-size:0.75rem;">
                                        {{ $dashSched['frequency_label'] }} &bull; {{ $comm->created_at->format('d M Y') }}
                                        @if($comm->isGap())
                                            &bull; <span class="text-warning-emphasis">Missing: {{ $comm->getMissingRanksSummary() }}</span>
                                        @elseif(($comm->isDirect() || $comm->isSelfOverride()) && ($dashDirectSummary = $comm->getRankComponentSummary())['has_dual_components'])
                                            &bull; <span class="text-success-emphasis" title="{{ $comm->allocation_reason }}">{{ $comm->isSelfOverride() ? 'Override' : 'Cumulative' }} {{ $dashDirectSummary['ranks_summary'] }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark small text-truncate" style="max-width: 160px;">
                                        {{ $comm->deposit?->lead?->name ?? $comm->customer?->name ?? 'Lead' }}
                                    </div>
                                    <div class="text-muted" style="font-size:0.75rem;">
                                        Dep: {{ $comm->deposit?->deposit_number ?? '—' }}
                                    </div>
                                </td>
                                <td class="text-end num-tabular small">₹{{ number_format($comm->base_amount, 2) }}</td>
                                <td class="text-center num-tabular small fw-semibold text-success">{{ number_format($comm->rate, 2) }}%</td>
                                <td class="text-end num-tabular fw-bold text-dark">₹{{ number_format($comm->commission_amount, 2) }}</td>
                                <td>
                                    <span class="{{ $comm->getStatusBadgeClass() }}">
                                        {{ $comm->status }}
                                    </span>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Card Feed View -->
                <div class="d-block d-md-none divide-y">
                    @foreach($recentCommissions as $comm)
                    @php
                        $dashSched = \App\Services\CommissionService::describeScheduleEntry($comm, $comm->deposit);
                    @endphp
                    <div class="p-3 border-bottom d-flex align-items-center justify-content-between gap-2">
                        <div class="min-w-0 flex-grow-1" style="min-width: 0;">
                            <div class="d-flex align-items-center flex-wrap gap-1 mb-1">
                                <a href="{{ route('admin.commissions.show', $comm) }}" class="badge bg-light text-dark font-monospace border text-decoration-none" style="font-size: 0.65rem;">{{ $comm->commission_number }}</a>
                                <span class="badge bg-primary text-white" style="font-size:0.62rem; border-radius:4px; padding:1px 5px;">Yr {{ $dashSched['payout_year'] }}</span>
                                @if($comm->isGap())
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size:0.62rem; border-radius:4px; padding:1px 5px;">Gap</span>
                                @endif
                                @if($dashSched['month_number'] !== null)
                                    <span class="badge bg-dark text-white" style="font-size:0.62rem; border-radius:4px; padding:1px 5px;">Month {{ $dashSched['month_number'] }} &bull; {{ $dashSched['period_label'] }}</span>
                                @endif
                                @if($comm->isSpot())
                                    <span class="badge pill-override" style="font-size:0.62rem; border-radius:4px; padding:1px 5px;">Spot</span>
                                @else
                                    <span class="badge" style="font-size:0.62rem; background:#ccfbf1; color:#0f766e; border:1px solid #99f6e4; border-radius:4px; padding:1px 5px;">Regular</span>
                                @endif
                                <span class="{{ $comm->getStatusBadgeClass() }}" style="font-size: 0.65rem;">{{ $comm->status }}</span>
                            </div>
                            <div class="fw-bold text-dark text-truncate" style="font-size: 0.85rem;">
                                {{ $comm->deposit?->lead?->name ?? $comm->customer?->name ?? 'Lead Deposit' }}
                            </div>
                            <div class="text-muted num-tabular" style="font-size: 0.72rem;">
                                Base: ₹{{ number_format($comm->base_amount, 2) }} &bull; {{ $comm->created_at->format('d M Y') }}
                            </div>
                        </div>
                        <div class="text-end flex-shrink-0">
                            <div class="fw-bold text-success num-tabular" style="font-size: 0.95rem;">₹{{ number_format($comm->commission_amount, 2) }}</div>
                            <span class="badge bg-success-subtle text-success small num-tabular" style="font-size: 0.7rem;">{{ number_format($comm->rate, 2) }}%</span>
                        </div>
                    </div>
                    @endforeach
                </div>
                @else
                <div class="text-center py-5 text-muted p-3">
                    <i class="bi bi-cash-stack fs-1 d-block mb-2 text-secondary opacity-50"></i>
                    <p class="mb-1 fw-semibold">No commission records yet.</p>
                    <small>When deposits are booked from your leads, your commission will reflect here automatically.</small>
                </div>
                @endif
            </div>
        </div>
    </div>

    <!-- My Recent Leads -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <i class="bi bi-briefcase text-primary fs-5 flex-shrink-0"></i>
                    <h6 class="card-title m-0 fw-bold text-truncate">My Recent Leads</h6>
                </div>
                <a href="{{ route('agent.leads.index') }}" class="btn btn-sm btn-outline-secondary text-nowrap">View All</a>
            </div>
            <div class="card-body p-0">
                @if($recentLeads->isNotEmpty())
                <!-- Desktop Table View -->
                <div class="d-none d-md-block table-responsive border-0">
                    <table class="table table-hover align-middle mb-0 text-nowrap">
                        <thead>
                            <tr>
                                <th>Lead Name</th>
                                <th>Contact</th>
                                <th>Status</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recentLeads as $lead)
                            <tr>
                                <td>
                                    <div class="fw-semibold text-dark small text-truncate" style="max-width: 140px;">{{ $lead->name }}</div>
                                    <div class="text-muted" style="font-size:0.75rem;">
                                        <i class="bi bi-geo-alt text-danger me-1"></i>{{ $lead->branch?->name ?? '—' }} &bull; {{ $lead->interestedScheme?->name ?? 'General Inquiry' }}
                                    </div>
                                </td>
                                <td class="small num-tabular">
                                    {{ $lead->mobile }}
                                </td>
                                <td>
                                    <span class="{{ $lead->getStatusBadgeClass() }}">{{ $lead->status }}</span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('agent.leads.show', $lead) }}" class="btn btn-sm btn-outline-dark py-0 px-2" style="font-size:0.75rem;">
                                        View
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Lead Cards -->
                <div class="d-block d-md-none divide-y">
                    @foreach($recentLeads as $lead)
                    <div class="p-3 border-bottom">
                        <div class="d-flex align-items-start gap-2 mb-2">
                            <div class="bg-dark text-white d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 32px; height: 32px; font-size: 0.85rem;">
                                {{ strtoupper(substr($lead->name, 0, 1)) }}
                            </div>
                            <div class="flex-grow-1 min-w-0" style="min-width: 0;">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                    <a href="{{ route('agent.leads.show', $lead) }}" class="fw-bold text-dark text-decoration-none text-truncate" style="font-size: 0.88rem;">
                                        {{ $lead->name }}
                                    </a>
                                    <span class="{{ $lead->getStatusBadgeClass() }} flex-shrink-0" style="font-size: 0.68rem; padding: 2px 6px;">{{ $lead->status }}</span>
                                </div>
                                <div class="text-muted text-truncate" style="font-size: 0.73rem;">
                                    <i class="bi bi-geo-alt text-danger me-1"></i>{{ $lead->branch?->name ?? '—' }} &bull; {{ $lead->interestedScheme?->name ?? 'General Inquiry' }}
                                </div>
                            </div>
                        </div>
                        <div class="d-flex align-items-center justify-content-between gap-2 pt-1">
                            <a href="tel:{{ $lead->mobile }}" class="btn btn-outline-dark btn-sm py-1 px-2 d-inline-flex align-items-center gap-1 text-truncate" style="font-size: 0.75rem; max-width: 52%;">
                                <i class="bi bi-telephone text-success flex-shrink-0"></i>
                                <span class="text-truncate num-tabular">{{ $lead->mobile }}</span>
                            </a>
                            <a href="{{ route('agent.leads.show', $lead) }}" class="btn btn-primary btn-sm py-1 px-3 d-inline-flex align-items-center gap-1 flex-shrink-0" style="font-size: 0.75rem;">
                                <span>Details</span>
                                <i class="bi bi-chevron-right"></i>
                            </a>
                        </div>
                    </div>
                    @endforeach
                </div>
                @else
                <div class="text-center py-5 text-muted p-3">
                    <i class="bi bi-briefcase fs-1 d-block mb-2 text-secondary opacity-50"></i>
                    <p class="mb-1 fw-semibold">No leads added yet.</p>
                    <a href="{{ route('agent.leads.create') }}" class="btn btn-sm btn-primary mt-2">
                        <i class="bi bi-plus-lg me-1"></i> Add Your First Lead
                    </a>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
