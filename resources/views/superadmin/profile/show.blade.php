@extends('superadmin.layouts.app')

@section('page-title', 'Profile & Security Settings')

@section('content')
<style>
/* ─── Minimal Modern Profile Styles ────────────────────────────────────────── */
/* ─── Creative Minimal PAAMCOS ID Card Styles ────────────────────────────────────────── */
.profile-hero-card {
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 20px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 8px 24px -4px rgba(6, 78, 59, 0.08);
    overflow: hidden;
    position: relative;
    transition: box-shadow 0.2s ease;
}

.profile-hero-card:hover {
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06), 0 14px 32px -4px rgba(6, 78, 59, 0.12);
}

/* Creative Minimal Cover Banner */
.profile-card-cover {
    min-height: 124px;
    aspect-ratio: 1024 / 341;
    background: 
        radial-gradient(circle at 85% 15%, rgba(16, 185, 129, 0.35) 0%, transparent 55%),
        radial-gradient(circle at 10% 85%, rgba(5, 150, 105, 0.35) 0%, transparent 50%),
        linear-gradient(135deg, #022c22 0%, #064e3b 55%, #065f46 100%);
    position: relative;
    overflow: hidden;
    padding: 14px 18px;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
}

.profile-card-cover .cover-photo-img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center;
    display: block;
    z-index: 1;
}

/* Subtle Modern Abstract Grid / Mesh Overlay (when no cover photo) */
.profile-card-cover:not(.has-cover-photo)::before {
    content: '';
    position: absolute;
    inset: 0;
    background-image: 
        radial-gradient(rgba(255, 255, 255, 0.14) 1px, transparent 1px),
        linear-gradient(to right, rgba(255, 255, 255, 0.035) 1px, transparent 1px),
        linear-gradient(to bottom, rgba(255, 255, 255, 0.035) 1px, transparent 1px);
    background-size: 16px 16px, 32px 32px, 32px 32px;
    pointer-events: none;
    opacity: 0.75;
}

/* Modern Light Sheen */
.profile-card-cover:not(.has-cover-photo)::after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(120deg, transparent 30%, rgba(255, 255, 255, 0.08) 50%, transparent 70%);
    pointer-events: none;
}

/* Brand Area in Cover */
.id-card-brand-left {
    position: relative;
    z-index: 2;
    display: flex;
    align-items: center;
    gap: 10px;
}

.id-card-brand-logo {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: var(--card-bg, #ffffff);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    padding: 3px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
    overflow: hidden;
}

.id-card-brand-logo img {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
}

.id-card-title {
    font-size: 1rem;
    font-weight: 800;
    letter-spacing: 1.8px;
    color: #ffffff;
    margin: 0;
    line-height: 1.15;
}

.id-card-sub {
    font-size: 0.62rem;
    font-weight: 600;
    letter-spacing: 0.8px;
    color: rgba(255, 255, 255, 0.75);
    text-transform: uppercase;
    margin-top: 1px;
}

/* Minimal Frosted Glass Badge in Cover */
.id-minimal-badge {
    position: relative;
    z-index: 2;
    background: rgba(255, 255, 255, 0.14);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    border: 1px solid rgba(255, 255, 255, 0.22);
    color: #ffffff;
    font-size: 0.62rem;
    font-weight: 700;
    letter-spacing: 0.6px;
    padding: 4px 10px;
    border-radius: 20px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    text-transform: uppercase;
}

/* Clean Avatar Frame */
.profile-avatar-wrap {
    margin-top: -46px;
    position: relative;
    display: inline-block;
    z-index: 3;
}

.profile-avatar-img {
    width: 90px;
    height: 90px;
    border-radius: 50%;
    border: 3.5px solid var(--card-bg, #ffffff);
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.1);
    object-fit: cover;
    background: var(--card-bg, #ffffff);
}

.profile-avatar-placeholder {
    width: 90px;
    height: 90px;
    border-radius: 50%;
    border: 3.5px solid var(--card-bg, #ffffff);
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.1);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
    font-weight: 800;
    color: #ffffff;
    background: linear-gradient(135deg, #064E3B 0%, #022C22 100%);
    margin: 0 auto;
}

.profile-status-dot {
    position: absolute;
    bottom: 4px;
    right: 4px;
    width: 16px;
    height: 16px;
    border-radius: 50%;
    border: 2.5px solid var(--card-bg, #ffffff);
    background: #10B981;
    box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.35);
}

/* Modern Premium ID Spec Grid */
.id-spec-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px 14px;
    background: rgba(15, 23, 42, 0.025);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    padding: 12px 14px;
}

.id-spec-cell {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.id-spec-cell-full {
    grid-column: 1 / -1;
    border-top: 1px dashed var(--border-color, #e2e8f0);
    padding-top: 8px;
    margin-top: 2px;
}

.id-spec-label {
    font-size: 0.62rem;
    font-weight: 700;
    color: var(--text-muted, #64748B);
    letter-spacing: 0.6px;
    text-transform: uppercase;
    margin-bottom: 2px;
    display: flex;
    align-items: center;
    gap: 4px;
}

.id-spec-val {
    font-size: 0.84rem;
    color: var(--text-heading, #0f172a);
    line-height: 1.3;
    min-height: 24px;
    display: flex;
    align-items: center;
}

.modern-section-card {
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 16px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 4px 14px -3px rgba(15, 23, 42, 0.03);
    overflow: hidden;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.modern-card-header {
    padding: 1.15rem 1.4rem;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    background: transparent;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.modern-card-body {
    padding: 1.4rem;
}

.icon-badge-box {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.05rem;
    flex-shrink: 0;
}

.icon-badge-primary {
    background: rgba(20, 83, 45, 0.09);
    color: var(--color-primary, #14532D);
}

.icon-badge-warning {
    background: rgba(245, 158, 11, 0.12);
    color: #D97706;
}

.icon-badge-danger {
    background: rgba(239, 68, 68, 0.1);
    color: #DC2626;
}

.icon-badge-secondary {
    background: rgba(100, 116, 139, 0.1);
    color: #475569;
}

.icon-badge-emerald {
    background: rgba(16, 185, 129, 0.12);
    color: #059669;
}

.meta-row-item {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
    padding: 0.65rem 0;
    border-bottom: 1px solid rgba(226, 232, 240, 0.6);
}

.meta-row-item:last-child {
    border-bottom: none;
    padding-bottom: 0;
}

.meta-row-icon {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    background: rgba(15, 23, 42, 0.04);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.85rem;
    color: var(--text-muted, #64748B);
    flex-shrink: 0;
    margin-top: 2px;
}

.modern-input-group .input-group-text {
    background: rgba(15, 23, 42, 0.02);
    border-color: var(--border-color, #e2e8f0);
    color: var(--text-muted, #64748B);
    padding-left: 0.9rem;
    padding-right: 0.9rem;
}

.modern-form-control {
    border-color: var(--border-color, #e2e8f0);
    border-radius: 10px;
    padding: 0.65rem 0.95rem;
    font-size: 0.925rem;
    transition: all 0.2s ease;
}

.modern-form-control:focus {
    border-color: var(--color-accent, #059669);
    box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.14);
}

.locked-field-box {
    background: rgba(15, 23, 42, 0.02);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    padding: 0.85rem 1rem;
    transition: background 0.15s ease;
}

.locked-field-box:hover {
    background: rgba(15, 23, 42, 0.035);
}

/* Simple Modal Styling */
.simple-modal-content {
    border-radius: 14px;
    border: 1px solid var(--border-color, #e2e8f0);
    box-shadow: 0 10px 30px -5px rgba(15, 23, 42, 0.15), 0 4px 6px -2px rgba(15, 23, 42, 0.05);
    background: var(--card-bg, #ffffff);
    overflow: hidden;
}

.pwd-strength-bar {
    height: 4px;
    border-radius: 2px;
    background: #E2E8F0;
    flex-grow: 1;
    transition: background-color 0.3s ease;
}

/* Copy button */
.copy-btn-chip {
    cursor: pointer;
    border: 1px solid rgba(20, 83, 45, 0.15);
    background: rgba(20, 83, 45, 0.05);
    color: var(--color-primary, #14532D);
    padding: 2px 8px;
    border-radius: 6px;
    font-size: 0.78rem;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    transition: all 0.15s ease;
}

.copy-btn-chip:hover {
    background: rgba(20, 83, 45, 0.12);
}

/* Dark mode adjustments */
html.dark .meta-row-item {
    border-bottom-color: rgba(255, 255, 255, 0.06);
}
html.dark .meta-row-icon {
    background: rgba(255, 255, 255, 0.05);
}
html.dark .locked-field-box {
    background: rgba(255, 255, 255, 0.03);
}
html.dark .profile-hero-card {
    background: var(--card-bg, #1e293b);
    border-color: rgba(255, 255, 255, 0.08);
}
html.dark .profile-avatar-img,
html.dark .profile-avatar-placeholder,
html.dark .profile-status-dot {
    border-color: var(--card-bg, #1e293b);
}
html.dark .id-spec-grid {
    background: rgba(255, 255, 255, 0.035);
    border-color: rgba(255, 255, 255, 0.08);
}
html.dark .id-spec-cell-full {
    border-top-color: rgba(255, 255, 255, 0.08);
}
html.dark .id-spec-val {
    color: #f1f5f9;
}
</style>

{{-- ── 1. Page Header ──────────────────────────────────────────────────────── --}}
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <div class="page-breadcrumb mb-1">
            <span>Settings</span>
            <span class="mx-1.5 text-muted">/</span>
            <span class="text-heading fw-medium">Profile & Security</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="page-title mb-0">Profile Settings</h1>
            <span class="badge bg-emerald-subtle text-emerald border border-emerald-subtle px-2.5 py-1 rounded-pill small fw-semibold" style="background: rgba(16, 185, 129, 0.1); color: #059669; border-color: rgba(16, 185, 129, 0.2);">
                <i class="bi bi-patch-check-fill me-1"></i> Active Account
            </span>
        </div>
    </div>
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-light text-dark border px-3 py-1.5 rounded-pill fw-medium d-inline-flex align-items-center gap-1.5 shadow-sm">
            <i class="bi bi-shield-check text-success"></i>
            <span>{{ $user->roles->pluck('name')->implode(', ') ?: ($user->isSuperAdmin() ? 'Super Administrator' : ($user->isAgent() ? 'Agent' : 'Staff')) }}</span>
        </span>
        @if($user->isAgent() && ! $user->isSuperAdmin())
        <button type="button" class="btn btn-warning btn-sm fw-semibold shadow-sm px-3 rounded-pill d-inline-flex align-items-center gap-1.5"
                data-bs-toggle="modal" data-bs-target="#requestChangeModal">
            <i class="bi bi-send-check"></i>
            <span>Request Changes</span>
        </button>
        @endif
    </div>
</div>

{{-- ── 2. Alerts & Notifications ────────────────────────────────────────── --}}
@if(session('success'))
<div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-3 mb-4 py-3 px-3.5 rounded-4 border-0 shadow-sm"
     style="background: var(--status-active-bg); border-left: 4px solid var(--color-accent) !important; color: var(--status-active-text);" role="alert">
    <div class="icon-badge-box icon-badge-emerald rounded-circle flex-shrink-0" style="width: 32px; height: 32px;">
        <i class="bi bi-check2-circle fs-5"></i>
    </div>
    <div class="flex-grow-1 small fw-semibold">{{ session('success') }}</div>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

@if(session('error'))
<div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-3 mb-4 py-3 px-3.5 rounded-4 border-0 shadow-sm"
     style="background: #FEF2F2; border-left: 4px solid #EF4444 !important; color: #991B1B;" role="alert">
    <div class="icon-badge-box icon-badge-danger rounded-circle flex-shrink-0" style="width: 32px; height: 32px;">
        <i class="bi bi-exclamation-octagon-fill fs-5"></i>
    </div>
    <div class="flex-grow-1 small fw-semibold">{{ session('error') }}</div>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show mb-4 p-3.5 rounded-4 border-0 shadow-sm"
     style="background: #FEF2F2; border-left: 4px solid #EF4444 !important; color: #991B1B;" role="alert">
    <div class="d-flex align-items-center gap-2 mb-1.5 fw-bold small">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <span>Please check the following errors:</span>
    </div>
    <ul class="mb-0 ps-3.5 small">
        @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

{{-- ── 3. Main Profile Layout ───────────────────────────────────────────── --}}
<div class="row g-4">
    <!-- ─── Left Column: Identity & Account Overview ──────────────────────── -->
    <div class="col-lg-4">
        <div class="d-flex flex-column gap-4">

            <!-- Card 1: User Identity Card (Creative Minimal Design) -->
            <div class="profile-hero-card">
                @php
                    $idCoverUrl = $user->id_cover_url;
                @endphp

                <!-- Creative Minimal / Official ID Cover -->
                <div class="profile-card-cover {{ $idCoverUrl ? 'has-cover-photo' : '' }}">
                    @if($idCoverUrl)
                        <img src="{{ $idCoverUrl }}" alt="PAAMCOS ID Cover" class="cover-photo-img">
                    @else
                        <div class="id-card-brand-left">
                            <div class="id-card-brand-logo" title="PAAMCOS">
                                @if(file_exists(public_path('logo-transparent.png')))
                                    <img src="{{ asset('logo-transparent.png') }}" alt="PAAMCOS">
                                @elseif(file_exists(public_path('logo.png')))
                                    <img src="{{ asset('logo.png') }}" alt="PAAMCOS">
                                @else
                                    <i class="bi bi-bank2 text-success"></i>
                                @endif
                            </div>
                            <div>
                                <h4 class="id-card-title">PAAMCOS</h4>
                                <div class="id-card-sub">Co-operative Banking</div>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="px-4 pb-4 pt-0 text-center">
                    <!-- Avatar with Pulse Dot -->
                    <div class="profile-avatar-wrap mb-2">
                        @if($user->profile_image_url)
                            <img src="{{ $user->profile_image_url }}" alt="{{ $user->name }}"
                                 class="profile-avatar-img" id="sideAvatarImg">
                        @else
                            <div class="profile-avatar-placeholder" id="sideAvatarPlaceholder">
                                {{ strtoupper(substr($user->name ?? 'AG', 0, 2)) }}
                            </div>
                        @endif
                        <span class="profile-status-dot" title="Active Verified Account"></span>
                    </div>

                    <!-- User Name & Verified Icon -->
                    <h5 class="fw-bold text-heading mb-1 text-truncate d-flex align-items-center justify-content-center gap-1.5" id="sideUserNameWrap">
                        <span id="sideUserName">{{ $user->name }}</span>
                        <i class="bi bi-patch-check-fill text-success" title="Verified Identity" style="font-size: 0.95rem;"></i>
                    </h5>
                    <div class="text-muted small text-truncate mb-2">{{ $user->email ?: 'No email registered' }}</div>

                    <!-- Role & Designation Badges -->
                    <div class="d-flex align-items-center justify-content-center gap-1.5 flex-wrap mb-3">
                        <span class="badge bg-dark text-white px-2.5 py-1 rounded-pill small fw-semibold shadow-sm">
                            {{ $user->roles->pluck('name')->implode(', ') ?: ($user->isSuperAdmin() ? 'Super Admin' : ($user->isBranchAdmin() ? 'Branch Admin' : 'Agent')) }}
                        </span>

                        @if($user->isAgent() && $user->agentProfile)
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2.5 py-1 rounded-pill small fw-semibold">
                                <i class="bi bi-award me-1"></i>{{ $user->agentProfile->rank?->name ?? 'Agent' }} (L{{ $user->agentProfile->rank?->level ?? 1 }})
                            </span>
                        @endif
                    </div>

                    @php
                        $userCardId = $user->isAgent() && $user->agentProfile
                            ? ($user->agentProfile->agent_id ?: ($user->agentProfile->member_code ?: 'PAG' . $user->id))
                            : ($user->isStaff() && $user->staffProfile
                                ? ($user->staffProfile->employee_id ?: 'STF' . $user->id)
                                : 'ADM' . $user->id);

                        $userPhone = $user->isAgent() && $user->agentProfile?->phone
                            ? $user->agentProfile->phone
                            : ($user->phone ?: ($user->agentProfile?->phone ?: null));
                    @endphp

                    <!-- Main Data: Clean Credential Grid -->
                    <div class="id-spec-grid mb-3 text-start">
                        <!-- 1. ID Number -->
                        <div class="id-spec-cell">
                            <span class="id-spec-label"><i class="bi bi-qr-code me-1"></i> ID Number</span>
                            <div class="id-spec-val font-monospace fw-bold gap-1.5">
                                <span class="text-truncate">{{ $userCardId }}</span>
                                <span class="copy-btn-chip" onclick="copyText('{{ $userCardId }}', this)" title="Copy ID">
                                    <i class="bi bi-clipboard"></i>
                                </span>
                            </div>
                        </div>

                        <!-- 2. Mobile Number -->
                        <div class="id-spec-cell">
                            <span class="id-spec-label"><i class="bi bi-telephone me-1"></i> Mobile</span>
                            <div class="id-spec-val font-monospace fw-semibold text-truncate">
                                {{ $userPhone ?: '—' }}
                            </div>
                        </div>

                        <!-- 3. Status -->
                        <div class="id-spec-cell">
                            <span class="id-spec-label"><i class="bi bi-shield-check me-1"></i> Status</span>
                            <div class="id-spec-val">
                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-0.5 fw-semibold d-inline-flex align-items-center gap-1" style="font-size: 0.72rem;">
                                    <i class="bi bi-check-circle-fill"></i> Active
                                </span>
                            </div>
                        </div>

                        <!-- 4. Member Since / Joined -->
                        <div class="id-spec-cell">
                            <span class="id-spec-label"><i class="bi bi-calendar3 me-1"></i> Joined</span>
                            <div class="id-spec-val font-monospace fw-semibold text-muted text-truncate">
                                {{ ($user->agentProfile?->joining_date ?? $user->created_at)->format('d M Y') }}
                            </div>
                        </div>

                        <!-- 5. Branch / Territory (Full Width) -->
                        <div class="id-spec-cell id-spec-cell-full">
                            <span class="id-spec-label"><i class="bi bi-building me-1"></i> Branch / Territory</span>
                            <div class="id-spec-val fw-semibold">
                                @if($user->isAgent())
                                    <span class="text-success d-inline-flex align-items-center gap-1.5">
                                        <i class="bi bi-geo-alt-fill text-success" style="font-size: 0.82rem;"></i>
                                        <span>Free Field Worker (No Branch)</span>
                                    </span>
                                @elseif($user->branch)
                                    <span>{{ $user->branch->name }}</span>
                                @else
                                    <span>Central HQ</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 2: Security & Protection Status -->
            <div class="modern-section-card p-3.5">
                <div class="d-flex align-items-center gap-2.5 mb-2.5">
                    <div class="icon-badge-box icon-badge-primary">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-heading small">Account Protection</div>
                        <div class="text-muted" style="font-size: 0.76rem;">Role-based credential enforcement</div>
                    </div>
                </div>
                <div class="p-2.5 bg-light rounded-3 small text-muted">
                    @if($user->isAgent())
                        <div class="d-flex align-items-center gap-1.5 text-warning-emphasis fw-medium mb-1">
                            <i class="bi bi-lock-fill text-warning"></i> Agent KYC Protection Active
                        </div>
                        <div style="font-size: 0.78rem;">Primary credentials require administrator audit before modification.</div>
                    @else
                        <div class="d-flex align-items-center gap-1.5 text-success fw-medium mb-1">
                            <i class="bi bi-check-circle-fill text-success"></i> Direct Administration Active
                        </div>
                        <div style="font-size: 0.78rem;">Direct credential management and profile photo customization enabled.</div>
                    @endif
                </div>
            </div>

        </div>
    </div>

    <!-- ─── Right Column: Management Forms ────────────────────────────────── -->
    <div class="col-lg-8 d-flex flex-column gap-4">

        @if($user->isAgent() && ! $user->isSuperAdmin())
        {{-- ======================================================================
             AGENT PROFILE VIEW: STRICT CREDENTIAL LOCK + REQUEST WORKFLOW
             ====================================================================== --}}

        @if($user->agentProfile)
            @include('partials.agent-share-card', [
                'agent' => $user->agentProfile,
                'shareAccount' => $shareAccount ?? null,
                'approvedShareInvoices' => $approvedShareInvoices ?? collect(),
                'pendingShareCount' => $pendingShareCount ?? 0,
                'isAdminContext' => false,
            ])
        @endif

        <!-- 1. Protected Information & Request CTA -->
        <div class="modern-section-card">
            <div class="modern-card-header">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="icon-badge-box icon-badge-warning">
                        <i class="bi bi-shield-lock-fill"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold text-heading mb-0">Protected Account Credentials</h6>
                        <small class="text-muted">Strict institutional security and KYC compliance</small>
                    </div>
                </div>
                <button type="button" class="btn btn-warning btn-sm fw-semibold shadow-sm px-3 rounded-pill d-inline-flex align-items-center gap-1.5"
                        data-bs-toggle="modal" data-bs-target="#requestChangeModal">
                    <i class="bi bi-send-check"></i>
                    <span>Request Changes to Superadmin</span>
                </button>
            </div>
            <div class="modern-card-body">
                <!-- Explanatory Minimal Callout -->
                <div class="alert alert-light border d-flex align-items-start gap-3 mb-4 p-3 rounded-3" role="alert" style="background: rgba(245, 158, 11, 0.04); border-color: rgba(245, 158, 11, 0.2) !important;">
                    <i class="bi bi-info-circle-fill text-warning fs-5 mt-0.5 flex-shrink-0"></i>
                    <div class="small">
                        <strong class="text-heading d-block mb-1">Institutional Audit Trail Protection</strong>
                        To maintain KYC authenticity, agents cannot directly modify their <strong>Full Name, Mobile Number, Email Address, Agent ID, Operating Locality</strong>, or <strong>Profile Photo</strong>.
                        To request changes, click <span class="fw-semibold text-warning-emphasis">Request Changes to Superadmin</span>.
                    </div>
                </div>

                <!-- Credential Grid -->
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="locked-field-box">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <span class="text-muted small fw-medium">Full Name</span>
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.72rem;">
                                    <i class="bi bi-lock-fill me-0.5"></i> Locked
                                </span>
                            </div>
                            <div class="fw-bold text-heading text-truncate">{{ $user->name }}</div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="locked-field-box">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <span class="text-muted small fw-medium">Mobile Number</span>
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.72rem;">
                                    <i class="bi bi-lock-fill me-0.5"></i> Locked
                                </span>
                            </div>
                            <div class="fw-bold font-monospace text-heading">{{ $user->agentProfile?->phone ?: '—' }}</div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="locked-field-box">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <span class="text-muted small fw-medium">Email Address</span>
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.72rem;">
                                    <i class="bi bi-lock-fill me-0.5"></i> Locked
                                </span>
                            </div>
                            <div class="fw-semibold text-heading text-truncate">{{ $user->email ?: 'No email registered' }}</div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="locked-field-box">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <span class="text-muted small fw-medium">Agent ID / Code</span>
                                <span class="badge bg-light text-secondary border" style="font-size: 0.72rem;">
                                    <i class="bi bi-shield-check me-0.5"></i> Fixed System ID
                                </span>
                            </div>
                            <div class="fw-bold text-primary font-monospace">{{ $user->agentProfile?->agent_id ?: ($user->agentProfile?->member_code ?: '—') }}</div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="locked-field-box">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <span class="text-muted small fw-medium">Operating Locality (Designated Area)</span>
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.72rem;">
                                    <i class="bi bi-lock-fill me-0.5"></i> Super Admin Managed
                                </span>
                            </div>
                            <div class="fw-semibold text-heading">{{ $user->agentProfile?->place ?: 'No designated locality assigned' }}</div>
                            <div class="text-muted small mt-1" style="font-size: 0.78rem;">Operating locality is determined and assigned exclusively by the Super Administrator.</div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end mt-4 pt-3 border-top">
                    <button type="button" class="btn btn-outline-warning text-dark fw-semibold px-4 rounded-pill d-inline-flex align-items-center gap-1.5"
                            data-bs-toggle="modal" data-bs-target="#requestChangeModal">
                        <i class="bi bi-pencil-square"></i>
                        <span>Request Change / Urgent Edit</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- 2. Directly Editable: Residential Address -->
        <div class="modern-section-card">
            <div class="modern-card-header">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="icon-badge-box icon-badge-emerald">
                        <i class="bi bi-house-door-fill"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold text-heading mb-0">Residential Address</h6>
                        <small class="text-muted">Directly editable permanent / postal address</small>
                    </div>
                </div>
                <span class="badge bg-emerald-subtle text-emerald border border-emerald-subtle small px-2.5 py-1 rounded-pill fw-medium"
                      style="background: rgba(16, 185, 129, 0.1); color: #059669; border-color: rgba(16, 185, 129, 0.2);">
                    Direct Edit
                </span>
            </div>
            <div class="modern-card-body">
                <form method="POST" action="{{ route('superadmin.profile.update') }}">
                    @csrf @method('PUT')

                    <div class="mb-3.5">
                        <label for="address" class="form-label fw-semibold text-heading small mb-1.5">
                            Full Residential / Permanent Address
                        </label>
                        <textarea id="address" name="address" rows="3"
                                  class="form-control modern-form-control @error('address') is-invalid @enderror"
                                  placeholder="Enter complete residential address with door/house number, street, city, and PIN code">{{ old('address', $user->agentProfile?->address) }}</textarea>
                        <div class="form-text small text-muted mt-1.5">
                            <i class="bi bi-info-circle me-1"></i>You can freely update your residential address at any time without administrative pre-approval.
                        </div>
                        @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="d-flex justify-content-end pt-3 border-top">
                        <button type="submit" class="btn btn-primary px-4 fw-medium shadow-sm rounded-pill d-inline-flex align-items-center gap-1.5">
                            <i class="bi bi-check2"></i>
                            <span>Save Residential Address</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 3. Change Requests History -->
        @if(isset($changeRequests) && $changeRequests->isNotEmpty())
        <div class="modern-section-card">
            <div class="modern-card-header">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="icon-badge-box icon-badge-primary">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold text-heading mb-0">Profile Change Requests History</h6>
                        <small class="text-muted">Track past change submissions and reviewer decisions</small>
                    </div>
                </div>
                <span class="badge bg-light text-dark border px-2.5 py-1 rounded-pill small fw-semibold">
                    {{ $changeRequests->count() }} {{ Str::plural('Request', $changeRequests->count()) }}
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="font-size: 0.88rem;">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4 py-3">Request #</th>
                            <th class="py-3">Requested Changes</th>
                            <th class="py-3">Priority</th>
                            <th class="py-3">Status</th>
                            <th class="py-3">Submitted</th>
                            <th class="pe-4 py-3">Remarks / Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($changeRequests as $req)
                        <tr>
                            <td class="ps-4 fw-bold font-monospace text-primary">
                                {{ $req->request_number }}
                            </td>
                            <td>
                                @if(is_array($req->requested_changes))
                                    <ul class="list-unstyled mb-0 small">
                                        @foreach($req->requested_changes as $key => $chg)
                                            <li class="py-0.5">
                                                <span class="fw-semibold">{{ $chg['field'] ?? ucfirst($key) }}:</span>
                                                <span class="text-danger text-decoration-line-through me-1">{{ $chg['old'] ?: '—' }}</span>
                                                <i class="bi bi-arrow-right text-muted small"></i>
                                                <span class="text-success fw-bold ms-1">{{ $chg['new'] ?: '—' }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                                @if($req->supporting_link)
                                    @php
                                        $safeLink = trim((string) $req->supporting_link);
                                        $isSafeHttpLink = filter_var($safeLink, FILTER_VALIDATE_URL) !== false
                                            && \Illuminate\Support\Str::startsWith(strtolower($safeLink), ['http://', 'https://']);
                                    @endphp
                                    <div class="mt-1">
                                        @if($isSafeHttpLink)
                                            <a href="{{ $safeLink }}" target="_blank" rel="noopener noreferrer" class="text-decoration-none small text-primary d-inline-flex align-items-center gap-1">
                                                <i class="bi bi-link-45deg"></i> Link Attached
                                            </a>
                                        @else
                                            <span class="small text-muted">{{ \Illuminate\Support\Str::limit($safeLink, 48) }}</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td>
                                @if($req->is_urgent)
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-0.5 rounded-pill" style="font-size: 0.74rem;">
                                        <i class="bi bi-exclamation-triangle-fill me-0.5"></i> Urgent
                                    </span>
                                @else
                                    <span class="badge bg-light text-muted border px-2 py-0.5 rounded-pill" style="font-size: 0.74rem;">
                                        Normal
                                    </span>
                                @endif
                            </td>
                            <td>
                                @if($req->isPending())
                                    <span class="badge bg-warning text-dark px-2.5 py-1 rounded-pill fw-semibold" style="font-size: 0.74rem;">
                                        <i class="bi bi-hourglass-split me-1"></i>Pending
                                    </span>
                                @elseif($req->isApproved())
                                    <span class="badge bg-success text-white px-2.5 py-1 rounded-pill fw-semibold" style="font-size: 0.74rem;">
                                        <i class="bi bi-check-circle-fill me-1"></i>Approved
                                    </span>
                                @elseif($req->isRejected())
                                    <span class="badge bg-danger text-white px-2.5 py-1 rounded-pill fw-semibold" style="font-size: 0.74rem;">
                                        <i class="bi bi-x-circle-fill me-1"></i>Rejected
                                    </span>
                                @endif
                            </td>
                            <td class="text-muted" style="font-size: 0.8rem;">
                                {{ $req->created_at->format('d M Y, h:i A') }}
                            </td>
                            <td class="pe-4 text-muted small">
                                {{ $req->admin_remarks ?: ($req->reason ?: '—') }}
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        @else
        {{-- ======================================================================
             SUPER ADMIN & STAFF PROFILE VIEW: FULL ACCESS PROFILE INFO
             ====================================================================== --}}

        <!-- 1. Profile Information Form -->
        <div class="modern-section-card">
            <div class="modern-card-header">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="icon-badge-box icon-badge-primary">
                        <i class="bi bi-person-gear"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold text-heading mb-0">Personal & Account Information</h6>
                        <small class="text-muted">Update your display name, official email, and society logo/photo</small>
                    </div>
                </div>
            </div>
            <div class="modern-card-body">
                <form method="POST" action="{{ route('superadmin.profile.update') }}" enctype="multipart/form-data">
                    @csrf @method('PUT')

                    <div class="mb-4">
                        <x-profile-image-cropper
                            name="profile_image"
                            :value="$user->profile_image_url"
                            label="Profile Photo / Society Logo"
                            hint="Upload and crop image. Super Admin displays the official MultiCred logo by default."
                        />
                    </div>

                    <div class="row g-3.5 mb-4">
                        <div class="col-md-6">
                            <label for="name" class="form-label fw-semibold text-heading small mb-1.5">
                                Full Name <span class="text-danger">*</span>
                            </label>
                            <div class="input-group modern-input-group">
                                <span class="input-group-text"><i class="bi bi-person"></i></span>
                                <input type="text" id="name" name="name"
                                       class="form-control modern-form-control @error('name') is-invalid @enderror"
                                       value="{{ old('name', $user->name) }}"
                                       oninput="updatePreviewName(this.value)"
                                       required>
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label for="email" class="form-label fw-semibold text-heading small mb-1.5">
                                Email Address <span class="text-danger">*</span>
                            </label>
                            <div class="input-group modern-input-group">
                                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                <input type="email" id="email" name="email"
                                       class="form-control modern-form-control @error('email') is-invalid @enderror"
                                       value="{{ old('email', $user->email) }}"
                                       required>
                                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end pt-3 border-top">
                        <button type="submit" class="btn btn-primary px-4 fw-medium shadow-sm rounded-pill d-inline-flex align-items-center gap-1.5">
                            <i class="bi bi-check2"></i>
                            <span>Save Profile Changes</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        <!-- 2. Change Password Form (Available for ALL: Super Admin & Agents) -->
        <div class="modern-section-card">
            <div class="modern-card-header">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="icon-badge-box icon-badge-primary">
                        <i class="bi bi-key-fill"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold text-heading mb-0">Update Account Password</h6>
                        <small class="text-muted">Enhance security by using a strong, unique passkey</small>
                    </div>
                </div>
                <span class="badge bg-light text-dark border small px-2.5 py-1 rounded-pill fw-medium">
                    <i class="bi bi-shield-lock me-1 text-success"></i>Secured
                </span>
            </div>
            <div class="modern-card-body">
                <form method="POST" action="{{ route('superadmin.profile.password') }}" id="passwordForm">
                    @csrf @method('PUT')

                    <div class="mb-3.5">
                        <label for="current_password" class="form-label fw-semibold text-heading small mb-1.5">
                            Current Password <span class="text-danger">*</span>
                        </label>
                        <div class="input-group modern-input-group">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" id="current_password" name="current_password"
                                   class="form-control modern-form-control @error('current_password') is-invalid @enderror"
                                   placeholder="Enter your current password"
                                   required>
                            <button class="btn btn-outline-secondary" type="button"
                                    onclick="togglePass('current_password', this)" title="Show / Hide Password">
                                <i class="bi bi-eye"></i>
                            </button>
                            @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="row g-3.5 mb-2">
                        <div class="col-md-6">
                            <label for="password" class="form-label fw-semibold text-heading small mb-1.5">
                                New Password <span class="text-danger">*</span>
                            </label>
                            <div class="input-group modern-input-group">
                                <span class="input-group-text"><i class="bi bi-shield-check"></i></span>
                                <input type="password" id="password" name="password"
                                       class="form-control modern-form-control @error('password') is-invalid @enderror"
                                       placeholder="Minimum 8 characters"
                                       oninput="checkPasswordStrength(this.value)"
                                       required minlength="8">
                                <button class="btn btn-outline-secondary" type="button"
                                        onclick="togglePass('password', this)" title="Show / Hide Password">
                                <i class="bi bi-eye"></i>
                            </button>
                                @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label for="password_confirmation" class="form-label fw-semibold text-heading small mb-1.5">
                                Confirm New Password <span class="text-danger">*</span>
                            </label>
                            <div class="input-group modern-input-group">
                                <span class="input-group-text"><i class="bi bi-check2-circle"></i></span>
                                <input type="password" id="password_confirmation" name="password_confirmation"
                                       class="form-control modern-form-control"
                                       placeholder="Re-type new password"
                                       oninput="checkPasswordMatch()"
                                       required>
                                <button class="btn btn-outline-secondary" type="button"
                                        onclick="togglePass('password_confirmation', this)" title="Show / Hide Password">
                                <i class="bi bi-eye"></i>
                            </button>
                            </div>
                            <div id="passwordMatchHint" class="small mt-1 d-none"></div>
                        </div>
                    </div>

                    <!-- Password Strength Meter -->
                    <div class="mb-4 pt-1">
                        <div class="d-flex align-items-center justify-content-between mb-1.5 small">
                            <span class="text-muted" style="font-size: 0.78rem;">Password Strength:</span>
                            <span id="strengthLabel" class="fw-semibold text-muted" style="font-size: 0.78rem;">Not entered</span>
                        </div>
                        <div class="d-flex gap-1.5" style="max-width: 280px;">
                            <div class="pwd-strength-bar" id="pwdBar1"></div>
                            <div class="pwd-strength-bar" id="pwdBar2"></div>
                            <div class="pwd-strength-bar" id="pwdBar3"></div>
                            <div class="pwd-strength-bar" id="pwdBar4"></div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end pt-3 border-top">
                        <button type="submit" class="btn btn-dark px-4 fw-medium shadow-sm rounded-pill d-inline-flex align-items-center gap-1.5">
                            <i class="bi bi-lock-fill"></i>
                            <span>Update Password</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</div>

@if($user->isAgent() && ! $user->isSuperAdmin())
{{-- ── 4. Simple Clean Request Form Modal ───────────────────────────────── --}}
<div class="modal fade" id="requestChangeModal" tabindex="-1" aria-labelledby="requestChangeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content simple-modal-content border-0">
            <!-- Modal Header -->
            <div class="modal-header border-bottom py-3 px-4 d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="modal-title fw-bold text-heading mb-0" id="requestChangeModalLabel" style="font-size: 1.05rem;">Request Profile Edit</h5>
                    <div class="text-muted small" style="font-size: 0.78rem;">Fill only the fields you wish to update</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form method="POST" action="{{ route('superadmin.profile.request-change') }}" enctype="multipart/form-data" id="agentRequestForm">
                @csrf
                <div class="modal-body p-4">

                    <!-- Urgent Request Switch (Simple & Subtle) -->
                    <div class="form-check form-switch mb-3 p-2.5 px-3 bg-light rounded-3 d-flex align-items-center justify-content-between">
                        <label class="form-check-label small fw-semibold text-danger mb-0" for="is_urgent">
                            <i class="bi bi-lightning-charge-fill me-1"></i> Mark as Urgent Request <span class="text-muted fw-normal" style="font-size: 0.74rem;">(e.g. SIM change, lost device)</span>
                        </label>
                        <input class="form-check-input ms-0" type="checkbox" role="switch" id="is_urgent" name="is_urgent" value="1" style="width: 2.2em; height: 1.15em;">
                    </div>

                    <div class="row g-3">
                        <!-- Mobile Number -->
                        <div class="col-md-6">
                            <label for="req_phone" class="form-label small fw-medium text-secondary mb-1">
                                New Mobile Number
                            </label>
                            <input type="text" id="req_phone" name="phone"
                                   class="form-control form-control-sm font-monospace"
                                   placeholder="{{ $user->agentProfile?->phone ?: 'e.g. 9876543210' }}">
                        </div>

                        <!-- Full Name -->
                        <div class="col-md-6">
                            <label for="req_name" class="form-label small fw-medium text-secondary mb-1">
                                New Full Name
                            </label>
                            <input type="text" id="req_name" name="name"
                                   class="form-control form-control-sm"
                                   placeholder="{{ $user->name }}">
                        </div>

                        <!-- Email Address -->
                        <div class="col-md-6">
                            <label for="req_email" class="form-label small fw-medium text-secondary mb-1">
                                New Email Address
                            </label>
                            <input type="email" id="req_email" name="email"
                                   class="form-control form-control-sm"
                                   placeholder="{{ $user->email ?: 'e.g. agent@example.com' }}">
                            <div class="form-check mt-1">
                                <input class="form-check-input" type="checkbox" value="delete" id="email_action" name="email_action"
                                       onchange="toggleEmailDelete(this.checked)">
                                <label class="form-check-label small text-danger" for="email_action" style="font-size: 0.75rem;">
                                    Request to remove email
                                </label>
                            </div>
                        </div>

                        <!-- Operating Locality (Place) -->
                        <div class="col-md-6">
                            <label for="req_place" class="form-label small fw-medium text-secondary mb-1">
                                New Operating Locality
                            </label>
                            <input type="text" id="req_place" name="place"
                                   class="form-control form-control-sm"
                                   placeholder="{{ $user->agentProfile?->place ?: 'e.g. Ernakulam' }}">
                        </div>

                        <!-- Profile Photo File -->
                        <div class="col-md-6">
                            <label for="profile_image_file" class="form-label small fw-medium text-secondary mb-1">
                                New Profile Photo
                            </label>
                            <input type="file" id="profile_image_file" name="profile_image_file"
                                   class="form-control form-control-sm" accept="image/*">
                            <div class="text-muted small mt-0.5" style="font-size: 0.72rem;">JPG, PNG, WebP up to 5MB</div>
                        </div>

                        <!-- Supporting Document Link -->
                        <div class="col-md-6">
                            <label for="supporting_link" class="form-label small fw-medium text-secondary mb-1">
                                Supporting Link <span class="text-muted fw-normal">(Optional)</span>
                            </label>
                            <input type="url" id="supporting_link" name="supporting_link"
                                   class="form-control form-control-sm"
                                   placeholder="https://drive.google.com/...">
                        </div>

                        <!-- Reason / Urgency Note -->
                        <div class="col-12">
                            <label for="reason" class="form-label small fw-medium text-secondary mb-1">
                                Reason for Request <span class="text-danger">*</span>
                            </label>
                            <textarea id="reason" name="reason" rows="2"
                                      class="form-control form-control-sm"
                                      placeholder="Briefly state reason for requested update..." required></textarea>
                        </div>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="modal-footer border-top bg-light-subtle py-2.5 px-4 d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary px-3 fw-medium d-inline-flex align-items-center gap-1">
                        <i class="bi bi-send"></i>
                        <span>Submit Request</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

{{-- ── 5. Client Scripts ────────────────────────────────────────────────── --}}
<script>
function togglePass(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const icon = btn.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        if (icon) {
            icon.classList.remove('bi-eye');
            icon.classList.add('bi-eye-slash');
        }
    } else {
        input.type = 'password';
        if (icon) {
            icon.classList.remove('bi-eye-slash');
            icon.classList.add('bi-eye');
        }
    }
}

function updatePreviewName(val) {
    const el = document.getElementById('sideUserName');
    if (el) el.innerText = val.trim() || 'User';
}

function checkPasswordStrength(password) {
    const bars = [
        document.getElementById('pwdBar1'),
        document.getElementById('pwdBar2'),
        document.getElementById('pwdBar3'),
        document.getElementById('pwdBar4')
    ];
    const label = document.getElementById('strengthLabel');
    if (!bars[0] || !label) return;

    // Reset bars
    bars.forEach(b => {
        b.style.backgroundColor = '#E2E8F0';
    });

    if (!password) {
        label.innerText = 'Not entered';
        label.className = 'fw-semibold text-muted';
        return;
    }

    let score = 0;
    if (password.length >= 8) score++;
    if (password.length >= 12) score++;
    if (/[A-Z]/.test(password) && /[a-z]/.test(password)) score++;
    if (/[0-9]/.test(password) || /[^A-Za-z0-9]/.test(password)) score++;

    const colors = ['#EF4444', '#F59E0B', '#3B82F6', '#10B981'];
    const labels = ['Weak', 'Fair', 'Good', 'Strong'];

    for (let i = 0; i < score; i++) {
        bars[i].style.backgroundColor = colors[score - 1];
    }

    label.innerText = labels[score - 1] || 'Weak';
    label.style.color = colors[score - 1] || '#EF4444';

    checkPasswordMatch();
}

function checkPasswordMatch() {
    const pwd = document.getElementById('password')?.value;
    const conf = document.getElementById('password_confirmation')?.value;
    const hint = document.getElementById('passwordMatchHint');
    if (!hint) return;

    if (!conf) {
        hint.classList.add('d-none');
        return;
    }

    hint.classList.remove('d-none');
    if (pwd === conf) {
        hint.innerHTML = '<span class="text-success fw-medium"><i class="bi bi-check-circle-fill me-1"></i> Passwords match</span>';
    } else {
        hint.innerHTML = '<span class="text-danger fw-medium"><i class="bi bi-x-circle-fill me-1"></i> Passwords do not match</span>';
    }
}

function toggleEmailDelete(isDelete) {
    const emailInput = document.getElementById('req_email');
    if (!emailInput) return;
    if (isDelete) {
        emailInput.disabled = true;
        emailInput.value = '';
        emailInput.placeholder = '[Requesting Email Removal / Deletion]';
    } else {
        emailInput.disabled = false;
        emailInput.placeholder = 'Current: {{ $user->email ?: 'None' }}';
    }
}

function copyText(text, btn) {
    if (!text || text === '—') return;
    navigator.clipboard.writeText(text).then(() => {
        const icon = btn.querySelector('i');
        if (icon) {
            icon.classList.remove('bi-clipboard');
            icon.classList.add('bi-check-lg');
            setTimeout(() => {
                icon.classList.remove('bi-check-lg');
                icon.classList.add('bi-clipboard');
            }, 1800);
        }
    });
}
</script>
@endsection
