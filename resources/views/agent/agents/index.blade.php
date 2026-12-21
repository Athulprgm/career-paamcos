@extends('superadmin.layouts.app')

@section('page-title', 'My Team / Downline Agents')

@section('content')
<style>
    /* ─── Enterprise Swiss Design System: Downline Agents ─────── */
    .agent-kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
        gap: 14px;
        margin-bottom: 20px;
    }
    .agent-kpi-card {
        background: var(--card-bg, #ffffff);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 12px;
        padding: 16px 18px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        min-height: 106px;
        transition: transform 0.2s cubic-bezier(0.4, 0, 0.2, 1), border-color 0.15s ease, box-shadow 0.15s ease;
        text-decoration: none !important;
        color: inherit;
        position: relative;
        box-shadow: var(--shadow-card);
    }
    .agent-kpi-card:hover {
        border-color: var(--color-primary, #14532D);
        transform: translateY(-2px);
        box-shadow: var(--shadow-hover);
        color: inherit;
    }
    .agent-kpi-card.is-active {
        border-color: var(--color-primary, #14532D) !important;
        border-width: 2px;
        background: var(--bs-primary-bg-subtle, #ECFDF5);
    }
    html.dark .agent-kpi-card.is-active {
        background: rgba(16, 185, 129, 0.08);
        border-color: #10B981 !important;
    }

    .agent-kpi-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
    }
    .agent-kpi-label {
        font-size: 0.76rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--text-muted, #64748b);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .agent-kpi-dot {
        width: 7px;
        height: 7px;
        border-radius: 50% !important;
        display: inline-block;
        flex-shrink: 0;
    }
    .agent-kpi-dot.dot-total { background: #64748b; }
    .agent-kpi-dot.dot-active { background: #059669; }
    .agent-kpi-dot.dot-pending { background: #d97706; }
    .agent-kpi-dot.dot-inactive { background: #94a3b8; }

    .agent-kpi-icon-pill {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.9rem;
        color: var(--text-muted, #64748b);
        background: var(--surface-subtle, #f8fafc);
        border: 1px solid var(--border-color, #e2e8f0);
    }
    .agent-kpi-card:hover .agent-kpi-icon-pill {
        color: var(--color-primary, #14532D);
        background: var(--card-bg, #ffffff);
        border-color: var(--color-primary, #14532D);
    }
    .agent-kpi-card.is-active .agent-kpi-icon-pill {
        color: #ffffff;
        background: var(--color-primary, #14532D);
        border-color: var(--color-primary, #14532D);
    }

    .agent-kpi-value {
        font-size: 1.45rem;
        font-weight: 700;
        line-height: 1.2;
        color: var(--text-heading, #0f172a);
        letter-spacing: -0.02em;
        font-variant-numeric: tabular-nums;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        margin: 6px 0 2px 0;
    }
    .agent-kpi-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 0.72rem;
        color: var(--text-muted, #64748b);
    }

    /* ─── Status Filter Pill Navigation ──────────────────────── */
    .status-pill-bar {
        display: flex;
        align-items: center;
        gap: 8px;
        overflow-x: auto;
        padding-bottom: 4px;
        scrollbar-width: none;
    }
    .status-pill-bar::-webkit-scrollbar {
        display: none;
    }
    .status-pill-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 6px 14px;
        border-radius: 9999px !important;
        font-size: 0.8rem;
        font-weight: 500;
        color: var(--text-muted, #475569);
        background: var(--card-bg, #ffffff);
        border: 1px solid var(--border-color, #e2e8f0);
        text-decoration: none !important;
        transition: all 0.15s ease;
        white-space: nowrap;
        box-shadow: var(--shadow-subtle);
    }
    .status-pill-btn:hover {
        background: var(--surface-subtle, #f8fafc);
        color: var(--text-heading, #0f172a);
        border-color: var(--border-strong, #cbd5e1);
    }
    .status-pill-btn.active {
        background: var(--color-primary, #14532D);
        color: #ffffff !important;
        border-color: var(--color-primary, #14532D);
    }
    .status-pill-btn .pill-count {
        font-size: 0.7rem;
        padding: 2px 7px;
        border-radius: 9999px !important;
        background: var(--surface-subtle, rgba(0, 0, 0, 0.05));
        font-weight: 600;
        font-variant-numeric: tabular-nums;
    }
    .status-pill-btn.active .pill-count {
        background: rgba(255, 255, 255, 0.22);
        color: #ffffff;
    }

    /* ─── Sleek Minimal Filter Bar ────────────────────────────── */
    .agent-filter-card {
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 12px !important;
        background: var(--card-bg, #ffffff);
        box-shadow: var(--shadow-card) !important;
    }
    .search-input-group {
        position: relative;
        min-width: 220px;
    }
    .search-input-group .search-icon {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--text-subtle, #94a3b8);
        font-size: 0.85rem;
        pointer-events: none;
    }
    .search-input-group .form-control {
        padding-left: 34px;
        border-color: var(--border-color, #e2e8f0);
        border-radius: 8px !important;
        font-size: 0.82rem;
        background: var(--card-bg, #ffffff);
        color: var(--text-body, #1e293b);
        height: 36px;
    }
    .search-input-group .form-control:focus {
        border-color: var(--color-primary, #14532D);
        box-shadow: 0 0 0 3px var(--color-primary-ring, rgba(20, 83, 45, 0.16)) !important;
    }
    .filter-select {
        border-color: var(--border-color, #e2e8f0);
        border-radius: 8px !important;
        font-size: 0.82rem;
        color: var(--text-body, #334155);
        background-color: var(--card-bg, #ffffff);
        padding-left: 11px;
        padding-right: 26px;
        height: 36px;
    }
    .filter-select:focus {
        border-color: var(--color-primary, #14532D);
        box-shadow: 0 0 0 3px var(--color-primary-ring, rgba(20, 83, 45, 0.16)) !important;
    }

    /* ─── Table Container & Avatars ──────────────────────────── */
    .agent-table-card {
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 14px !important;
        background: var(--card-bg, #ffffff);
        box-shadow: var(--shadow-card) !important;
        overflow: hidden;
    }
    .agent-table-card .table {
        margin-bottom: 0;
    }
    .agent-table-card .table th {
        background: var(--surface-subtle, #f8fafc);
        font-size: 0.72rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--text-muted, #475569);
        border-bottom: 1px solid var(--border-color, #e2e8f0);
        padding: 11px 14px;
        white-space: nowrap;
    }
    .agent-table-card .table td {
        padding: 12px 14px;
        vertical-align: middle;
        border-bottom: 1px solid var(--border-color, #e2e8f0);
    }
    .agent-table-card .table tbody tr:last-child td {
        border-bottom: none;
    }

    .agent-table-avatar {
        width: 38px;
        height: 38px;
        border-radius: 50% !important;
        background: linear-gradient(135deg, #14532D 0%, #0F3F22 100%);
        color: #FFFFFF;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        font-size: 0.86rem;
        flex-shrink: 0;
        border: 2px solid #FFFFFF;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
    }
    html.dark .agent-table-avatar {
        border-color: var(--card-bg, #111A15);
    }

    .agent-name-link {
        color: var(--text-heading, #0F172A);
        font-weight: 600;
        font-size: 0.88rem;
        transition: color 0.15s ease;
    }
    .agent-name-link:hover {
        color: var(--color-primary, #14532D);
    }
    html.dark .agent-name-link {
        color: #F8FAFC !important;
    }
    html.dark .agent-name-link:hover {
        color: #34D399 !important;
    }

    /* ─── Mobile Feed Item Card (< 768px) ────────────────────── */
    .mobile-feed-card {
        background: var(--card-bg, #FFFFFF);
        border-radius: var(--radius-lg, 12px);
        border: 1px solid var(--border-color, #E2E8E4);
        box-shadow: var(--shadow-card);
        padding: 14px;
        margin-bottom: 10px;
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .mobile-feed-card:hover {
        transform: translateY(-1px);
        box-shadow: var(--shadow-hover);
        border-color: var(--border-strong, #CBD5D0);
    }
    html.dark .mobile-feed-card {
        background: var(--card-bg, #111A15);
        border-color: var(--border-color, #1F3027);
    }
</style>

<!-- Clean Modern Page Header -->
<div class="page-header d-flex flex-wrap justify-content-between align-items-sm-center align-items-start gap-3 mb-3 mb-md-4">
    <div class="min-w-0">
        <h1 class="page-title mb-1 text-truncate">My Team / Downline Agents</h1>
        <div class="d-flex align-items-center flex-wrap gap-2 text-muted small">
            <span>Agent</span>
            <span class="text-muted">/</span>
            <span class="text-dark fw-semibold">Downline Network</span>
            <span class="text-muted">&middot;</span>
            <span class="badge bg-light text-dark border font-monospace num-tabular" title="Your Agent Code">
                <i class="bi bi-shield-check text-success me-1"></i>{{ $currentAgent->member_code ?? $currentAgent->agent_id }}
            </span>
            <span class="badge bg-light text-secondary border">
                <i class="bi bi-award text-muted me-1"></i>{{ $currentAgent->rank?->name ?? 'Agent' }} (Lvl {{ $currentAgent->rank?->level ?? 1 }})
            </span>
            @if(isset($totalTeamLeads) && $totalTeamLeads > 0)
            <span class="badge bg-light text-primary border num-tabular" title="Total Team Leads">
                <i class="bi bi-briefcase me-1"></i>{{ number_format((int) $totalTeamLeads) }} Team Leads
            </span>
            @endif
        </div>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('agent.agents.create') }}" class="btn btn-primary btn-sm text-nowrap d-inline-flex align-items-center gap-1.5 px-3 py-1.5 shadow-sm">
            <i class="bi bi-person-plus-fill"></i>
            <span>Add New Agent</span>
        </a>
    </div>
</div>

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show mb-3 mb-md-4 d-flex align-items-center gap-2 rounded-3 shadow-sm" role="alert">
    <i class="bi bi-check-circle-fill fs-5 text-success"></i>
    <div class="flex-grow-1">{{ session('success') }}</div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

@if(session('error'))
<div class="alert alert-danger alert-dismissible fade show mb-3 mb-md-4 d-flex align-items-center gap-2 rounded-3 shadow-sm" role="alert">
    <i class="bi bi-exclamation-triangle-fill fs-5 text-danger"></i>
    <div class="flex-grow-1">{{ session('error') }}</div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

<!-- Enterprise Swiss KPI Cards Grid -->
<div class="agent-kpi-grid">
    <a href="{{ route('agent.agents.index', request()->except(['status', 'page'])) }}"
       class="agent-kpi-card {{ !request('status') ? 'is-active' : '' }}"
       data-status=""
       title="View all recruited downline agents">
        <div class="agent-kpi-header">
            <span class="agent-kpi-label">
                <span class="agent-kpi-dot dot-total"></span>
                Total Network
            </span>
            <div class="agent-kpi-icon-pill">
                <i class="bi bi-people-fill"></i>
            </div>
        </div>
        <div class="agent-kpi-value">{{ number_format((int) ($totalDownlines ?? 0)) }}</div>
        <div class="agent-kpi-footer">
            <span>Direct sponsored team</span>
            <span class="fw-semibold text-primary">All</span>
        </div>
    </a>

    <a href="{{ route('agent.agents.index', array_merge(request()->except(['status', 'page']), ['status' => 'active'])) }}"
       class="agent-kpi-card {{ request('status') === 'active' ? 'is-active' : '' }}"
       data-status="active"
       title="Filter active agents earning commission">
        <div class="agent-kpi-header">
            <span class="agent-kpi-label">
                <span class="agent-kpi-dot dot-active"></span>
                Active Agents
            </span>
            <div class="agent-kpi-icon-pill text-success">
                <i class="bi bi-person-check-fill"></i>
            </div>
        </div>
        <div class="agent-kpi-value text-success">{{ number_format((int) ($activeDownlines ?? 0)) }}</div>
        <div class="agent-kpi-footer">
            <span>Active & earning</span>
            <span class="fw-semibold text-success">Active</span>
        </div>
    </a>

    <a href="{{ route('agent.agents.index', array_merge(request()->except(['status', 'page']), ['status' => 'pending'])) }}"
       class="agent-kpi-card {{ request('status') === 'pending' ? 'is-active' : '' }}"
       data-status="pending"
       title="Filter pending verification">
        <div class="agent-kpi-header">
            <span class="agent-kpi-label">
                <span class="agent-kpi-dot dot-pending"></span>
                Pending Approval
            </span>
            <div class="agent-kpi-icon-pill text-warning">
                <i class="bi bi-hourglass-split"></i>
            </div>
        </div>
        <div class="agent-kpi-value text-warning">{{ number_format((int) ($pendingDownlines ?? 0)) }}</div>
        <div class="agent-kpi-footer">
            <span>Awaiting admin check</span>
            <span class="fw-semibold text-warning">Pending</span>
        </div>
    </a>

    <a href="{{ route('agent.agents.index', array_merge(request()->except(['status', 'page']), ['status' => 'inactive'])) }}"
       class="agent-kpi-card {{ request('status') === 'inactive' ? 'is-active' : '' }}"
       data-status="inactive"
       title="Filter inactive or rejected accounts">
        <div class="agent-kpi-header">
            <span class="agent-kpi-label">
                <span class="agent-kpi-dot dot-inactive"></span>
                Inactive / Rejected
            </span>
            <div class="agent-kpi-icon-pill text-secondary">
                <i class="bi bi-person-dash-fill"></i>
            </div>
        </div>
        <div class="agent-kpi-value text-secondary">{{ number_format((int) ($inactiveDownlines ?? 0)) }}</div>
        <div class="agent-kpi-footer">
            <span>Dormant or rejected</span>
            <span class="fw-semibold text-secondary">Inactive</span>
        </div>
    </a>
</div>

@if($pendingDownlines > 0 && !request('status'))
<div class="alert alert-warning border border-warning-subtle d-flex flex-wrap align-items-center justify-content-between p-3 mb-3 mb-md-4 gap-2 rounded-3 shadow-sm">
    <div class="d-flex align-items-center gap-2.5">
        <i class="bi bi-hourglass-split fs-4 text-warning flex-shrink-0"></i>
        <div>
            <div class="fw-bold text-dark">
                <span class="num-tabular">{{ $pendingDownlines }}</span> Recruited Agent{{ $pendingDownlines > 1 ? 's' : '' }} Pending Verification
            </div>
            <div class="small text-muted">Newly recruited agents require Super Admin verification before they can generate business and earn multi-tier commissions.</div>
        </div>
    </div>
    <a href="{{ route('agent.agents.index', ['status' => 'pending']) }}" class="btn btn-warning btn-sm text-nowrap fw-semibold px-3">
        Review Pending
    </a>
</div>
@endif

<!-- Quick Status Filter Pill Bar (Available on Desktop & Mobile) -->
<div class="status-pill-bar mb-3">
    <a href="{{ route('agent.agents.index', request()->except(['status', 'page'])) }}"
       class="status-pill-btn {{ !request('status') ? 'active' : '' }}"
       data-status="">
        <span>All Team</span>
        <span class="pill-count">{{ number_format((int) ($totalDownlines ?? 0)) }}</span>
    </a>
    <a href="{{ route('agent.agents.index', array_merge(request()->except(['status', 'page']), ['status' => 'active'])) }}"
       class="status-pill-btn {{ request('status') === 'active' ? 'active' : '' }}"
       data-status="active">
        <span class="agent-kpi-dot dot-active"></span>
        <span>Active</span>
        <span class="pill-count">{{ number_format((int) ($activeDownlines ?? 0)) }}</span>
    </a>
    <a href="{{ route('agent.agents.index', array_merge(request()->except(['status', 'page']), ['status' => 'pending'])) }}"
       class="status-pill-btn {{ request('status') === 'pending' ? 'active' : '' }}"
       data-status="pending">
        <span class="agent-kpi-dot dot-pending"></span>
        <span>Pending</span>
        <span class="pill-count">{{ number_format((int) ($pendingDownlines ?? 0)) }}</span>
    </a>
    <a href="{{ route('agent.agents.index', array_merge(request()->except(['status', 'page']), ['status' => 'inactive'])) }}"
       class="status-pill-btn {{ request('status') === 'inactive' ? 'active' : '' }}"
       data-status="inactive">
        <span class="agent-kpi-dot dot-inactive"></span>
        <span>Inactive / Rejected</span>
        <span class="pill-count">{{ number_format((int) ($inactiveDownlines ?? 0)) }}</span>
    </a>
</div>

<!-- Search & Filter Card -->
<div class="agent-filter-card mb-3 mb-md-4 p-3">
    <form id="agentFiltersForm" method="GET" action="{{ route('agent.agents.index') }}" class="row g-2 align-items-center" data-live-filter="false">
        <div class="col-12 col-md-6 col-lg-5">
            <div class="search-input-group position-relative">
                <i class="bi bi-search search-icon"></i>
                <input type="text"
                       id="agentSearchInput"
                       name="search"
                       class="form-control pe-5"
                       placeholder="Search by name, agent ID, mobile, or email..."
                       value="{{ request('search') }}"
                       autocomplete="off">
                
                <!-- Inline Search Spinner & Clear Button -->
                <div class="position-absolute end-0 top-50 translate-middle-y d-flex align-items-center pe-2" style="z-index: 5;">
                    <span id="agentSearchSpinner" class="spinner-border spinner-border-sm text-primary me-1 d-none" role="status" style="width: 0.85rem; height: 0.85rem;" aria-hidden="true"></span>
                    <button type="button"
                            id="clearAgentSearchBtn"
                            class="btn btn-link btn-sm text-muted p-0 border-0 {{ request('search') ? '' : 'd-none' }}"
                            title="Clear search"
                            style="line-height: 1; text-decoration: none;">
                        <i class="bi bi-x-circle-fill"></i>
                    </button>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-3 col-lg-3">
            <select id="agentStatusFilter" name="status" class="form-select filter-select">
                <option value="">All Statuses</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending Verification</option>
                <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive / Rejected</option>
            </select>
        </div>

        <div class="col-12 col-md-3 col-lg-4 d-flex align-items-center justify-content-md-end gap-2">
            <span id="agentResultCountBadge" class="small text-muted me-auto d-none d-lg-inline-block num-tabular">
                {{ $downlines->total() === 1 ? '1 agent found' : number_format($downlines->total()).' agents found' }}
            </span>
            <button type="submit" class="btn btn-sm btn-primary flex-fill flex-md-grow-0 text-nowrap d-inline-flex align-items-center justify-content-center gap-1 px-3">
                <i class="bi bi-funnel"></i>
                <span>Filter</span>
            </button>
            <a href="{{ route('agent.agents.index') }}"
               id="resetAgentFiltersBtn"
               class="btn btn-sm btn-outline-secondary flex-fill flex-md-grow-0 text-nowrap d-inline-flex align-items-center justify-content-center gap-1 px-2.5 {{ request()->hasAny(['search', 'status']) ? '' : 'd-none' }}">
                <i class="bi bi-arrow-counterclockwise"></i>
                <span>Reset</span>
            </a>
        </div>
    </form>
</div>

<!-- Downline Agents Table Container -->
<div id="agentsTableContainer" class="agent-table-card position-relative">
    @include('agent.agents.partials.table', ['downlines' => $downlines])
</div>
@endsection

@push('scripts')
<script>
(function() {
    const form = document.getElementById('agentFiltersForm');
    if (!form) return;

    const searchInput = document.getElementById('agentSearchInput');
    const clearSearchBtn = document.getElementById('clearAgentSearchBtn');
    const searchSpinner = document.getElementById('agentSearchSpinner');
    const resetFiltersBtn = document.getElementById('resetAgentFiltersBtn');
    const tableContainer = document.getElementById('agentsTableContainer');
    const statusFilter = document.getElementById('agentStatusFilter');
    const countBadge = document.getElementById('agentResultCountBadge');

    let debounceTimer = null;
    let abortController = null;

    function hasActiveFilters() {
        return (searchInput && searchInput.value.trim() !== '') ||
               (statusFilter && statusFilter.value !== '');
    }

    function syncResetButton() {
        if (!resetFiltersBtn) return;
        if (hasActiveFilters()) {
            resetFiltersBtn.classList.remove('d-none');
        } else {
            resetFiltersBtn.classList.add('d-none');
        }
    }

    function syncClearButton() {
        if (!clearSearchBtn || !searchInput) return;
        if (searchInput.value.length > 0) {
            clearSearchBtn.classList.remove('d-none');
        } else {
            clearSearchBtn.classList.add('d-none');
        }
    }

    function syncActiveStatusUi(currentStatus) {
        // Sync Status Pills
        document.querySelectorAll('.status-pill-btn').forEach(pill => {
            const pillStatus = pill.getAttribute('data-status') || '';
            if (pillStatus === (currentStatus || '')) {
                pill.classList.add('active');
            } else {
                pill.classList.remove('active');
            }
        });

        // Sync KPI Cards
        document.querySelectorAll('.agent-kpi-card').forEach(card => {
            const cardStatus = card.getAttribute('data-status') || '';
            if (cardStatus === (currentStatus || '')) {
                card.classList.add('is-active');
            } else {
                card.classList.remove('is-active');
            }
        });

        // Sync Dropdown Select
        if (statusFilter && statusFilter.value !== (currentStatus || '')) {
            statusFilter.value = currentStatus || '';
        }
    }

    function performSearch(targetUrl = null) {
        if (abortController) {
            abortController.abort();
        }
        abortController = new AbortController();

        let fetchUrl;
        if (targetUrl) {
            fetchUrl = new URL(targetUrl, window.location.origin);
        } else {
            fetchUrl = new URL(form.getAttribute('action') || window.location.pathname, window.location.origin);
            const formData = new FormData(form);
            for (const [key, value] of formData.entries()) {
                if (value !== '') {
                    fetchUrl.searchParams.set(key, value);
                }
            }
        }

        const currentStatus = fetchUrl.searchParams.get('status') || '';
        syncActiveStatusUi(currentStatus);

        if (searchSpinner) searchSpinner.classList.remove('d-none');
        if (tableContainer) {
            tableContainer.style.transition = 'opacity 0.15s ease';
            tableContainer.style.opacity = '0.55';
        }

        fetch(fetchUrl.toString(), {
            method: 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            signal: abortController.signal
        })
        .then(response => {
            if (!response.ok) throw new Error('Live search request failed');
            return response.json();
        })
        .then(data => {
            if (tableContainer && data.html !== undefined) {
                tableContainer.innerHTML = data.html;
            }
            if (countBadge && data.count_text) {
                countBadge.textContent = data.count_text;
            }
            window.history.replaceState({}, '', fetchUrl.toString());
            syncResetButton();
        })
        .catch(err => {
            if (err.name === 'AbortError') return;
            console.error('Realtime search error:', err);
        })
        .finally(() => {
            if (searchSpinner) searchSpinner.classList.add('d-none');
            if (tableContainer) tableContainer.style.opacity = '1';
        });
    }

    // Realtime typing search with responsive 250ms debounce
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            syncClearButton();
            if (debounceTimer) clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                performSearch();
            }, 250);
        });

        searchInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                if (debounceTimer) clearTimeout(debounceTimer);
                performSearch();
            }
        });
    }

    // Clear search button
    if (clearSearchBtn) {
        clearSearchBtn.addEventListener('click', function() {
            if (searchInput) {
                searchInput.value = '';
                searchInput.focus();
                syncClearButton();
                if (debounceTimer) clearTimeout(debounceTimer);
                performSearch();
            }
        });
    }

    // Status dropdown change triggers immediately
    if (statusFilter) {
        statusFilter.addEventListener('change', function() {
            if (debounceTimer) clearTimeout(debounceTimer);
            performSearch();
        });
    }

    // Status pill bar click handling
    document.querySelectorAll('.status-pill-btn, .agent-kpi-card').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const chosenStatus = this.getAttribute('data-status') || '';
            if (statusFilter) statusFilter.value = chosenStatus;
            syncActiveStatusUi(chosenStatus);
            if (debounceTimer) clearTimeout(debounceTimer);
            performSearch();
        });
    });

    // Form submit prevention
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        if (debounceTimer) clearTimeout(debounceTimer);
        performSearch();
    });

    // Global reset function
    window.resetAgentFilters = function() {
        if (searchInput) searchInput.value = '';
        if (statusFilter) statusFilter.value = '';
        syncClearButton();
        syncActiveStatusUi('');
        if (debounceTimer) clearTimeout(debounceTimer);
        performSearch();
    };

    if (resetFiltersBtn) {
        resetFiltersBtn.addEventListener('click', function(e) {
            e.preventDefault();
            window.resetAgentFilters();
        });
    }

    // Realtime pagination click interception
    if (tableContainer) {
        tableContainer.addEventListener('click', function(e) {
            const pageLink = e.target.closest('.pagination a');
            if (pageLink && pageLink.href) {
                e.preventDefault();
                performSearch(pageLink.href);
                tableContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    }
})();
</script>
@endpush