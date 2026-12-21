@extends('superadmin.layouts.app')

@section('page-title', 'Agent Profile — ' . $agent->name)

@section('content')
@php
    $agentDisplayCode = $agent->member_code ?? $agent->agent_id;
    $agentInitials = collect(preg_split('/\s+/', trim((string) $agent->name)))
        ->filter()
        ->take(2)
        ->map(fn ($word) => strtoupper(substr($word, 0, 1)))
        ->implode('') ?: 'A';
    $agentCoverImg = $agent->id_cover_url;
    $activeCustomersDisplay = (int) ($activeCustomersCount ?? 0);
    $totalCustomersDisplay = (int) ($totalCustomersCount ?? $activeCustomersDisplay);
    $downlineCount = $agent->downlineAgents->count();
    $isSuperAdmin = auth()->user()->isSuperAdmin();
    $pendingChangeReq = $pendingProfileRequest ?? null;
    $progressPct = (float) ($targetAchievement['progress_percentage'] ?? 0);
@endphp

<style>
    /* ─── Agent Profile Executive Workspace ───────────────────────────────── */
    .ap-header {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        margin-bottom: 20px;
        padding-bottom: 16px;
        border-bottom: 1px solid var(--border-color);
    }
    .ap-header-main {
        min-width: 0;
        flex: 1 1 320px;
    }
    .ap-title-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        margin-top: 4px;
    }
    .ap-title {
        font-size: 1.4rem;
        font-weight: 700;
        color: var(--text-heading);
        letter-spacing: -0.02em;
        line-height: 1.2;
        margin: 0;
        overflow-wrap: anywhere;
    }
    .ap-subtitle-meta {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px 14px;
        margin-top: 6px;
        font-size: 0.8rem;
        color: var(--text-muted);
    }
    .ap-code-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 2px 10px;
        border-radius: 9999px;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.76rem;
        font-weight: 600;
        background: var(--surface-subtle);
        color: var(--text-heading);
        border: 1px solid var(--border-color);
        cursor: pointer;
        transition: border-color 0.15s ease, background-color 0.15s ease, color 0.15s ease;
    }
    .ap-code-pill:hover {
        border-color: var(--color-accent);
        color: var(--color-primary);
        background: var(--color-primary-light);
    }
    .ap-header-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
    }

    /* Alert Callout Banners */
    .ap-callout {
        border-radius: 14px;
        border: 1px solid var(--border-color);
        border-left: 4px solid #D97706;
        background: var(--card-bg);
        box-shadow: var(--shadow-card);
        padding: 16px 20px;
        margin-bottom: 18px;
    }
    .ap-callout-amber {
        background: linear-gradient(90deg, rgba(245, 158, 11, 0.10) 0%, var(--card-bg) 42%);
        border-color: rgba(245, 158, 11, 0.35);
        border-left-color: #D97706;
    }
    html.dark .ap-callout-amber {
        background: linear-gradient(90deg, rgba(245, 158, 11, 0.16) 0%, var(--card-bg) 48%);
        border-color: rgba(251, 191, 36, 0.28);
        border-left-color: #FBBF24;
    }

    /* KPI Strip */
    .ap-kpi-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 16px;
        box-shadow: var(--shadow-card);
        padding: 18px 20px;
        height: 100%;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 12px;
        min-width: 0;
        position: relative;
        overflow: hidden;
        transition: transform 0.18s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.18s ease, border-color 0.18s ease;
    }
    .ap-kpi-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: var(--kpi-accent, var(--color-primary));
        opacity: 0;
        transition: opacity 0.2s ease;
    }
    .ap-kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-hover);
        border-color: var(--border-strong);
    }
    .ap-kpi-card:hover::before {
        opacity: 1;
    }
    .ap-kpi-emerald { --kpi-accent: #059669; }
    .ap-kpi-sky { --kpi-accent: #0284C7; }
    .ap-kpi-amber { --kpi-accent: #D97706; }
    .ap-kpi-primary { --kpi-accent: var(--color-primary); }

    .ap-kpi-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }
    .ap-kpi-label {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--text-muted);
    }
    .ap-kpi-value {
        font-size: 1.45rem;
        font-weight: 700;
        color: var(--text-heading);
        line-height: 1.2;
        letter-spacing: -0.02em;
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .ap-kpi-value.is-text {
        font-size: 1.15rem;
        line-height: 1.28;
    }
    .ap-kpi-sub {
        font-size: 0.78rem;
        color: var(--text-muted);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
        line-height: 1.35;
    }
    .ap-kpi-chip {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 1px 8px;
        border-radius: 9999px;
        font-size: 0.72rem;
        font-weight: 600;
        background: var(--surface-subtle);
        color: var(--text-secondary);
        border: 1px solid var(--border-color);
    }

    /* Sticky Left Column on Desktop */
    @media (min-width: 1200px) {
        .ap-sticky-col {
            position: sticky;
            top: 76px;
        }
    }

    /* Left Column: Profile Identity Card */
    .ap-profile-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 18px;
        box-shadow: var(--shadow-card);
        overflow: hidden;
    }
    .ap-profile-cover {
        position: relative;
        width: 100%;
        aspect-ratio: 1024 / 341;
        min-height: 108px;
        overflow: hidden;
        background: linear-gradient(135deg, #062C1E 0%, #14532D 58%, #0F766E 100%);
    }
    .ap-profile-cover img {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
        object-position: center;
        display: block;
    }
    .ap-profile-cover::after {
        content: '';
        position: absolute;
        inset: auto 0 0 0;
        height: 28%;
        background: linear-gradient(to top, rgba(6, 44, 30, 0.24), transparent);
        pointer-events: none;
    }
    .ap-profile-body {
        padding: 0 22px 22px 22px;
    }
    /* Keep avatar overlap compact so the cover banner wordmark stays unobstructed */
    .ap-avatar-wrap {
        position: relative;
        width: 76px;
        height: 76px;
        margin: -22px auto 12px auto;
        z-index: 3;
    }
    .ap-avatar-img,
    .ap-avatar-fallback {
        width: 76px;
        height: 76px;
        border-radius: 50%;
        border: 4px solid var(--card-bg);
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.14);
        display: flex;
        align-items: center;
        justify-content: center;
        object-fit: cover;
        background: linear-gradient(135deg, #14532D 0%, #059669 100%);
        color: #FFFFFF;
        font-size: 1.55rem;
        font-weight: 700;
        letter-spacing: 0.02em;
    }
    .ap-avatar-dot {
        position: absolute;
        right: 3px;
        bottom: 3px;
        width: 16px;
        height: 16px;
        border-radius: 50%;
        border: 3px solid var(--card-bg);
        background: #10B981;
    }
    .ap-avatar-dot.is-pending { background: #F59E0B; }
    .ap-avatar-dot.is-inactive { background: #64748B; }
    .ap-avatar-dot.is-rejected { background: #EF4444; }

    .ap-profile-name {
        font-size: 1.15rem;
        font-weight: 700;
        color: var(--text-heading);
        line-height: 1.25;
        margin: 0 0 6px 0;
        overflow-wrap: anywhere;
    }
    .ap-contact-bar {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
        gap: 8px;
        margin: 14px 0 18px 0;
    }
    .ap-contact-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 8px 12px;
        border-radius: 10px;
        font-size: 0.8rem;
        font-weight: 600;
        border: 1px solid var(--border-color);
        background: var(--surface-subtle);
        color: var(--text-heading);
        text-decoration: none;
        transition: all 0.15s ease;
    }
    .ap-contact-btn:hover {
        background: var(--color-primary-light);
        border-color: var(--color-accent);
        color: var(--color-primary);
    }
    html.dark .ap-contact-btn:hover {
        color: #34D399;
    }

    /* Profile Metadata Rows */
    .ap-meta-list {
        border-top: 1px solid var(--border-color);
        padding-top: 14px;
        display: flex;
        flex-direction: column;
        gap: 12px;
    }
    .ap-meta-item {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        min-width: 0;
    }
    .ap-meta-icon {
        width: 32px;
        height: 32px;
        border-radius: 9px;
        background: var(--surface-subtle);
        border: 1px solid var(--border-color);
        color: var(--text-muted);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.85rem;
        flex-shrink: 0;
        margin-top: 1px;
    }
    .ap-meta-content {
        min-width: 0;
        flex: 1;
    }
    .ap-meta-label {
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--text-muted);
        line-height: 1.2;
        margin-bottom: 2px;
    }
    .ap-meta-value {
        font-size: 0.84rem;
        font-weight: 500;
        color: var(--text-heading);
        line-height: 1.42;
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    /* Hierarchy Lineage Timeline */
    .ap-lineage {
        position: relative;
        display: flex;
        flex-direction: column;
        gap: 0;
    }
    .ap-lineage-step {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        position: relative;
        padding-bottom: 16px;
    }
    .ap-lineage-step:last-child {
        padding-bottom: 0;
    }
    .ap-lineage-step:not(:last-child)::before {
        content: '';
        position: absolute;
        left: 15px;
        top: 32px;
        bottom: 0;
        width: 2px;
        background: var(--border-color);
    }
    .ap-lineage-dot {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.85rem;
        flex-shrink: 0;
        background: var(--surface-subtle);
        border: 1px solid var(--border-color);
        color: var(--text-muted);
        position: relative;
        z-index: 1;
    }
    .ap-lineage-dot.is-current {
        background: var(--color-primary);
        border-color: var(--color-primary);
        color: #FFFFFF;
        box-shadow: 0 0 0 4px var(--color-primary-light);
    }
    html.dark .ap-lineage-dot.is-current {
        background: #059669;
        border-color: #10B981;
    }
    .ap-lineage-card {
        flex: 1;
        min-width: 0;
        background: var(--surface-subtle);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 10px 12px;
    }
    .ap-lineage-card.is-current {
        background: var(--color-primary-light);
        border-color: var(--color-primary-border, rgba(5, 150, 105, 0.32));
    }

    /* Quick Modules List */
    .ap-quick-link {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 11px 18px;
        color: var(--text-body);
        text-decoration: none;
        border-bottom: 1px solid var(--border-color);
        transition: background-color 0.15s ease, color 0.15s ease;
    }
    .ap-quick-link:last-child {
        border-bottom: none;
    }
    .ap-quick-link:hover {
        background: var(--surface-subtle);
        color: var(--color-primary);
    }
    html.dark .ap-quick-link:hover {
        color: #34D399;
    }
    .ap-quick-link-icon {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.9rem;
        background: var(--surface-subtle);
        color: var(--text-secondary);
        border: 1px solid var(--border-color);
        flex-shrink: 0;
    }
    .ap-quick-link:hover .ap-quick-link-icon {
        background: var(--color-primary-light);
        color: var(--color-primary);
        border-color: var(--color-accent);
    }
    html.dark .ap-quick-link:hover .ap-quick-link-icon {
        color: #34D399;
    }

    /* Agent Portal Access Card */
    .ap-portal-card {
        background: var(--card-bg);
        border: 1px solid rgba(5, 150, 105, 0.28);
        border-radius: 16px;
        box-shadow: var(--shadow-card);
        overflow: hidden;
    }
    .ap-portal-header {
        padding: 16px 22px;
        background: linear-gradient(90deg, rgba(16, 185, 129, 0.10) 0%, rgba(16, 185, 129, 0.02) 100%);
        border-bottom: 1px solid rgba(5, 150, 105, 0.18);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    html.dark .ap-portal-card {
        border-color: rgba(52, 211, 153, 0.26);
    }
    html.dark .ap-portal-header {
        background: linear-gradient(90deg, rgba(16, 185, 129, 0.16) 0%, rgba(16, 185, 129, 0.04) 100%);
        border-bottom-color: rgba(52, 211, 153, 0.20);
    }
    .ap-portal-input {
        background: var(--surface-subtle) !important;
        color: var(--text-heading) !important;
        border-color: var(--border-color) !important;
        font-size: 0.82rem;
        cursor: text;
    }
    .ap-portal-prefix {
        background: var(--surface-subtle) !important;
        color: var(--text-muted) !important;
        border-color: var(--border-color) !important;
    }

    /* Target Stat Tiles & Composition Cards */
    .ap-target-tile {
        background: var(--surface-subtle);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 13px 14px;
        height: 100%;
    }
    .ap-comp-card {
        background: var(--surface-subtle);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 14px 16px;
        height: 100%;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 8px;
    }
    .ap-progress-track {
        height: 10px;
        border-radius: 9999px;
        background: var(--surface-muted, #E2E8E4);
        overflow: hidden;
    }
    .ap-progress-track.is-sm {
        height: 6px;
    }
    .ap-progress-fill {
        height: 100%;
        border-radius: 9999px;
        transition: width 0.45s cubic-bezier(0.22, 1, 0.36, 1);
    }
    .ap-progress-fill.is-emerald {
        background: linear-gradient(90deg, #059669 0%, #10B981 100%);
    }
    .ap-progress-fill.is-primary {
        background: linear-gradient(90deg, #14532D 0%, #059669 100%);
    }
    html.dark .ap-progress-fill.is-primary {
        background: linear-gradient(90deg, #059669 0%, #34D399 100%);
    }
    .ap-progress-fill.is-sky {
        background: linear-gradient(90deg, #0284C7 0%, #38BDF8 100%);
    }
    .ap-progress-fill.is-amber {
        background: linear-gradient(90deg, #D97706 0%, #F59E0B 100%);
    }

    /* Callout boxes inside Target Card */
    .ap-condition-box {
        border-radius: 12px;
        padding: 12px 16px;
        font-size: 0.825rem;
        border: 1px solid var(--border-color);
    }
    .ap-condition-box.is-warning {
        background: rgba(245, 158, 11, 0.09);
        border-color: rgba(245, 158, 11, 0.28);
        color: var(--text-body);
    }
    .ap-condition-box.is-success {
        background: rgba(16, 185, 129, 0.10);
        border-color: rgba(16, 185, 129, 0.28);
        color: var(--text-body);
    }

    /* Subtle shortcut chips in Target Card */
    .ap-shortcut-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 11px;
        border-radius: 9999px;
        font-size: 0.76rem;
        font-weight: 600;
        background: var(--surface-subtle);
        border: 1px solid var(--border-color);
        color: var(--text-heading);
        text-decoration: none;
        transition: all 0.15s ease;
    }
    .ap-shortcut-chip:hover {
        background: var(--color-primary-light);
        border-color: var(--color-accent);
        color: var(--color-primary);
    }
    html.dark .ap-shortcut-chip:hover {
        color: #34D399;
    }

    /* Compact Table Row Avatars */
    .ap-row-avatar {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        background: linear-gradient(135deg, #14532D 0%, #059669 100%);
        color: #FFFFFF;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.76rem;
        font-weight: 700;
        flex-shrink: 0;
    }
    .ap-empty-state {
        padding: 34px 20px;
        text-align: center;
        color: var(--text-muted);
    }
    .ap-empty-icon {
        width: 48px;
        height: 48px;
        border-radius: 14px;
        margin: 0 auto 10px auto;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.35rem;
        background: var(--surface-subtle);
        border: 1px solid var(--border-color);
        color: var(--text-muted);
    }

    /* Subtle dark-mode overrides for theme-safe headers */
    html.dark .ap-dropdown-menu .dropdown-item {
        color: var(--text-body);
    }
</style>

{{-- ── 1. Executive Page Header ───────────────────────────────────────────── --}}
<div class="ap-header">
    <div class="ap-header-main">
        <div class="page-breadcrumb">
            People / <a href="{{ route('admin.agents.index') }}">Agents</a> / <span class="font-monospace">{{ $agentDisplayCode }}</span>
        </div>
        <div class="ap-title-row">
            <h1 class="ap-title">{{ $agent->name }}</h1>
            @if($agent->status === 'active')
                <span class="badge-active">Active Agent</span>
            @elseif($agent->status === 'pending')
                <span class="badge-pending"><i class="bi bi-hourglass-split me-1"></i>Pending Verification</span>
            @elseif($agent->status === 'rejected')
                <span class="badge-inactive">Rejected</span>
            @else
                <span class="badge-inactive">Inactive</span>
            @endif
        </div>
        <div class="ap-subtitle-meta">
            <button type="button" class="ap-code-pill" onclick="copyAgentCode('{{ $agentDisplayCode }}', this)" title="Copy Agent ID">
                <i class="bi bi-upc-scan text-muted"></i>
                <span>{{ $agentDisplayCode }}</span>
                <i class="bi bi-clipboard opacity-75" style="font-size: 0.7rem;"></i>
            </button>
            @if($agent->rank)
                <span><i class="bi bi-award me-1 text-success"></i>{{ $agent->rank->name }} (Lvl {{ $agent->rank->level }})</span>
            @endif
            @if($agent->place)
                <span><i class="bi bi-geo-alt me-1 text-muted"></i>{{ $agent->place }}</span>
            @endif
            <span><i class="bi bi-compass me-1 text-muted"></i>{{ $agent->branch?->name ?? 'Free Field Worker' }}</span>
        </div>
    </div>

    <div class="ap-header-actions">
        <button type="button" class="btn btn-outline-success btn-sm d-inline-flex align-items-center gap-1"
                onclick="copyAgentLoginLink(true)" title="Copy Direct Login Link to Clipboard">
            <i class="bi bi-key-fill"></i>
            <span>Copy Login Link</span>
        </button>

        <a href="{{ route('admin.agents.edit', $agent) }}" class="btn btn-dark btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-pencil"></i>
            <span>Edit Profile</span>
        </a>

        <div class="dropdown">
            <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle d-inline-flex align-items-center gap-1"
                    data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-three-dots-vertical"></i>
                <span>Actions</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end border shadow-sm p-2 ap-dropdown-menu" style="min-width: 220px;">
                @if($isSuperAdmin && $agent->status === 'pending')
                    <li>
                        <form action="{{ route('admin.agents.accept', $agent) }}" method="POST"
                              data-confirm="Verify and accept agent '{{ $agent->name }}' into active service?"
                              data-confirm-title="Verify & Accept Agent"
                              data-confirm-type="success"
                              data-confirm-btn="Verify & Accept">
                            @csrf
                            <button type="submit" class="dropdown-item rounded-2 py-2 d-flex align-items-center gap-2 text-success fw-semibold">
                                <i class="bi bi-check-circle"></i>
                                <span>Verify &amp; Accept</span>
                            </button>
                        </form>
                    </li>
                    <li>
                        <form action="{{ route('admin.agents.reject', $agent) }}" method="POST"
                              data-confirm="Reject recruited agent '{{ $agent->name }}'?"
                              data-confirm-title="Reject Agent"
                              data-confirm-type="danger"
                              data-confirm-btn="Reject">
                            @csrf
                            <button type="submit" class="dropdown-item rounded-2 py-2 d-flex align-items-center gap-2 text-danger fw-semibold">
                                <i class="bi bi-x-circle"></i>
                                <span>Reject Agent</span>
                            </button>
                        </form>
                    </li>
                    <li><hr class="dropdown-divider my-1"></li>
                @endif
                <li>
                    <a href="{{ route('admin.leads.index', ['agent_id' => $agent->id]) }}" class="dropdown-item rounded-2 py-2 d-flex align-items-center justify-content-between gap-2">
                        <span class="d-flex align-items-center gap-2"><i class="bi bi-briefcase text-muted"></i> Agent Leads</span>
                        <span class="badge bg-light text-dark border rounded-pill num-tabular">{{ $totalLeadsCount }}</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.career.agent-performance', $agent) }}" class="dropdown-item rounded-2 py-2 d-flex align-items-center gap-2">
                        <i class="bi bi-graph-up text-muted"></i>
                        <span>Career Details</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.targets.agents.show', $agent) }}" class="dropdown-item rounded-2 py-2 d-flex align-items-center gap-2">
                        <i class="bi bi-crosshair text-success"></i>
                        <span>FY Targets</span>
                    </a>
                </li>
                <li>
                    @if($agent->shareAccount)
                        <a href="{{ route('admin.shares.show', $agent->shareAccount) }}" class="dropdown-item rounded-2 py-2 d-flex align-items-center justify-content-between gap-2">
                            <span class="d-flex align-items-center gap-2"><i class="bi bi-pie-chart text-muted"></i> Shares</span>
                            <span class="badge bg-light text-dark border rounded-pill num-tabular">{{ number_format($agent->shareAccount->total_shares) }}</span>
                        </a>
                    @else
                        <a href="{{ route('admin.shares.create', ['holder_type' => 'AGENT', 'holder_id' => $agent->id]) }}" class="dropdown-item rounded-2 py-2 d-flex align-items-center gap-2">
                            <i class="bi bi-pie-chart text-muted"></i>
                            <span>Allocate Shares</span>
                        </a>
                    @endif
                </li>
                @if($agent->status !== 'pending')
                    <li><hr class="dropdown-divider my-1"></li>
                    <li>
                        <form action="{{ route('admin.agents.toggle-status', $agent) }}" method="POST"
                              data-confirm="Are you sure you want to {{ $agent->status === 'active' ? 'deactivate' : 'activate' }} this agent?"
                              data-confirm-title="{{ $agent->status === 'active' ? 'Deactivate Agent' : 'Activate Agent' }}"
                              data-confirm-type="{{ $agent->status === 'active' ? 'danger' : 'success' }}"
                              data-confirm-btn="{{ $agent->status === 'active' ? 'Deactivate' : 'Activate' }}">
                            @csrf
                            <button type="submit" class="dropdown-item rounded-2 py-2 d-flex align-items-center gap-2 {{ $agent->status === 'active' ? 'text-danger' : 'text-success' }}">
                                <i class="bi {{ $agent->status === 'active' ? 'bi-person-slash' : 'bi-person-check' }}"></i>
                                <span>{{ $agent->status === 'active' ? 'Deactivate' : 'Activate' }}</span>
                            </button>
                        </form>
                    </li>
                @endif
                @if($isSuperAdmin)
                    <li><hr class="dropdown-divider my-1"></li>
                    <li>
                        <form action="{{ route('admin.agents.destroy', $agent) }}" method="POST"
                              data-confirm="Are you sure you want to delete agent '{{ $agent->name }}' ({{ $agent->agent_id }})? This action cannot be undone."
                              data-confirm-title="Delete Agent"
                              data-confirm-type="danger"
                              data-confirm-btn="Delete Agent">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="dropdown-item rounded-2 py-2 d-flex align-items-center gap-2 text-danger fw-semibold">
                                <i class="bi bi-trash"></i>
                                <span>Delete</span>
                            </button>
                        </form>
                    </li>
                @endif
            </ul>
        </div>

        <a href="{{ route('admin.agents.index') }}" class="btn btn-outline-dark btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Back</span>
        </a>
    </div>
</div>

{{-- ── 2. Conditional Pending Alerts ──────────────────────────────────────── --}}
@if($pendingChangeReq)
<div class="ap-callout ap-callout-amber d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div class="d-flex align-items-start gap-3">
        <div class="icon-badge-box icon-badge-warning">
            <i class="bi bi-exclamation-triangle-fill"></i>
        </div>
        <div>
            <div class="fw-bold text-heading">
                Pending Profile Change Request #{{ $pendingChangeReq->request_number }}
                @if($pendingChangeReq->is_urgent)
                    <span class="badge bg-danger text-white ms-1 rounded-pill" style="font-size:0.68rem;">Urgent</span>
                @endif
            </div>
            @if($pendingChangeReq->reason)
                <div class="small text-muted mt-1"><em>"{{ Str::limit($pendingChangeReq->reason, 110) }}"</em></div>
            @endif
        </div>
    </div>
    @if($isSuperAdmin)
        <a href="{{ route('superadmin.agent-requests.show', $pendingChangeReq) }}" class="btn btn-warning btn-sm fw-bold rounded-pill px-3">
            <i class="bi bi-box-arrow-up-right me-1"></i> Review Request
        </a>
    @endif
</div>
@endif

@if($agent->status === 'pending')
<div class="ap-callout ap-callout-amber d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div class="d-flex align-items-start gap-3">
        <div class="icon-badge-box icon-badge-warning">
            <i class="bi bi-hourglass-split"></i>
        </div>
        <div>
            <h6 class="mb-1 fw-bold text-heading">Agent Pending Super Admin Verification &amp; Acceptance</h6>
            <div class="small text-muted d-flex flex-wrap gap-2">
                <span>Recruited by: <strong class="text-heading">{{ $agent->parentAgent?->name ?? 'Direct Upline' }}</strong> ({{ $agent->parentAgent?->agent_id ?? '—' }})</span>
                <span>&bull;</span>
                <span>Proposed Rank: <strong class="text-heading">{{ $agent->rank?->name ?? 'Standard' }} (Lvl {{ $agent->rank?->level ?? 1 }})</strong></span>
                <span>&bull;</span>
                <span>Branch: <strong class="text-heading">{{ $agent->branch?->name ?? 'Free Field' }}</strong></span>
                @if($agent->place)
                    <span>&bull;</span>
                    <span>Place: <strong class="text-heading">{{ $agent->place }}</strong></span>
                @endif
            </div>
        </div>
    </div>
    @if($isSuperAdmin)
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <button type="button" class="btn btn-dark btn-sm" data-bs-toggle="modal" data-bs-target="#assignBranchPlaceModal">
            <i class="bi bi-geo-alt-fill me-1"></i> Assign Branch &amp; Place
        </button>
        <form action="{{ route('admin.agents.accept', $agent) }}" method="POST"
              data-confirm="Verify and accept agent '{{ $agent->name }}' into active service with current branch/place?"
              data-confirm-title="Verify & Accept Agent"
              data-confirm-type="success"
              data-confirm-btn="Verify & Accept">
            @csrf
            <button type="submit" class="btn btn-success btn-sm">
                <i class="bi bi-check-circle me-1"></i> Quick Accept
            </button>
        </form>
        <form action="{{ route('admin.agents.reject', $agent) }}" method="POST"
              data-confirm="Reject recruited agent '{{ $agent->name }}'?"
              data-confirm-title="Reject Agent"
              data-confirm-type="danger"
              data-confirm-btn="Reject">
            @csrf
            <button type="submit" class="btn btn-outline-danger btn-sm">
                <i class="bi bi-x-circle me-1"></i> Reject
            </button>
        </form>
    </div>
    @endif
</div>
@endif

{{-- ── 3. Key Performance Summary Strip (4 Equal Cards) ───────────────────── --}}
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="ap-kpi-card ap-kpi-emerald">
            <div class="ap-kpi-top">
                <span class="ap-kpi-label">Active Deposits</span>
                <div class="stat-icon emerald" style="width:38px;height:38px;font-size:1.05rem;border-radius:10px;">
                    <i class="bi bi-piggy-bank-fill"></i>
                </div>
            </div>
            <div>
                <div class="ap-kpi-value num-tabular">₹{{ number_format($depositPerformance['active_volume'] ?? 0, 0) }}</div>
                <div class="ap-kpi-sub mt-1">
                    <span class="ap-kpi-chip num-tabular">{{ $depositPerformance['active_count'] ?? 0 }} active</span>
                    @if(($depositPerformance['total_count'] ?? 0) > ($depositPerformance['active_count'] ?? 0))
                        <span class="num-tabular">{{ $depositPerformance['total_count'] }} total accounts</span>
                    @else
                        <span>accounts</span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="ap-kpi-card ap-kpi-sky">
            <div class="ap-kpi-top">
                <span class="ap-kpi-label">Collections Paid</span>
                <div class="stat-icon teal" style="width:38px;height:38px;font-size:1.05rem;border-radius:10px;">
                    <i class="bi bi-cash-stack"></i>
                </div>
            </div>
            <div>
                <div class="ap-kpi-value num-tabular">₹{{ number_format($collectionPerformance['paid_volume'] ?? 0, 0) }}</div>
                <div class="ap-kpi-sub mt-1">
                    <span class="ap-kpi-chip num-tabular">{{ $collectionPerformance['paid_count'] ?? 0 }} paid</span>
                    @if(($collectionPerformance['outstanding_volume'] ?? 0) > 0)
                        <span class="text-danger fw-semibold num-tabular">₹{{ number_format($collectionPerformance['outstanding_volume'], 0) }} due</span>
                    @else
                        <span>up to date</span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="ap-kpi-card ap-kpi-amber">
            <div class="ap-kpi-top">
                <span class="ap-kpi-label">Total Commission</span>
                <div class="stat-icon amber" style="width:38px;height:38px;font-size:1.05rem;border-radius:10px;">
                    <i class="bi bi-percent"></i>
                </div>
            </div>
            <div>
                <div class="ap-kpi-value num-tabular">₹{{ number_format($commissionSummary['total_earned'] ?? 0, 0) }}</div>
                <div class="ap-kpi-sub mt-1">
                    <span class="ap-kpi-chip num-tabular">₹{{ number_format($commissionSummary['pending'] ?? 0, 0) }} pending</span>
                    <span class="num-tabular">₹{{ number_format($commissionSummary['paid'] ?? 0, 0) }} paid</span>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="ap-kpi-card ap-kpi-primary">
            <div class="ap-kpi-top">
                <span class="ap-kpi-label">Current Rank</span>
                <div class="stat-icon dark" style="width:38px;height:38px;font-size:1.05rem;border-radius:10px;">
                    <i class="bi bi-award-fill"></i>
                </div>
            </div>
            <div>
                <div class="ap-kpi-value is-text">{{ $agent->rank?->name ?? 'Representative' }}</div>
                <div class="ap-kpi-sub mt-1">
                    <span class="ap-kpi-chip num-tabular">Lvl {{ $agent->rank?->level ?? '1' }}</span>
                    <span class="num-tabular">{{ $activeCustomersDisplay }} Active {{ \Illuminate\Support\Str::plural('Customer', $activeCustomersDisplay) }}</span>
                    @if($totalCustomersDisplay > $activeCustomersDisplay)
                        <span class="num-tabular">({{ $totalCustomersDisplay }} total)</span>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

{{-- ── 4. Main 2-Column Workspace ─────────────────────────────────────────── --}}
<div class="row g-4 align-items-start">
    {{-- Left Column: Identity, Hierarchy Lineage & Quick Navigation --}}
    <div class="col-xl-4">
        <div class="d-flex flex-column gap-4 ap-sticky-col">
            {{-- Profile Identity Card --}}
            <div class="ap-profile-card">
                <div class="ap-profile-cover">
                    @if($agentCoverImg)
                        <img src="{{ $agentCoverImg }}" alt="PAAMCOS Agent ID Cover">
                    @endif
                </div>

                <div class="ap-profile-body">
                    <div class="ap-avatar-wrap">
                        @if($agent->profile_image_url)
                            <img src="{{ $agent->profile_image_url }}" alt="{{ $agent->name }}" class="ap-avatar-img">
                        @else
                            <div class="ap-avatar-fallback">{{ $agentInitials }}</div>
                        @endif
                        <span class="ap-avatar-dot is-{{ $agent->status }}" title="{{ ucfirst($agent->status) }}"></span>
                    </div>

                    <div class="text-center">
                        <h5 class="ap-profile-name">{{ $agent->name }}</h5>
                        <div class="d-flex flex-wrap justify-content-center align-items-center gap-2 mb-2">
                            <span class="font-monospace small fw-semibold text-muted num-tabular">{{ $agentDisplayCode }}</span>
                            @if($agent->agent_id && $agent->member_code && $agent->agent_id !== $agent->member_code)
                                <span class="badge bg-light text-muted border font-monospace" style="font-size:0.68rem;">{{ $agent->agent_id }}</span>
                            @endif
                        </div>
                        <div class="d-flex flex-wrap justify-content-center gap-2">
                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1" style="font-size:0.72rem;">
                                <i class="bi bi-geo-alt me-1"></i>Free Field Worker
                            </span>
                            <span class="badge bg-light text-dark border rounded-pill px-2 py-1 num-tabular" style="font-size:0.72rem;">
                                <i class="bi bi-diagram-2 me-1"></i>{{ $downlineCount }} {{ \Illuminate\Support\Str::plural('Downline', $downlineCount) }}
                            </span>
                        </div>
                    </div>

                    @if($agent->phone || $agent->email)
                        <div class="ap-contact-bar">
                            @if($agent->phone)
                                <a href="tel:{{ $agent->phone }}" class="ap-contact-btn">
                                    <i class="bi bi-telephone"></i>
                                    <span>Call</span>
                                </a>
                            @endif
                            @if($agent->email)
                                <a href="mailto:{{ $agent->email }}" class="ap-contact-btn">
                                    <i class="bi bi-envelope"></i>
                                    <span>Email</span>
                                </a>
                            @endif
                        </div>
                    @endif

                    <div class="ap-meta-list">
                        <div class="ap-meta-item">
                            <div class="ap-meta-icon"><i class="bi bi-envelope"></i></div>
                            <div class="ap-meta-content">
                                <div class="ap-meta-label">Email Address</div>
                                <div class="ap-meta-value">{{ $agent->email ?: '—' }}</div>
                            </div>
                        </div>

                        <div class="ap-meta-item">
                            <div class="ap-meta-icon"><i class="bi bi-phone"></i></div>
                            <div class="ap-meta-content">
                                <div class="ap-meta-label">Mobile Number</div>
                                <div class="ap-meta-value num-tabular">{{ $agent->phone ?: '—' }}</div>
                            </div>
                        </div>

                        <div class="ap-meta-item">
                            <div class="ap-meta-icon"><i class="bi bi-calendar3"></i></div>
                            <div class="ap-meta-content">
                                <div class="ap-meta-label">Joining Date</div>
                                <div class="ap-meta-value num-tabular">{{ $agent->joining_date ? $agent->joining_date->format('d M Y') : '—' }}</div>
                            </div>
                        </div>

                        @if($agent->place)
                        <div class="ap-meta-item">
                            <div class="ap-meta-icon"><i class="bi bi-geo-alt"></i></div>
                            <div class="ap-meta-content">
                                <div class="ap-meta-label">Place / Operating Area</div>
                                <div class="ap-meta-value">{{ $agent->place }}</div>
                            </div>
                        </div>
                        @endif

                        @if($agent->address)
                        <div class="ap-meta-item">
                            <div class="ap-meta-icon"><i class="bi bi-pin-map"></i></div>
                            <div class="ap-meta-content">
                                <div class="ap-meta-label">Address</div>
                                <div class="ap-meta-value">{{ rtrim(preg_replace('/\s*,\s*/', ', ', (string) $agent->address), ', ') }}</div>
                            </div>
                        </div>
                        @endif

                        <div class="ap-meta-item">
                            <div class="ap-meta-icon"><i class="bi bi-clock-history"></i></div>
                            <div class="ap-meta-content">
                                <div class="ap-meta-label">Registered On</div>
                                <div class="ap-meta-value text-muted num-tabular">{{ $agent->created_at ? $agent->created_at->format('d M Y') : '—' }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Hierarchy & Organization Lineage Card --}}
            <div class="modern-section-card">
                <div class="modern-card-header">
                    <div class="d-flex align-items-center gap-2">
                        <div class="icon-badge-box icon-badge-primary">
                            <i class="bi bi-diagram-3"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold text-heading mb-0">Hierarchy &amp; Organization</h6>
                            <small class="text-muted">Upline Sponsor &amp; Reporting Chain</small>
                        </div>
                    </div>
                </div>
                <div class="modern-card-body">
                    <div class="ap-lineage mb-3">
                        {{-- Parent Upline --}}
                        <div class="ap-lineage-step">
                            <div class="ap-lineage-dot" title="Parent Sponsor">
                                <i class="bi bi-arrow-up-short fs-5"></i>
                            </div>
                            <div class="ap-lineage-card">
                                <div class="ap-meta-label">Parent Sponsor / Upline</div>
                                @if($agent->parentAgent)
                                    <a href="{{ route('admin.agents.show', $agent->parentAgent) }}" class="fw-semibold text-heading text-decoration-none d-block text-truncate">
                                        {{ $agent->parentAgent->name }}
                                    </a>
                                    <div class="small text-muted d-flex flex-wrap gap-1 mt-1">
                                        <span class="font-monospace num-tabular">{{ $agent->parentAgent->member_code ?? $agent->parentAgent->agent_id }}</span>
                                        @if($agent->parentAgent->rank)
                                            <span>&bull; {{ $agent->parentAgent->rank->name }}</span>
                                        @endif
                                    </div>
                                @else
                                    <div class="small text-muted fw-medium">Top-Tier (Direct Branch Sponsor)</div>
                                @endif
                            </div>
                        </div>

                        {{-- Current Agent --}}
                        <div class="ap-lineage-step">
                            <div class="ap-lineage-dot is-current" title="Current Agent">
                                <i class="bi bi-person-fill"></i>
                            </div>
                            <div class="ap-lineage-card is-current">
                                <div class="ap-meta-label" style="color: var(--color-primary);">Current Profile</div>
                                <div class="fw-bold text-heading text-truncate">{{ $agent->name }}</div>
                                <div class="small text-muted mt-1">{{ $agent->rank?->name ?? 'Representative' }} &bull; Lvl {{ $agent->rank?->level ?? 1 }}</div>
                            </div>
                        </div>

                        {{-- Downlines Summary --}}
                        <div class="ap-lineage-step">
                            <div class="ap-lineage-dot" title="Direct Downlines">
                                <i class="bi bi-arrow-down-short fs-5"></i>
                            </div>
                            <div class="ap-lineage-card">
                                <div class="ap-meta-label">Direct Team</div>
                                <div class="fw-semibold text-heading num-tabular">
                                    {{ $downlineCount }} Direct {{ \Illuminate\Support\Str::plural('Downline', $downlineCount) }}
                                </div>
                                <div class="small text-muted num-tabular mt-1">
                                    {{ $activeCustomersDisplay }} Active {{ \Illuminate\Support\Str::plural('Customer', $activeCustomersDisplay) }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="border-top pt-3">
                        <div class="ap-meta-item">
                            <div class="ap-meta-icon"><i class="bi bi-person-workspace"></i></div>
                            <div class="ap-meta-content">
                                <div class="ap-meta-label">Reporting Staff Officer</div>
                                <div class="ap-meta-value">
                                    @if($agent->reportingStaff)
                                        <a href="{{ route('admin.staff.show', $agent->reportingStaff) }}" class="fw-semibold text-heading text-decoration-none">
                                            {{ $agent->reportingStaff->name }}
                                        </a>
                                        <div class="text-muted font-monospace small">
                                            {{ $agent->reportingStaff->employee_id }} &mdash; {{ $agent->reportingStaff->position->name ?? 'Staff' }}
                                        </div>
                                    @else
                                        <span class="text-muted">Direct Branch Administration</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Quick Module Navigation --}}
            <div class="modern-section-card">
                <div class="modern-card-header">
                    <div class="d-flex align-items-center gap-2">
                        <div class="icon-badge-box icon-badge-secondary">
                            <i class="bi bi-grid"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold text-heading mb-0">Quick Links</h6>
                            <small class="text-muted">Jump directly to related modules</small>
                        </div>
                    </div>
                </div>
                <div>
                    <a href="{{ route('admin.targets.agents.show', $agent) }}" class="ap-quick-link">
                        <span class="d-flex align-items-center gap-2">
                            <span class="ap-quick-link-icon"><i class="bi bi-crosshair"></i></span>
                            <span class="fw-medium small">FY Targets Dashboard</span>
                        </span>
                        <i class="bi bi-chevron-right text-muted small"></i>
                    </a>
                    <a href="{{ route('admin.career.agent-performance', $agent) }}" class="ap-quick-link">
                        <span class="d-flex align-items-center gap-2">
                            <span class="ap-quick-link-icon"><i class="bi bi-award"></i></span>
                            <span class="fw-medium small">Career Scorecard</span>
                        </span>
                        <i class="bi bi-chevron-right text-muted small"></i>
                    </a>
                    <a href="{{ route('admin.deposits.index', ['agent_id' => $agent->id]) }}" class="ap-quick-link">
                        <span class="d-flex align-items-center gap-2">
                            <span class="ap-quick-link-icon"><i class="bi bi-piggy-bank"></i></span>
                            <span class="fw-medium small">Sourced Deposits</span>
                        </span>
                        <span class="badge bg-light text-dark border rounded-pill num-tabular">{{ $depositPerformance['total_count'] ?? 0 }}</span>
                    </a>
                    <a href="{{ route('admin.leads.index', ['agent_id' => $agent->id]) }}" class="ap-quick-link">
                        <span class="d-flex align-items-center gap-2">
                            <span class="ap-quick-link-icon"><i class="bi bi-briefcase"></i></span>
                            <span class="fw-medium small">Agent Business Leads</span>
                        </span>
                        <span class="badge bg-light text-dark border rounded-pill num-tabular">{{ $totalLeadsCount }}</span>
                    </a>
                    @if($agent->shareAccount)
                        <a href="{{ route('admin.shares.show', $agent->shareAccount) }}" class="ap-quick-link">
                            <span class="d-flex align-items-center gap-2">
                                <span class="ap-quick-link-icon"><i class="bi bi-pie-chart"></i></span>
                                <span class="fw-medium small">Equity Share Ledger</span>
                            </span>
                            <span class="badge bg-light text-dark border rounded-pill num-tabular">{{ number_format($agent->shareAccount->total_shares) }}</span>
                        </a>
                    @else
                        <a href="{{ route('admin.shares.create', ['holder_type' => 'AGENT', 'holder_id' => $agent->id]) }}" class="ap-quick-link">
                            <span class="d-flex align-items-center gap-2">
                                <span class="ap-quick-link-icon"><i class="bi bi-pie-chart"></i></span>
                                <span class="fw-medium small">Allocate Shares</span>
                            </span>
                            <i class="bi bi-chevron-right text-muted small"></i>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Right Column: Portal Access, Targets, Shares, Downlines & Leads --}}
    <div class="col-xl-8">
        <div class="d-flex flex-column gap-4">
            {{-- 1. Agent Portal Direct Login Link Card --}}
            <div class="ap-portal-card">
                <div class="ap-portal-header">
                    <div class="d-flex align-items-center gap-2">
                        <div class="icon-badge-box icon-badge-emerald">
                            <i class="bi bi-key-fill"></i>
                        </div>
                        <div>
                            <h6 class="mb-0 fw-bold text-heading">Agent Portal Login Link</h6>
                            <div class="text-muted small" style="font-size:0.76rem;">Common Free Field Agent Portal &bull; Password Protected</div>
                        </div>
                    </div>
                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-2" style="font-size:0.73rem;">
                        <i class="bi bi-shield-check me-1"></i>Common Agent Login URL
                    </span>
                </div>

                <div class="modern-card-body">
                    <p class="text-secondary mb-3 small" style="line-height:1.55;">
                        Share this common Agent Portal login link with <strong class="text-heading">{{ $agent->name }}</strong>. They can sign in using their Agent ID, Member Code, or registered email and password.
                    </p>

                    <div class="input-group mb-2">
                        <span class="input-group-text ap-portal-prefix border-end-0">
                            <i class="bi bi-link-45deg"></i>
                        </span>
                        <input type="text" readonly id="agentLoginLinkInput" value="{{ $agentLoginLink }}"
                               class="form-control font-monospace border-start-0 ap-portal-input"
                               onclick="this.select();"
                               title="Click to select all">
                        <button type="button" class="btn btn-dark fw-semibold d-inline-flex align-items-center gap-1 px-3" id="copyLoginLinkBtn" onclick="copyAgentLoginLink()">
                            <i class="bi bi-clipboard" id="copyLoginLinkIcon"></i>
                            <span id="copyLoginLinkText">Copy Link</span>
                        </button>
                        <a href="{{ $agentLoginLink }}" target="_blank" class="btn btn-outline-dark d-inline-flex align-items-center gap-1" title="Open Agent Portal in new tab">
                            <i class="bi bi-box-arrow-up-right"></i>
                            <span class="d-none d-sm-inline">Open Portal</span>
                        </a>
                    </div>

                    <div id="copySuccessFeedback" class="small text-success fw-semibold mb-2 d-none align-items-center gap-1">
                        <i class="bi bi-check-circle-fill"></i> Direct login link copied to clipboard successfully!
                    </div>

                    @include('superadmin.agent-passwords._inline-credential-box', ['agent' => $agent])

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-3 mt-3 border-top small">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <form action="{{ route('admin.agents.send-login-link', $agent) }}" method="POST" class="d-inline"
                                  data-confirm="Send direct login link to {{ $agent->email }}?"
                                  data-confirm-title="Email Login Link"
                                  data-confirm-type="success"
                                  data-confirm-btn="Send Email">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-success d-inline-flex align-items-center gap-1"
                                        {{ empty($agent->email) ? 'disabled title=No_email_configured' : '' }}>
                                    <i class="bi bi-envelope-arrow-up"></i> Send Link via Email
                                </button>
                            </form>

                            @if(empty($agent->email))
                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle">
                                    <i class="bi bi-exclamation-triangle me-1"></i>No email address registered.
                                </span>
                            @else
                                <span class="text-muted">
                                    Recipient: <strong class="text-heading">{{ $agent->email }}</strong>
                                </span>
                            @endif
                        </div>

                        <div class="text-muted">
                            Status: <strong class="text-success"><i class="bi bi-check-circle-fill me-1"></i>Ready &bull; SHA-256 HMAC</strong>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 2. Target Management & Promotion Status Card --}}
            @if(isset($targetAchievement))
            @php
                $rdActual = (float) ($targetAchievement['rd_progress']['actual'] ?? 0);
                $rdRequired = (float) ($targetAchievement['rd_progress']['required'] ?? 0);
                $rdPct = $rdRequired > 0 ? min(100, round(($rdActual / $rdRequired) * 100, 1)) : 0;

                $fdActual = (float) ($targetAchievement['fd_progress']['actual'] ?? 0);
                $fdCapped = (float) ($targetAchievement['fd_progress']['capped_eligible'] ?? 0);
                $fdCap = (float) ($targetAchievement['fd_progress']['cap_amount'] ?? 0);
                $fdPct = $fdCap > 0 ? min(100, round(($fdCapped / $fdCap) * 100, 1)) : 0;

                $hasRecruits = !empty($targetAchievement['recruits_progress']) && ($targetAchievement['recruits_progress']['required'] ?? 0) > 0;
                $recActual = (int) ($targetAchievement['recruits_progress']['actual'] ?? 0);
                $recRequired = (int) ($targetAchievement['recruits_progress']['required'] ?? 0);
                $recPct = $recRequired > 0 ? min(100, round(($recActual / $recRequired) * 100, 1)) : 0;
                $compColClass = $hasRecruits ? 'col-md-4' : 'col-md-6';
            @endphp
            <div class="modern-section-card">
                <div class="modern-card-header flex-wrap">
                    <div class="d-flex align-items-center gap-2">
                        <div class="icon-badge-box icon-badge-primary">
                            <i class="bi bi-bullseye"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold text-heading mb-0">Target Management &amp; Promotion Status</h6>
                            <small class="text-muted">
                                {{ $targetAchievement['current_rank']['name'] ?? 'Current' }}
                                @if(!empty($targetAchievement['next_rank']['name']))
                                    &rarr; {{ $targetAchievement['next_rank']['name'] }}
                                @else
                                    (Top Rank)
                                @endif
                            </small>
                        </div>
                    </div>
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        @if(!empty($targetAchievement['apply_tenure_targets']))
                            <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2 py-1" title="Tenure duration percentage multipliers applied">
                                <i class="bi bi-clock-history me-1"></i>Tenure Weighted
                            </span>
                        @endif
                        @if($targetAchievement['is_promotable'])
                            <span class="badge bg-success text-white rounded-pill px-3 py-2"><i class="bi bi-check-circle-fill me-1"></i>PROMOTION ELIGIBLE</span>
                        @elseif(!empty($targetAchievement['eligibility']['has_pending_request']))
                            <span class="badge bg-warning text-dark rounded-pill px-3 py-2"><i class="bi bi-hourglass-split me-1"></i>REQUEST PENDING</span>
                        @elseif($targetAchievement['has_target'])
                            <span class="badge bg-light text-dark border rounded-pill px-3 py-2"><i class="bi bi-clock me-1"></i>TARGET IN PROGRESS</span>
                        @else
                            <span class="badge bg-secondary text-white rounded-pill px-3 py-2">HIGHEST RANK</span>
                        @endif
                    </div>
                </div>

                <div class="modern-card-body">
                    {{-- Shortcut Navigation Row --}}
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <a href="{{ route('admin.targets.agents.show', $agent) }}" class="ap-shortcut-chip" title="View Financial Year Agent Target Dashboard">
                            <i class="bi bi-crosshair text-success"></i> FY Targets
                        </a>
                        <a href="{{ route('admin.career.agent-performance', $agent) }}" class="ap-shortcut-chip" title="View Career Performance Scorecard">
                            <i class="bi bi-award text-primary"></i> Career Scorecard
                        </a>
                        <a href="{{ route('admin.deposits.index', ['agent_id' => $agent->id]) }}" class="ap-shortcut-chip" title="View Deposits Sourced by Agent">
                            <i class="bi bi-piggy-bank text-muted"></i> Sourced Deposits
                        </a>
                    </div>

                    {{-- 4 Target Summary Tiles --}}
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-3">
                            <div class="ap-target-tile">
                                <div class="ap-meta-label">Target Amount</div>
                                <div class="fs-5 fw-bold text-heading num-tabular mt-1">₹{{ number_format($targetAchievement['target_amount'], 2) }}</div>
                                <div class="text-muted small mt-1">
                                    {{ $targetAchievement['current_rank']['name'] ?? 'Current' }} &rarr; {{ $targetAchievement['next_rank']['name'] ?? 'Top' }}
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="ap-target-tile">
                                <div class="ap-meta-label">Eligible Deposits</div>
                                <div class="fs-5 fw-bold text-success num-tabular mt-1">₹{{ number_format($targetAchievement['eligible_deposits'], 2) }}</div>
                                <div class="text-muted small mt-1">
                                    <span class="num-tabular">{{ number_format($targetAchievement['rd_percent'] ?? 10, 0) }}%</span> RD / <span class="num-tabular">{{ number_format($targetAchievement['fd_percent'] ?? 90, 0) }}%</span> FD Rule
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="ap-target-tile">
                                <div class="ap-meta-label">Remaining Amount</div>
                                <div class="fs-5 fw-bold num-tabular mt-1 {{ $targetAchievement['remaining_amount'] > 0 ? 'text-danger' : 'text-success' }}">
                                    ₹{{ number_format($targetAchievement['remaining_amount'], 2) }}
                                </div>
                                <div class="text-muted small mt-1">{{ $targetAchievement['remaining_amount'] == 0 ? 'Target Achieved' : 'To Target' }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="ap-target-tile">
                                <div class="ap-meta-label">Achievement Progress</div>
                                <div class="fs-5 fw-bold text-primary num-tabular mt-1">{{ $progressPct }}%</div>
                                <div class="text-muted small mt-1">Overall Volume</div>
                            </div>
                        </div>
                    </div>

                    {{-- Main Progress Bar --}}
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1 small">
                            <span class="fw-semibold text-muted">Target Fulfillment</span>
                            <span class="fw-bold num-tabular {{ $progressPct >= 100 ? 'text-success' : 'text-primary' }}">{{ $progressPct }}%</span>
                        </div>
                        <div class="ap-progress-track" role="progressbar" aria-valuenow="{{ $progressPct }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="ap-progress-fill {{ $progressPct >= 100 ? 'is-emerald' : 'is-primary' }}"
                                 style="width: {{ min(100, $progressPct) }}%; {{ $progressPct > 0 ? 'min-width: 8px;' : '' }}"></div>
                        </div>
                    </div>

                    {{-- Composition Breakdown Cards --}}
                    <div class="row g-3 mb-3">
                        <div class="{{ $compColClass }}">
                            <div class="ap-comp-card">
                                <div>
                                    <div class="ap-meta-label">RD COMPOSITION (MIN 10%)</div>
                                    <div class="small mt-2">
                                        <strong class="text-heading num-tabular">₹{{ number_format($rdActual, 2) }}</strong>
                                        <div class="text-muted num-tabular" style="font-size:0.74rem;">of ₹{{ number_format($rdRequired, 2) }} required</div>
                                    </div>
                                </div>
                                <div>
                                    <div class="ap-progress-track is-sm mb-2">
                                        <div class="ap-progress-fill {{ $targetAchievement['rd_progress']['is_met'] ? 'is-emerald' : 'is-amber' }}"
                                             style="width: {{ $rdPct }}%; {{ $rdPct > 0 ? 'min-width: 6px;' : '' }}"></div>
                                    </div>
                                    @if($targetAchievement['rd_progress']['is_met'])
                                        <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.7rem;">Requirement Met</span>
                                    @else
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle num-tabular" style="font-size: 0.7rem;">Shortfall: ₹{{ number_format(max(0, $rdRequired - $rdActual), 2) }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="{{ $compColClass }}">
                            <div class="ap-comp-card">
                                <div>
                                    <div class="ap-meta-label">FD COMPOSITION (MAX 90% CAPPED)</div>
                                    <div class="small mt-2">
                                        <strong class="text-heading num-tabular">₹{{ number_format($fdActual, 2) }}</strong>
                                        <div class="text-muted num-tabular" style="font-size:0.74rem;">Eligible: ₹{{ number_format($fdCapped, 2) }}</div>
                                    </div>
                                </div>
                                <div>
                                    <div class="ap-progress-track is-sm mb-2">
                                        <div class="ap-progress-fill is-sky"
                                             style="width: {{ $fdPct }}%; {{ $fdPct > 0 ? 'min-width: 6px;' : '' }}"></div>
                                    </div>
                                    <span class="badge bg-light text-muted border num-tabular" style="font-size: 0.7rem;">Max Eligible Cap: ₹{{ number_format($fdCap, 2) }}</span>
                                </div>
                            </div>
                        </div>

                        @if($hasRecruits)
                        <div class="col-md-4">
                            <div class="ap-comp-card">
                                <div>
                                    <div class="ap-meta-label">DIRECT QUALIFYING AGENTS</div>
                                    <div class="small mt-2">
                                        <strong class="text-heading num-tabular">{{ $recActual }}</strong>
                                        <span class="text-muted">/ <span class="num-tabular">{{ $recRequired }}</span></span>
                                        <div class="text-muted" style="font-size:0.74rem;">{{ $targetAchievement['recruits_progress']['target_rank_name'] }}s</div>
                                    </div>
                                </div>
                                <div>
                                    <div class="ap-progress-track is-sm mb-2">
                                        <div class="ap-progress-fill {{ $targetAchievement['recruits_progress']['is_met'] ? 'is-emerald' : 'is-amber' }}"
                                             style="width: {{ $recPct }}%; {{ $recPct > 0 ? 'min-width: 6px;' : '' }}"></div>
                                    </div>
                                    @if($targetAchievement['recruits_progress']['is_met'])
                                        <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.7rem;">Requirement Met</span>
                                    @else
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size: 0.7rem;">Need <span class="num-tabular">{{ max(0, $recRequired - $recActual) }}</span> more</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        @endif
                    </div>

                    {{-- Unmet Conditions / All Met Callout --}}
                    @if(!empty($targetAchievement['unmet_conditions']))
                        <div class="ap-condition-box is-warning">
                            <div class="fw-semibold text-warning-emphasis mb-1 d-flex align-items-center gap-1">
                                <i class="bi bi-exclamation-circle-fill"></i>
                                <span>Pending Conditions for Promotion to {{ $targetAchievement['next_rank']['name'] ?? 'Next Rank' }}:</span>
                            </div>
                            <ul class="mb-0 ps-3 small" style="line-height: 1.65;">
                                @foreach($targetAchievement['unmet_conditions'] as $condition)
                                    <li>{{ $condition }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @else
                        <div class="ap-condition-box is-success d-flex align-items-center gap-2">
                            <i class="bi bi-check-circle-fill text-success"></i>
                            <span>
                                @if($targetAchievement['is_promotable'])
                                    All targets, RD/FD composition requirements, and downline rank qualifications satisfied!
                                @else
                                    Highest career rank achieved.
                                @endif
                            </span>
                        </div>
                    @endif
                </div>
            </div>
            @endif

            {{-- 3. Digital Equity Share Card & Invoices --}}
            @include('partials.agent-share-card', [
                'agent' => $agent,
                'shareAccount' => $shareAccount ?? null,
                'approvedShareInvoices' => $approvedShareInvoices ?? collect(),
                'pendingShareCount' => $pendingShareCount ?? 0,
                'isAdminContext' => true,
            ])

            {{-- 4. Direct Downline Agents Card --}}
            <div class="modern-section-card">
                <div class="modern-card-header flex-wrap">
                    <div class="d-flex align-items-center gap-2">
                        <div class="icon-badge-box icon-badge-info">
                            <i class="bi bi-diagram-2"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold text-heading mb-0">Direct Downline Agents</h6>
                            <small class="text-muted">Recruited directly under {{ $agent->name }}</small>
                        </div>
                    </div>
                    <span class="badge bg-light text-dark border rounded-pill px-3 py-1 num-tabular">
                        {{ $downlineCount }} {{ \Illuminate\Support\Str::plural('downline', $downlineCount) }}
                    </span>
                </div>
                <div class="table-responsive border-0 rounded-0 shadow-none">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th class="ps-4">Agent</th>
                                <th>Rank</th>
                                <th>Contact</th>
                                <th>Status</th>
                                <th class="text-end pe-4">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($agent->downlineAgents as $downline)
                                @php
                                    $dlCode = $downline->member_code ?? $downline->agent_id;
                                    $dlInitial = strtoupper(substr((string) $downline->name, 0, 1)) ?: 'A';
                                @endphp
                                <tr>
                                    <td class="ps-4">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="ap-row-avatar">{{ $dlInitial }}</div>
                                            <div style="min-width:0;">
                                                <a href="{{ route('admin.agents.show', $downline) }}" class="fw-semibold text-heading text-decoration-none d-block text-truncate">
                                                    {{ $downline->name }}
                                                </a>
                                                <span class="font-monospace small text-muted num-tabular">{{ $dlCode }}</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border rounded-pill px-2 py-1">{{ $downline->rank->name ?? '—' }}</span>
                                    </td>
                                    <td class="num-tabular">
                                        @if($downline->phone)
                                            <a href="tel:{{ $downline->phone }}" class="text-decoration-none text-body">
                                                <i class="bi bi-telephone text-muted me-1" style="font-size:0.75rem;"></i>{{ $downline->phone }}
                                            </a>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($downline->status === 'active')
                                            <span class="badge-active">Active</span>
                                        @elseif($downline->status === 'pending')
                                            <span class="badge-pending">Pending</span>
                                        @else
                                            <span class="badge-inactive">Inactive</span>
                                        @endif
                                    </td>
                                    <td class="text-end pe-4">
                                        <a href="{{ route('admin.agents.show', $downline) }}" class="btn btn-action" title="View Downline Agent">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="ap-empty-state">
                                        <div class="ap-empty-icon"><i class="bi bi-people"></i></div>
                                        <div class="fw-semibold text-heading small">No direct downlines yet</div>
                                        <div class="small text-muted mt-1">No direct downline agents recruited yet.</div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- 5. Business Leads Card --}}
            <div class="modern-section-card">
                <div class="modern-card-header flex-wrap">
                    <div class="d-flex align-items-center gap-2">
                        <div class="icon-badge-box icon-badge-warning">
                            <i class="bi bi-briefcase"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold text-heading mb-0">Business Leads Added by {{ $agent->name }}</h6>
                            <small class="text-muted">Latest prospect pipeline and follow-ups</small>
                        </div>
                    </div>
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <span class="badge bg-light text-dark border rounded-pill px-3 py-1 num-tabular">
                            {{ $totalLeadsCount }} total ({{ $convertedLeadsCount }} converted)
                        </span>
                        @if($totalLeadsCount > 0)
                            <a href="{{ route('admin.leads.index', ['agent_id' => $agent->id]) }}" class="btn btn-sm btn-outline-dark rounded-pill px-3">
                                View All Leads <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        @endif
                    </div>
                </div>
                <div class="table-responsive border-0 rounded-0 shadow-none">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th class="ps-4">Lead Name</th>
                                <th>Contact</th>
                                <th>Target Scheme</th>
                                <th>Status</th>
                                <th>Follow-up</th>
                                <th class="text-end pe-4">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($agentLeads as $lead)
                                <tr>
                                    <td class="ps-4">
                                        <a href="{{ route('admin.leads.show', $lead) }}" class="fw-semibold text-heading text-decoration-none">
                                            {{ $lead->name }}
                                        </a>
                                    </td>
                                    <td>
                                        <div class="num-tabular"><i class="bi bi-telephone text-muted me-1" style="font-size:0.75rem;"></i>{{ $lead->mobile }}</div>
                                        @if($lead->email)
                                            <div class="text-muted small"><i class="bi bi-envelope text-muted me-1" style="font-size:0.75rem;"></i>{{ $lead->email }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="text-heading">{{ $lead->interestedScheme?->name ?? 'General Inquiry' }}</div>
                                        @if($lead->expected_amount)
                                            <div class="text-muted small num-tabular">₹{{ number_format($lead->expected_amount, 2) }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="{{ $lead->getStatusBadgeClass() }}">{{ $lead->status }}</span>
                                    </td>
                                    <td>
                                        @if($lead->follow_up_date)
                                            <span class="small num-tabular {{ $lead->follow_up_date->isPast() && !$lead->isConverted() ? 'text-danger fw-semibold' : 'text-muted' }}">
                                                {{ $lead->follow_up_date->format('d M Y') }}
                                            </span>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                    <td class="text-end pe-4">
                                        <a href="{{ route('admin.leads.show', $lead) }}" class="btn btn-action" title="View Lead Details">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="ap-empty-state">
                                        <div class="ap-empty-icon"><i class="bi bi-briefcase"></i></div>
                                        <div class="fw-semibold text-heading small">No business leads recorded</div>
                                        <div class="small text-muted mt-1">No business leads registered by this agent yet.</div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@if($isSuperAdmin && $agent->status === 'pending')
<!-- Assign Branch & Place Modal -->
<div class="modal fade" id="assignBranchPlaceModal" tabindex="-1" aria-labelledby="assignBranchPlaceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border">
            <form action="{{ route('admin.agents.accept', $agent) }}" method="POST">
                @csrf
                <div class="modal-header bg-light">
                    <h5 class="modal-title fs-6 fw-bold text-heading" id="assignBranchPlaceModalLabel">
                        <i class="bi bi-person-check-fill text-primary me-2"></i>Verify &amp; Accept Free Field Agent
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-success border border-success-subtle small py-2 px-3 mb-3">
                        <i class="bi bi-check-circle-fill text-success me-1"></i>
                        Agents operate as <strong>free field workers</strong> across all locations. You can confirm their operational locality and notes below.
                    </div>

                    <div class="mb-3">
                        <label for="modal_place" class="form-label fw-semibold small">Place / Operating Area</label>
                        <input type="text" name="place" id="modal_place" class="form-control form-control-sm"
                               value="{{ old('place', $agent->place) }}" placeholder="e.g. City, Town, Sector, or Market Area">
                        <div class="form-text small">Designated locality or field area.</div>
                    </div>

                    <div class="mb-3">
                        <label for="modal_address" class="form-label fw-semibold small">Address / Notes</label>
                        <textarea name="address" id="modal_address" rows="2" class="form-control form-control-sm"
                                  placeholder="Contact address or operational location notes...">{{ old('address', $agent->address) }}</textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-dark">
                        <i class="bi bi-check-circle me-1"></i> Confirm &amp; Accept Agent
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
function fallbackCopyText(text) {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();
    textarea.setSelectionRange(0, 99999);
    try {
        document.execCommand('copy');
    } finally {
        document.body.removeChild(textarea);
    }
}

function copyAgentCode(code, btnEl) {
    const finish = () => {
        if (window.Toast && typeof window.Toast.success === 'function') {
            window.Toast.success('Agent ID copied: ' + code);
        }
        if (btnEl) {
            const icon = btnEl.querySelector('.bi-clipboard, .bi-check-lg');
            if (icon) {
                icon.className = 'bi bi-check-lg text-success';
                setTimeout(() => {
                    icon.className = 'bi bi-clipboard opacity-75';
                }, 1800);
            }
        }
    };

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(code).then(finish).catch(() => {
            fallbackCopyText(code);
            finish();
        });
    } else {
        fallbackCopyText(code);
        finish();
    }
}

function copyAgentLoginLink(fromTopBtn = false) {
    const input = document.getElementById('agentLoginLinkInput');
    const btn = document.getElementById('copyLoginLinkBtn');
    const icon = document.getElementById('copyLoginLinkIcon');
    const text = document.getElementById('copyLoginLinkText');
    const feedback = document.getElementById('copySuccessFeedback');

    if (!input) return;

    const textToCopy = input.value;
    if (!fromTopBtn) {
        input.select();
        input.setSelectionRange(0, 99999);
    }

    function applySuccessFeedback() {
        if (icon) icon.className = 'bi bi-check-lg text-white';
        if (text) text.textContent = 'Copied!';
        if (btn) {
            btn.classList.remove('btn-dark');
            btn.classList.add('btn-success');
        }
        if (feedback) {
            feedback.classList.remove('d-none');
            feedback.classList.add('d-flex');
        }

        if (window.Toast && typeof window.Toast.success === 'function') {
            window.Toast.success('Agent direct login link copied to clipboard!');
        }

        setTimeout(() => {
            if (icon) icon.className = 'bi bi-clipboard';
            if (text) text.textContent = 'Copy Link';
            if (btn) {
                btn.classList.remove('btn-success');
                btn.classList.add('btn-dark');
            }
            if (feedback) {
                feedback.classList.add('d-none');
                feedback.classList.remove('d-flex');
            }
        }, 3000);
    }

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(textToCopy)
            .then(applySuccessFeedback)
            .catch(() => {
                fallbackCopyText(textToCopy);
                applySuccessFeedback();
            });
    } else {
        fallbackCopyText(textToCopy);
        applySuccessFeedback();
    }
}
</script>
@endpush
