<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#14532D">
    <title>@yield('page-title', 'Dashboard') — MultiCred</title>
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">

    <script>
        (function() {
            try {
                var theme = localStorage.getItem('multicred_theme');
                if (!theme) {
                    theme = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
                }
                var metaTheme = document.querySelector('meta[name="theme-color"]');
                if (theme === 'dark') {
                    document.documentElement.classList.add('dark');
                    document.documentElement.setAttribute('data-theme', 'dark');
                    document.documentElement.setAttribute('data-bs-theme', 'dark');
                    if (metaTheme) metaTheme.setAttribute('content', '#090F0C');
                } else {
                    document.documentElement.classList.remove('dark');
                    document.documentElement.setAttribute('data-theme', 'light');
                    document.documentElement.setAttribute('data-bs-theme', 'light');
                    if (metaTheme) metaTheme.setAttribute('content', '#14532D');
                }
                if (window.innerWidth >= 768 && localStorage.getItem('multicred_sidebar_collapsed') === '1') {
                    document.documentElement.classList.add('sidebar-collapsed');
                }
            } catch (e) {}
        })();
    </script>

    <!-- Bootstrap 5 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @include('partials.enterprise-theme')
    <!-- Cropper.js CSS -->
    <link rel="stylesheet" href="{{ asset('vendor/cropperjs/cropper.min.css') }}">
    @stack('styles')
</head>
<body class="{{ ((auth()->check() && auth()->user()->isAgent() && !auth()->user()->isAdmin()) || request()->is('agent*')) ? 'is-agent-context' : '' }}">

<!-- Mobile Sidebar Backdrop -->
<div id="sidebar-backdrop" onclick="closeSidebar()"></div>

<!-- Sidebar -->
<nav id="sidebar">
    @php
        $isPigmiOnlyAgent = auth()->check()
            && auth()->user()->isAgent()
            && ! auth()->user()->isAdmin()
            && (auth()->user()->agentProfile?->isPigmiOnly() ?? false);
        $navDashboardUrl = (auth()->check() && auth()->user()->isBranchAdmin())
            ? route('branch-admin.dashboard')
            : ((auth()->check() && auth()->user()->isAgent() && !auth()->user()->isAdmin())
                ? ($isPigmiOnlyAgent ? route('agent.pigmi.dashboard') : route('agent.dashboard'))
                : ((auth()->check() && auth()->user()->isStaff() && !auth()->user()->isAdmin())
                    ? route('staff.dashboard')
                    : route('superadmin.dashboard')));
    @endphp
    <div class="sidebar-brand">
        <a href="{{ $navDashboardUrl }}" class="brand-wrapper" title="MultiCred Co-operative Banking">
            <div class="brand-logo">
                @if(file_exists(public_path('logo.png')))
                    <img src="{{ asset('logo.png') }}" alt="MultiCred Logo">
                @else
                    <i class="bi bi-wallet2 text-white"></i>
                @endif
            </div>
            <div class="brand-text">
                <div class="brand-title-row">
                    <span class="brand-title">MultiCred</span>
                    <span class="brand-badge">{{ auth()->check() && auth()->user()->isBranchAdmin() ? 'BRANCH' : (auth()->check() && auth()->user()->isAgent() && !auth()->user()->isAdmin() ? 'AGENT' : (auth()->check() && auth()->user()->isStaff() && !auth()->user()->isAdmin() ? 'STAFF' : (auth()->check() && auth()->user()->isSuperAdmin() ? 'SUPER ADMIN' : 'ADMIN'))) }}</span>
                </div>
                <span class="brand-sub">Co-operative Banking</span>
            </div>
        </a>
        <button type="button" class="sidebar-close-btn d-md-none" onclick="closeSidebar()" title="Close Sidebar" aria-label="Close Sidebar">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    @if(auth()->check() && (auth()->user()->isBranchAdmin() || auth()->user()->isStaff()) && (auth()->user()->branch ?? auth()->user()->staffProfile?->branch))
        @php
            $userBranch = auth()->user()->branch ?? auth()->user()->staffProfile?->branch;
            $userBranchName = $userBranch->name ?? 'Branch';
            $userBranchCode = $userBranch->code ?? '';
        @endphp
        <div class="sidebar-context-widget" title="{{ $userBranchName }}@if($userBranchCode) ({{ $userBranchCode }})@endif">
            <div class="sidebar-context-avatar">
                <i class="bi bi-building"></i>
            </div>
            <div class="sidebar-context-body">
                <span class="sidebar-context-name">{{ $userBranchName }}</span>
                <span class="sidebar-context-subtitle">
                    @if($userBranchCode)
                        {{ $userBranchCode }} <span class="sidebar-context-sep">&middot;</span> Branch Office
                    @else
                        Branch Office
                    @endif
                </span>
            </div>
        </div>
    @endif

    <div class="sidebar-nav-container">
        @if(auth()->check() && auth()->user()->isBranchAdmin())
            @include('branch-admin.layouts.nav')
        @elseif(auth()->check() && auth()->user()->isAgent() && !auth()->user()->isAdmin())
            @include('agent.layouts.nav')
        @elseif(auth()->check() && auth()->user()->isStaff() && !auth()->user()->isAdmin())
            @include('staff.layouts.nav')
        @else
        <!-- Dashboard -->
        <div class="tree-diagram-wrap">
            <a href="{{ $navDashboardUrl }}"
               class="tree-root-item {{ request()->routeIs('superadmin.dashboard') || request()->routeIs('branch-admin.dashboard') ? 'active' : '' }}"
               data-tooltip="Dashboard">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </span>
            </a>
        </div>

        @if(auth()->check() && auth()->user()->isSuperAdmin())
        <div class="nav-section-title">Structure</div>

        <!-- Branch & Structure -->
        <div class="tree-diagram-wrap">
            <div class="tree-root-item {{ request()->routeIs('superadmin.branches*') || request()->routeIs('superadmin.branch-admins*') || request()->routeIs('superadmin.staff-positions*') || request()->routeIs('superadmin.agent-ranks*') || request()->routeIs('superadmin.permissions*') ? 'open active' : '' }}"
                 onclick="toggleNavGroup(this)"
                 data-tooltip="Branch & Structure">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-diagram-3"></i>
                    <span>Branch & Structure</span>
                </span>
                <i class="bi bi-chevron-down nav-group-caret"></i>
            </div>
            <div class="tree-main-trunk {{ request()->routeIs('superadmin.branches*') || request()->routeIs('superadmin.branch-admins*') || request()->routeIs('superadmin.staff-positions*') || request()->routeIs('superadmin.agent-ranks*') || request()->routeIs('superadmin.permissions*') ? 'show' : '' }}">
                <div class="tree-branch-item">
                    <a href="{{ route('superadmin.branches.index') }}"
                       class="tree-link-node {{ request()->routeIs('superadmin.branches*') ? 'active' : '' }}">
                        <i class="bi bi-building"></i>
                        <span>Branches</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('superadmin.branch-admins.index') }}"
                       class="tree-link-node {{ request()->routeIs('superadmin.branch-admins*') ? 'active' : '' }}">
                        <i class="bi bi-person-gear"></i>
                        <span>Branch Admins</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('superadmin.staff-positions.index') }}"
                       class="tree-link-node {{ request()->routeIs('superadmin.staff-positions*') ? 'active' : '' }}">
                        <i class="bi bi-person-badge"></i>
                        <span>Staff Positions</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('superadmin.agent-ranks.index') }}"
                       class="tree-link-node {{ request()->routeIs('superadmin.agent-ranks*') ? 'active' : '' }}">
                        <i class="bi bi-award"></i>
                        <span>Agent Ranks</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('superadmin.permissions.index') }}"
                       class="tree-link-node {{ request()->routeIs('superadmin.permissions*') ? 'active' : '' }}">
                        <i class="bi bi-shield-lock"></i>
                        <span>Permissions & Roles</span>
                    </a>
                </div>
            </div>
        </div>
        @endif

        @if(auth()->check() && auth()->user()->isAdmin())
        <div class="nav-section-title">People & Team</div>

        <!-- People -->
        @php
            $isPeopleActive = request()->routeIs('admin.staff.*', 'admin.agents.*', 'admin.leads.*', 'superadmin.agent-requests.*', 'superadmin.agent-passwords.*');
        @endphp
        <div class="tree-diagram-wrap">
            <div class="tree-root-item {{ $isPeopleActive ? 'open active' : '' }}"
                 onclick="toggleNavGroup(this)"
                 data-tooltip="People & Team">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-people"></i>
                    <span>People & Team</span>
                </span>
                <i class="bi bi-chevron-down nav-group-caret"></i>
            </div>
            <div class="tree-main-trunk {{ $isPeopleActive ? 'show' : '' }}">
                <div class="tree-branch-item">
                    <a href="{{ route('admin.staff.index') }}"
                       class="tree-link-node {{ request()->routeIs('admin.staff.*') ? 'active' : '' }}">
                        <i class="bi bi-person-workspace"></i>
                        <span>Staff Members</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.agents.index') }}"
                       class="tree-link-node {{ request()->routeIs('admin.agents.*') ? 'active' : '' }}">
                        <i class="bi bi-person-vcard"></i>
                        <span>Agents</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.pigmi.agents') }}"
                       class="tree-link-node {{ request()->routeIs('admin.pigmi.agents', 'admin.pigmi.agents.show') ? 'active' : '' }}">
                        <i class="bi bi-person-badge"></i>
                        <span>Collection Agents</span>
                    </a>
                </div>
                @if(auth()->user()->isSuperAdmin())
                <div class="tree-branch-item">
                    <a href="{{ route('superadmin.agent-passwords.index') }}"
                       class="tree-link-node {{ request()->routeIs('superadmin.agent-passwords.*') ? 'active' : '' }}">
                        <i class="bi bi-key"></i>
                        <span>Agent Passwords</span>
                    </a>
                </div>
                @endif
                @if(auth()->user()->isSuperAdmin())
                @php
                    $pendingProfileRequestsCount = 0;
                    try {
                        if (\Illuminate\Support\Facades\Schema::hasTable('agent_profile_change_requests')) {
                            $pendingProfileRequestsCount = \App\Models\AgentProfileChangeRequest::where('status', 'pending')->count();
                        }
                    } catch (\Throwable $e) {
                        $pendingProfileRequestsCount = 0;
                    }
                @endphp
                <div class="tree-branch-item">
                    <a href="{{ route('superadmin.agent-requests.index') }}"
                       class="tree-link-node d-flex justify-content-between align-items-center {{ request()->routeIs('superadmin.agent-requests.*') ? 'active' : '' }}">
                        <span class="d-flex align-items-center gap-2">
                            <i class="bi bi-person-lines-fill"></i>
                            <span>Agent Change Requests</span>
                        </span>
                        @if($pendingProfileRequestsCount > 0)
                            <span class="badge bg-warning text-dark rounded-pill font-monospace" style="font-size: 0.7rem;">{{ $pendingProfileRequestsCount }}</span>
                        @endif
                    </a>
                </div>
                @endif
                <div class="tree-branch-item">
                    <a href="{{ route('admin.leads.index') }}"
                       class="tree-link-node {{ request()->routeIs('admin.leads.*') ? 'active' : '' }}">
                        <i class="bi bi-briefcase"></i>
                        <span>Agent Leads</span>
                    </a>
                </div>
            </div>
        </div>
        @endif

        <div class="nav-section-title">Finance & Deposits</div>

        <!-- Deposits -->
        @php
            $isDepositsActive = request()->routeIs('admin.deposits.*', 'admin.deposit-types.*', 'admin.deposit-schemes.*');
        @endphp
        <div class="tree-diagram-wrap">
            <div class="tree-root-item {{ $isDepositsActive ? 'open active' : '' }}"
                 onclick="toggleNavGroup(this)"
                 data-tooltip="Deposit Accounts">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-piggy-bank"></i>
                    <span>Deposit Accounts</span>
                </span>
                <i class="bi bi-chevron-down nav-group-caret"></i>
            </div>

            <!-- Main Trunk -->
            <div class="tree-main-trunk {{ $isDepositsActive ? 'show' : '' }}">
                <!-- Branch 1: All Deposits -->
                <div class="tree-branch-item">
                    <a href="{{ route('admin.deposits.index') }}"
                       class="tree-link-node {{ request()->routeIs('admin.deposits.index', 'admin.deposits.create', 'admin.deposits.show', 'admin.deposits.edit', 'admin.deposits.history') ? 'active' : '' }}">
                        <i class="bi bi-folder2"></i>
                        <span>Deposit Accounts Registry</span>
                    </a>
                </div>

                <!-- Branch 2: Deposit Types & Deposit Schemes (Super Admin Only) -->
                @if(auth()->check() && auth()->user()->isSuperAdmin())
                <div class="tree-branch-item">
                    <a href="{{ route('admin.deposit-types.index') }}"
                       class="tree-link-node {{ request()->routeIs('admin.deposit-types.*') ? 'active' : '' }}">
                        <i class="bi bi-tags"></i>
                        <span>Deposit Types</span>
                    </a>
                </div>

                <div class="tree-branch-item">
                    <a href="{{ route('admin.deposit-schemes.index') }}"
                       class="tree-link-node {{ request()->routeIs('admin.deposit-schemes.*') ? 'active' : '' }}">
                        <i class="bi bi-journal-bookmark"></i>
                        <span>Deposit Schemes</span>
                    </a>
                </div>

                <div class="tree-branch-item">
                    <a href="{{ route('superadmin.financial-policies.index') }}"
                       class="tree-link-node {{ request()->routeIs('superadmin.financial-policies.*') ? 'active' : '' }}">
                        <i class="bi bi-shield-check"></i>
                        <span>Closure &amp; Penalty Rules</span>
                    </a>
                </div>
                @endif
            </div>
        </div>

        <!-- Share Management -->
        @php
            $isSharesActive = request()->routeIs('admin.shares.*');
        @endphp
        <div class="tree-diagram-wrap">
            <div class="tree-root-item {{ $isSharesActive ? 'open active' : '' }}"
                 onclick="toggleNavGroup(this)"
                 data-tooltip="Share Management">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-pie-chart"></i>
                    <span>Share Management</span>
                </span>
                <i class="bi bi-chevron-down nav-group-caret"></i>
            </div>
            <div class="tree-main-trunk {{ $isSharesActive ? 'show' : '' }}">
                <div class="tree-branch-item">
                    <a href="{{ route('admin.shares.index') }}"
                       class="tree-link-node {{ request()->routeIs('admin.shares.index', 'admin.shares.show') ? 'active' : '' }}">
                        <i class="bi bi-people"></i>
                        <span>Shareholders Registry</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.shares.transactions') }}"
                       class="tree-link-node {{ request()->routeIs('admin.shares.transactions*') ? 'active' : '' }}">
                        <i class="bi bi-receipt-cutoff"></i>
                        <span>Share Transactions</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.shares.create') }}"
                       class="tree-link-node {{ request()->routeIs('admin.shares.create') ? 'active' : '' }}">
                        <i class="bi bi-plus-circle"></i>
                        <span>Purchase / Allocate Shares</span>
                    </a>
                </div>
            </div>
        </div>

        <!-- Pigmi Collection -->
        @php
            $isPigmiActive = request()->routeIs('admin.pigmi.*');
            $pendingPigmiCount = 0;
            try {
                $navUser = auth()->user();
                $navBranchId = ($navUser && ! $navUser->isSuperAdmin())
                    ? ($navUser->branch_id ?? $navUser->staffProfile?->branch_id)
                    : null;
                $navIsRestrictedNoBranch = $navUser && ! $navUser->isSuperAdmin() && $navBranchId === null;

                if ($navUser && ! $navIsRestrictedNoBranch) {
                    if (\Illuminate\Support\Facades\Schema::hasTable('pigmi_collections')) {
                        $pendingPigmiCount += \App\Models\PigmiCollection::where('status', \App\Models\PigmiCollection::STATUS_PENDING)
                            ->when($navBranchId !== null, fn ($q) => $q->where('branch_id', $navBranchId))
                            ->count();
                    }
                    if (\Illuminate\Support\Facades\Schema::hasTable('deposit_collection_submissions')) {
                        $pendingPigmiCount += \App\Models\DepositCollectionSubmission::where('status', \App\Models\DepositCollectionSubmission::STATUS_PENDING)
                            ->when($navBranchId !== null, fn ($q) => $q->where('branch_id', $navBranchId))
                            ->count();
                    }
                }
            } catch (\Throwable $e) {
                $pendingPigmiCount = 0;
            }
        @endphp
        <div class="tree-diagram-wrap">
            <div class="tree-root-item {{ $isPigmiActive ? 'open active' : '' }}"
                 onclick="toggleNavGroup(this)"
                 data-tooltip="Pigmi Collection">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-wallet2"></i>
                    <span>Pigmi Collection</span>
                    @if($pendingPigmiCount > 0)
                        <span class="badge bg-warning text-dark rounded-pill font-monospace" style="font-size: 0.68rem;">{{ $pendingPigmiCount }}</span>
                    @endif
                </span>
                <i class="bi bi-chevron-down nav-group-caret"></i>
            </div>
            <div class="tree-main-trunk {{ $isPigmiActive ? 'show' : '' }}">
                <div class="tree-branch-item">
                    <a href="{{ route('admin.pigmi.dashboard') }}"
                       class="tree-link-node {{ request()->routeIs('admin.pigmi.dashboard') ? 'active' : '' }}">
                        <i class="bi bi-speedometer2"></i>
                        <span>Pigmi Dashboard</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.pigmi.customers') }}"
                       class="tree-link-node {{ request()->routeIs('admin.pigmi.customers*') ? 'active' : '' }}">
                        <i class="bi bi-people"></i>
                        <span>Customer Management</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.pigmi.agents') }}"
                       class="tree-link-node {{ request()->routeIs('admin.pigmi.agents', 'admin.pigmi.agents.show') ? 'active' : '' }}">
                        <i class="bi bi-person-badge"></i>
                        <span>Collection Agents</span>
                    </a>
                </div>
                @if(auth()->user()->isSuperAdmin())
                <div class="tree-branch-item">
                    <a href="{{ route('superadmin.agent-passwords.index') }}"
                       class="tree-link-node {{ request()->routeIs('superadmin.agent-passwords.*') ? 'active' : '' }}">
                        <i class="bi bi-key"></i>
                        <span>Agent Passwords</span>
                    </a>
                </div>
                @endif
                @if(auth()->check() && auth()->user()->isSuperAdmin())
                <div class="tree-branch-item">
                    <a href="{{ route('admin.pigmi.agents.activate-existing') }}"
                       class="tree-link-node {{ request()->routeIs('admin.pigmi.agents.activate-existing*') ? 'active' : '' }}">
                        <i class="bi bi-person-check"></i>
                        <span>Existing Agent Activation</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.pigmi.agents.create-collection-agent') }}"
                       class="tree-link-node {{ request()->routeIs('admin.pigmi.agents.create-collection-agent*') ? 'active' : '' }}">
                        <i class="bi bi-person-plus"></i>
                        <span>New Collection Agent</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.pigmi.limits') }}"
                       class="tree-link-node {{ request()->routeIs('admin.pigmi.limits*') ? 'active' : '' }}">
                        <i class="bi bi-sliders"></i>
                        <span>Agent Collection Limits</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.pigmi.bank-qr') }}"
                       class="tree-link-node {{ request()->routeIs('admin.pigmi.bank-qr*') ? 'active' : '' }}">
                        <i class="bi bi-qr-code"></i>
                        <span>Bank QR Management</span>
                    </a>
                </div>
                @endif
                <div class="tree-branch-item">
                    <a href="{{ route('admin.pigmi.verifications') }}"
                       class="tree-link-node d-flex justify-content-between align-items-center {{ request()->routeIs('admin.pigmi.verifications*') ? 'active' : '' }}">
                        <span class="d-flex align-items-center gap-2">
                            <i class="bi bi-shield-check"></i>
                            <span>Payment Verification</span>
                        </span>
                        @if($pendingPigmiCount > 0)
                            <span class="badge bg-warning text-dark rounded-pill font-monospace" style="font-size: 0.68rem;">{{ $pendingPigmiCount }}</span>
                        @endif
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.pigmi.ledger') }}"
                       class="tree-link-node {{ request()->routeIs('admin.pigmi.ledger*') ? 'active' : '' }}">
                        <i class="bi bi-journal-text"></i>
                        <span>Customer Ledger</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.pigmi.reports') }}"
                       class="tree-link-node {{ request()->routeIs('admin.pigmi.reports*') ? 'active' : '' }}">
                        <i class="bi bi-file-earmark-spreadsheet"></i>
                        <span>Collection Reports</span>
                    </a>
                </div>
            </div>
        </div>

        <div class="nav-section-title">Commissions & Rules</div>

        <!-- Commission -->
        @php
            $isCommissionsActive = request()->routeIs('admin.commissions.*', 'superadmin.fd-commissions*');
        @endphp
        <div class="tree-diagram-wrap">
            <div class="tree-root-item {{ $isCommissionsActive ? 'open active' : '' }}"
                 onclick="toggleNavGroup(this)"
                 data-tooltip="Commissions">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-percent"></i>
                    <span>Commission</span>
                </span>
                <i class="bi bi-chevron-down nav-group-caret"></i>
            </div>

            <!-- Main Trunk -->
            <div class="tree-main-trunk {{ $isCommissionsActive ? 'show' : '' }}">
                <div class="tree-branch-item">
                    <a href="{{ route('admin.commissions.overview') }}"
                       class="tree-link-node {{ request()->routeIs('admin.commissions.overview') ? 'active' : '' }}">
                        <i class="bi bi-speedometer2"></i>
                        <span>Overview</span>
                    </a>
                </div>

                <div class="tree-branch-item">
                    <a href="{{ route('admin.commissions.index') }}"
                       class="tree-link-node {{ request()->routeIs('admin.commissions.index', 'admin.commissions.show', 'admin.commissions.pay', 'admin.commissions.pending', 'admin.commissions.approved', 'admin.commissions.payable', 'admin.commissions.paid', 'admin.commissions.history') ? 'active' : '' }}">
                        <i class="bi bi-cash-coin"></i>
                        <span>All Commissions</span>
                    </a>
                </div>

                @if(auth()->check() && auth()->user()->isSuperAdmin())
                <div class="tree-branch-item">
                    <a href="{{ route('superadmin.fd-commissions.index') }}"
                       class="tree-link-node {{ request()->routeIs('superadmin.fd-commissions*') ? 'active' : '' }}">
                        <i class="bi bi-percent"></i>
                        <span>Deposit Commissions</span>
                    </a>
                </div>
                @endif
            </div>
        </div>

        <div class="nav-section-title">Career & Progression</div>

        <!-- Career & Progression -->
        @php
            $isCareerActive = request()->routeIs('admin.career.*', 'superadmin.promotion-rules*', 'superadmin.promotion-management*');
        @endphp
        <div class="tree-diagram-wrap">
            <div class="tree-root-item {{ $isCareerActive ? 'open active' : '' }}"
                 onclick="toggleNavGroup(this)"
                 data-tooltip="Career & Progression">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-award"></i>
                    <span>Career & Progression</span>
                </span>
                <i class="bi bi-chevron-down nav-group-caret"></i>
            </div>

            <div class="tree-main-trunk {{ $isCareerActive ? 'show' : '' }}">
                <div class="tree-branch-item">
                    <a href="{{ route('admin.career.overview') }}"
                       class="tree-link-node {{ request()->routeIs('admin.career.overview') ? 'active' : '' }}">
                        <i class="bi bi-speedometer2"></i>
                        <span>Overview</span>
                    </a>
                </div>

                <div class="tree-branch-item">
                    <a href="{{ route('admin.career.performance') }}"
                       class="tree-link-node {{ request()->routeIs('admin.career.performance', 'admin.career.agent-performance') ? 'active' : '' }}">
                        <i class="bi bi-graph-up-arrow"></i>
                        <span>Performance</span>
                    </a>
                </div>

                <div class="tree-branch-item">
                    <a href="{{ route('admin.career.requests.index') }}"
                       class="tree-link-node {{ request()->routeIs('admin.career.requests.index', 'admin.career.requests.create', 'admin.career.requests.show') ? 'active' : '' }}">
                        <i class="bi bi-clock-history"></i>
                        <span>Promotion Requests</span>
                    </a>
                </div>

                <div class="tree-branch-item">
                    <a href="{{ route('admin.career.requests.approved') }}"
                       class="tree-link-node {{ request()->routeIs('admin.career.requests.approved') ? 'active' : '' }}">
                        <i class="bi bi-check2-circle"></i>
                        <span>Approved Promotions</span>
                    </a>
                </div>

                <div class="tree-branch-item">
                    <a href="{{ route('admin.career.history') }}"
                       class="tree-link-node {{ request()->routeIs('admin.career.history') ? 'active' : '' }}">
                        <i class="bi bi-archive"></i>
                        <span>Career History</span>
                    </a>
                </div>

                @if(auth()->check() && auth()->user()->isSuperAdmin())
                <div class="tree-branch-item">
                    <a href="{{ route('superadmin.promotion-management.index') }}"
                       class="tree-link-node {{ request()->routeIs('superadmin.promotion-management*') ? 'active' : '' }}">
                        <i class="bi bi-bullseye"></i>
                        <span>Promotion Management</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('superadmin.promotion-rules.index') }}"
                       class="tree-link-node {{ request()->routeIs('superadmin.promotion-rules*') ? 'active' : '' }}">
                        <i class="bi bi-stars"></i>
                        <span>Promotion Rules</span>
                    </a>
                </div>
                @endif
            </div>
        </div>

        <div class="nav-section-title">Reports & System</div>

        <!-- Reports -->
        <div class="tree-diagram-wrap">
            <div class="tree-root-item {{ request()->routeIs('admin.reports.*') ? 'open active' : '' }}"
                 onclick="toggleNavGroup(this)"
                 data-tooltip="Reports & Analytics">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-bar-chart"></i>
                    <span>Reports</span>
                </span>
                <i class="bi bi-chevron-down nav-group-caret"></i>
            </div>

            <div class="tree-main-trunk {{ request()->routeIs('admin.reports.*') ? 'show' : '' }}">
                <div class="tree-branch-item">
                    <a href="{{ route('admin.reports.overview') }}"
                       class="tree-link-node {{ request()->routeIs('admin.reports.overview') ? 'active' : '' }}">
                        <i class="bi bi-speedometer2"></i>
                        <span>Overview</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.reports.customers') }}"
                       class="tree-link-node {{ request()->routeIs('admin.reports.customers') ? 'active' : '' }}">
                        <i class="bi bi-people"></i>
                        <span>Customers Report</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.reports.deposits') }}"
                       class="tree-link-node {{ request()->routeIs('admin.reports.deposits') ? 'active' : '' }}">
                        <i class="bi bi-piggy-bank"></i>
                        <span>Deposits Report</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.reports.commissions') }}"
                       class="tree-link-node {{ request()->routeIs('admin.reports.commissions') ? 'active' : '' }}">
                        <i class="bi bi-cash-stack"></i>
                        <span>Commissions Report</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.reports.agents') }}"
                       class="tree-link-node {{ request()->routeIs('admin.reports.agents') ? 'active' : '' }}">
                        <i class="bi bi-person-badge"></i>
                        <span>Agents Report</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.reports.career') }}"
                       class="tree-link-node {{ request()->routeIs('admin.reports.career') ? 'active' : '' }}">
                        <i class="bi bi-graph-up"></i>
                        <span>Career Report</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.reports.shares') }}"
                       class="tree-link-node {{ request()->routeIs('admin.reports.shares*') ? 'active' : '' }}">
                        <i class="bi bi-pie-chart"></i>
                        <span>Share Capital Report</span>
                    </a>
                </div>
                <div class="tree-branch-item">
                    <a href="{{ route('admin.reports.audit') }}"
                       class="tree-link-node {{ request()->routeIs('admin.reports.audit') ? 'active' : '' }}">
                        <i class="bi bi-shield-check"></i>
                        <span>Audit Report</span>
                    </a>
                </div>
            </div>
        </div>

        @if(auth()->check() && auth()->user()->isSuperAdmin())
        @php
            $superAdminOpenSupportCount = 0;
            $superAdminUnreadSupportCount = 0;
            $superAdminRecentSupportTickets = collect();
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('support_tickets')) {
                    $superAdminOpenSupportCount = \App\Models\SupportTicket::needsAttention()->count();
                    $superAdminUnreadSupportCount = (int) \App\Models\SupportTicket::sum('admin_unread_count');
                    $superAdminRecentSupportTickets = \App\Models\SupportTicket::with(['agent:id,name,agent_id,member_code'])
                        ->where(function ($q) {
                            $q->where('admin_unread_count', '>', 0)
                              ->orWhereIn('status', [\App\Models\SupportTicket::STATUS_OPEN, \App\Models\SupportTicket::STATUS_IN_PROGRESS]);
                        })
                        ->orderByDesc('admin_unread_count')
                        ->orderByDesc('last_reply_at')
                        ->limit(5)
                        ->get();
                }
            } catch (\Throwable $e) {
                $superAdminOpenSupportCount = 0;
                $superAdminUnreadSupportCount = 0;
                $superAdminRecentSupportTickets = collect();
            }
        @endphp
        <div class="nav-section-title">Help &amp; Support</div>

        <!-- Separate Help & Support Menu Item -->
        <div class="tree-diagram-wrap">
            <a href="{{ route('superadmin.support.index') }}"
               class="tree-root-item d-flex align-items-center justify-content-between {{ request()->routeIs('superadmin.support.*') ? 'active' : '' }}"
               data-tooltip="Help & Support">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-headset"></i>
                    <span>Help &amp; Support</span>
                </span>
                @if($superAdminUnreadSupportCount > 0)
                    <span class="badge bg-danger text-white rounded-pill font-monospace" style="font-size: 0.68rem; padding: 2px 7px;" title="{{ $superAdminUnreadSupportCount }} unread agent message(s)">
                        {{ $superAdminUnreadSupportCount > 99 ? '99+' : $superAdminUnreadSupportCount }}
                    </span>
                @elseif($superAdminOpenSupportCount > 0)
                    <span class="badge bg-warning text-dark rounded-pill font-monospace" style="font-size: 0.68rem; padding: 2px 7px;" title="{{ $superAdminOpenSupportCount }} active ticket(s)">
                        {{ $superAdminOpenSupportCount > 99 ? '99+' : $superAdminOpenSupportCount }}
                    </span>
                @endif
            </a>
        </div>

        @php
            $superAdminUnreadMailCount = (int) \Illuminate\Support\Facades\Cache::get('superadmin_mail.inbox_unread_count', 0);
        @endphp
        <!-- Dedicated Super Admin Mail Inbox (contact@paamcos.in) -->
        <div class="tree-diagram-wrap">
            <a href="{{ route('superadmin.mail.index') }}"
               class="tree-root-item d-flex align-items-center justify-content-between {{ request()->routeIs('superadmin.mail.*') ? 'active' : '' }}"
               data-tooltip="Mail Inbox">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-envelope"></i>
                    <span>Mail Inbox</span>
                </span>
                <span id="sidebarMailUnreadBadge"
                      class="badge bg-primary text-white rounded-pill font-monospace {{ $superAdminUnreadMailCount > 0 ? '' : 'd-none' }}"
                      style="font-size: 0.68rem; padding: 2px 7px;"
                      title="{{ $superAdminUnreadMailCount }} unread email(s)">
                    {{ $superAdminUnreadMailCount > 99 ? '99+' : $superAdminUnreadMailCount }}
                </span>
            </a>
        </div>

        <!-- Automated Mail Delivery & Period Reminders (Super Admin) -->
        <div class="tree-diagram-wrap">
            <a href="{{ route('superadmin.mail-delivery.index') }}"
               class="tree-root-item {{ request()->routeIs('superadmin.mail-delivery.*') ? 'active' : '' }}"
               data-tooltip="Mail Delivery & Reminders">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-send-check"></i>
                    <span>Mail Delivery</span>
                </span>
            </a>
        </div>

        <!-- Mobile App Distribution & APK Releases (Super Admin) -->
        <div class="tree-diagram-wrap">
            <a href="{{ route('superadmin.app-release.index') }}"
               class="tree-root-item {{ request()->routeIs('superadmin.app-release.*') ? 'active' : '' }}"
               data-tooltip="Mobile App & APK">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-phone"></i>
                    <span>Mobile App &amp; APK</span>
                </span>
            </a>
        </div>
        @endif

        @if(auth()->check() && auth()->user()->isAdmin())
        <!-- Profile Settings (All Admins) -->
        <div class="tree-diagram-wrap">
            <a href="{{ route('superadmin.profile') }}"
               class="tree-root-item {{ request()->routeIs('superadmin.profile*') ? 'active' : '' }}"
               data-tooltip="Profile Settings">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-gear"></i>
                    <span>Profile Settings</span>
                </span>
            </a>
        </div>
        @endif
        @endif
    </div>

    <!-- Sidebar footer -->
    @php
        $sidebarRoleLabel = auth()->check() && auth()->user()->isSuperAdmin()
            ? 'Super Admin'
            : (auth()->check() && auth()->user()->isBranchAdmin()
                ? 'Branch Admin'
                : (auth()->check() && auth()->user()->isAgent() && !auth()->user()->isAdmin()
                    ? 'Agent'
                    : (auth()->check() && auth()->user()->isStaff() && !auth()->user()->isAdmin()
                        ? 'Staff'
                        : 'Logged in as')));
        $sidebarUserName = auth()->user()->name
            ?? (auth()->check() && auth()->user()->isBranchAdmin() ? 'Branch Administrator' : 'System Administrator');
        $sidebarInitials = collect(preg_split('/\s+/', trim($sidebarUserName)))
            ->filter()
            ->take(2)
            ->map(fn ($word) => strtoupper(substr($word, 0, 1)))
            ->implode('') ?: 'AD';
    @endphp
    <div class="sidebar-footer">
        <div class="sidebar-user-info" data-tooltip="{{ $sidebarUserName }} ({{ $sidebarRoleLabel }})" title="{{ $sidebarUserName }}">
            <div class="sidebar-user-row">
                <div class="sidebar-footer-avatar">
                    @if(auth()->check() && auth()->user()->profile_image_url)
                        <img src="{{ auth()->user()->profile_image_url }}" alt="{{ $sidebarUserName }}">
                    @else
                        {{ $sidebarInitials }}
                    @endif
                </div>
                <div class="sidebar-footer-text">
                    <div class="sidebar-footer-label">{{ $sidebarRoleLabel }}</div>
                    <div class="sidebar-footer-name text-truncate">{{ $sidebarUserName }}</div>
                </div>
            </div>
        </div>
        <form action="{{ route('superadmin.logout') }}" method="POST" class="m-0 p-0">
            @csrf
            <button type="submit" class="sidebar-signout-btn" data-tooltip="Sign Out" title="Sign Out">
                <i class="bi bi-box-arrow-left"></i>
                <span>Sign Out</span>
            </button>
        </form>
    </div>
</nav>
<div id="sidebar-floating-tooltip" role="tooltip" aria-hidden="true"></div>

<!-- Main -->
<div id="main-content">
    <!-- Top Bar -->
    <header id="topbar">
        @php
            $isAgentUserContext = (auth()->check() && auth()->user()->isAgent() && !auth()->user()->isAdmin()) || request()->is('agent*');
        @endphp
        <div class="d-flex align-items-center gap-2 min-w-0" style="min-width: 0; flex: 1;">
            @if($isAgentUserContext)
                <!-- Agent Mobile App Brand Logo -->
                <a href="{{ $isPigmiOnlyAgent ? route('agent.pigmi.dashboard') : route('agent.dashboard') }}" class="d-flex d-md-none align-items-center gap-2 text-decoration-none flex-shrink-0" title="MultiCred">
                    <div class="bg-primary bg-opacity-10 d-flex align-items-center justify-content-center p-1 border border-primary border-opacity-25 rounded-2" style="width: 32px; height: 32px;">
                        @if(file_exists(public_path('logo.png')))
                            <img src="{{ asset('logo.png') }}" alt="Logo" style="width: 22px; height: 22px; object-fit: contain;">
                        @else
                            <i class="bi bi-wallet2 text-primary fs-6"></i>
                        @endif
                    </div>
                </a>
                <button class="sidebar-toggle-btn d-none d-md-flex" id="sidebarToggleBtn" type="button" onclick="toggleSidebar()" title="Toggle Sidebar" aria-label="Toggle Sidebar">
                    <i class="bi bi-list fs-5"></i>
                </button>
            @else
                <button class="sidebar-toggle-btn" id="sidebarToggleBtn" type="button" onclick="toggleSidebar()" title="Toggle Sidebar" aria-label="Toggle Sidebar">
                    <i class="bi bi-list fs-5"></i>
                </button>
            @endif
            <span class="topbar-title text-truncate fw-bold" style="color: var(--text-heading);" title="@yield('page-title', 'Dashboard')">@yield('page-title', 'Dashboard')</span>
        </div>
        <div class="d-flex align-items-center gap-2 flex-shrink-0">
            <!-- Global Light / Dark Theme Switcher -->
            <button type="button" class="theme-toggle-btn" id="themeToggleBtn" onclick="toggleTheme()" title="Switch Light/Dark Theme" aria-label="Toggle Theme">
                <i class="bi bi-sun-fill theme-icon-light"></i>
                <i class="bi bi-moon-fill theme-icon-dark"></i>
            </button>

            @if(auth()->check() && auth()->user()->isSuperAdmin() && !$isAgentUserContext)
                <a href="{{ route('superadmin.mail.index') }}"
                   class="theme-toggle-btn position-relative text-decoration-none"
                   style="{{ request()->routeIs('superadmin.mail.*') ? 'background: var(--color-primary-light); color: var(--color-primary); border-color: var(--color-primary-border);' : '' }}"
                   title="Mail Inbox ({{ config('superadmin_mail.username') }})"
                   aria-label="Mail Inbox">
                    <i class="bi bi-envelope"></i>
                    <span id="topbarMailUnreadBadge"
                          class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-primary {{ ($superAdminUnreadMailCount ?? 0) > 0 ? '' : 'd-none' }}"
                          style="font-size: 0.62rem; padding: 2px 5px;">
                        {{ ($superAdminUnreadMailCount ?? 0) > 99 ? '99+' : ($superAdminUnreadMailCount ?? 0) }}
                    </span>
                </a>
                <!-- Separate Super Admin Help & Support Notice Dropdown -->
                <div class="dropdown">
                    <button type="button"
                            class="theme-toggle-btn position-relative"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                            title="Agent Help & Support Notices"
                            aria-label="Agent Help & Support Notices">
                        <i class="bi bi-headset"></i>
                        @if(($superAdminUnreadSupportCount ?? 0) > 0)
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"
                                  style="font-size: 0.62rem; padding: 2px 5px;">
                                {{ ($superAdminUnreadSupportCount ?? 0) > 99 ? '99+' : $superAdminUnreadSupportCount }}
                            </span>
                        @elseif(($superAdminOpenSupportCount ?? 0) > 0)
                            <span class="position-absolute top-0 start-100 translate-middle p-1 bg-warning border border-light rounded-circle"></span>
                        @endif
                    </button>
                    <div class="dropdown-menu dropdown-menu-end border shadow-sm mt-1 p-0 overflow-hidden" style="width: 330px; max-width: 92vw; z-index: 1060;">
                        <div class="px-3 py-2.5 border-bottom d-flex justify-content-between align-items-center" style="background: var(--surface-subtle); border-color: var(--border-color) !important;">
                            <div class="fw-bold small d-flex align-items-center gap-1.5" style="color: var(--text-heading);">
                                <i class="bi bi-headset text-danger"></i>
                                <span>Support Notices</span>
                            </div>
                            <span class="badge {{ ($superAdminUnreadSupportCount ?? 0) > 0 ? 'bg-danger' : 'bg-secondary' }} rounded-pill" style="font-size: 0.68rem;">
                                {{ $superAdminUnreadSupportCount ?? 0 }} Unread
                            </span>
                        </div>
                        <div style="max-height: 280px; overflow-y: auto;">
                            @forelse(($superAdminRecentSupportTickets ?? collect()) as $noticeTicket)
                                <a href="{{ route('superadmin.support.show', $noticeTicket) }}"
                                   class="dropdown-item py-2.5 px-3 border-bottom text-wrap {{ $noticeTicket->admin_unread_count > 0 ? 'bg-warning-subtle bg-opacity-25' : '' }}"
                                   style="border-color: var(--border-color) !important;">
                                    <div class="d-flex justify-content-between align-items-center gap-2 mb-0.5">
                                        <span class="fw-semibold small text-truncate" style="color: var(--text-heading);">{{ $noticeTicket->agent?->name ?? 'Agent' }}</span>
                                        <span class="font-monospace text-muted" style="font-size: 0.68rem;">{{ $noticeTicket->ticket_number }}</span>
                                    </div>
                                    <div class="small text-secondary text-truncate">{{ $noticeTicket->subject }}</div>
                                    <div class="d-flex justify-content-between align-items-center mt-1">
                                        <span class="text-muted" style="font-size: 0.7rem;">
                                            {{ $noticeTicket->last_reply_at?->diffForHumans() ?? $noticeTicket->created_at?->diffForHumans() }}
                                        </span>
                                        @if($noticeTicket->admin_unread_count > 0)
                                            <span class="badge bg-danger rounded-pill" style="font-size: 0.64rem;">{{ $noticeTicket->admin_unread_count }} new</span>
                                        @else
                                            <span class="badge border rounded-pill" style="font-size: 0.64rem; background: var(--surface-subtle); color: var(--text-heading); border-color: var(--border-color) !important;">{{ $noticeTicket->statusLabel() }}</span>
                                        @endif
                                    </div>
                                </a>
                            @empty
                                <div class="text-center py-4 px-3 text-muted small">
                                    <i class="bi bi-check2-circle fs-4 d-block mb-1 text-success"></i>
                                    No pending agent support notices.
                                </div>
                            @endforelse
                        </div>
                        <div class="p-2 text-center border-top" style="background: var(--card-bg); border-color: var(--border-color) !important;">
                            <a href="{{ route('superadmin.support.index') }}" class="btn btn-dark btn-sm w-100 rounded-pill">
                                Open Help &amp; Support Center
                            </a>
                        </div>
                    </div>
                </div>
            @endif

            @if($isAgentUserContext)
                @include('agent.notifications.partials.popup')

                <!-- Agent Profile Dropdown -->
                <div class="dropdown">
                    <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle dropdown-toggle-nocaret" data-bs-toggle="dropdown" aria-expanded="false" title="Account Menu">
                        @if(auth()->user()?->profile_image_url)
                            <img src="{{ auth()->user()->profile_image_url }}" alt="{{ auth()->user()->name }}" class="user-avatar object-fit-cover border">
                        @else
                            <div class="user-avatar">{{ strtoupper(substr(auth()->user()->name ?? 'AG', 0, 2)) }}</div>
                        @endif
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end border mt-1 p-2" style="min-width: 220px; z-index: 1060;">
                        <li class="px-2 py-2 mb-1 border-bottom">
                            <div class="fw-bold text-truncate" style="color: var(--text-heading); font-size: 0.88rem;">{{ auth()->user()->name ?? 'Agent' }}</div>
                            <div class="small text-muted" style="font-size: 0.72rem;">{{ auth()->user()->email ?? '' }}</div>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace mt-1" style="font-size: 0.65rem;">
                                {{ auth()->user()->agentProfile?->member_code ?? 'AGENT' }}
                            </span>
                        </li>
                        <li>
                            <a class="dropdown-item py-2 d-flex align-items-center gap-2 small" href="{{ route('superadmin.profile') }}">
                                <i class="bi bi-person text-muted"></i>
                                <span>My Profile</span>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item py-2 d-flex align-items-center gap-2 small" href="{{ route('agent.performance') }}">
                                <i class="bi bi-award text-muted"></i>
                                <span>Career & Promotion</span>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item py-2 d-flex align-items-center gap-2 small" href="{{ route('admin.commissions.overview') }}">
                                <i class="bi bi-cash-coin text-muted"></i>
                                <span>Commissions</span>
                            </a>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <form action="{{ route('superadmin.logout') }}" method="POST" class="m-0 p-0">
                                @csrf
                                <button type="submit" class="dropdown-item py-2 d-flex align-items-center gap-2 small text-danger fw-semibold">
                                    <i class="bi bi-box-arrow-right"></i>
                                    <span>Sign Out</span>
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            @else
                <!-- Admin / Staff / Branch Admin Profile Dropdown -->
                <div class="dropdown">
                    <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle dropdown-toggle-nocaret gap-2" data-bs-toggle="dropdown" aria-expanded="false" title="Account Menu">
                        @if(auth()->user()?->profile_image_url)
                            <img src="{{ auth()->user()->profile_image_url }}" alt="{{ auth()->user()->name }}" class="user-avatar object-fit-cover border bg-white p-0.5 rounded-circle">
                        @else
                            <div class="user-avatar">{{ strtoupper(substr(auth()->user()->name ?? 'AD', 0, 2)) }}</div>
                        @endif
                        <div class="d-none d-sm-block text-truncate text-start" style="max-width: 140px;">
                            <div style="font-weight:600;font-size:0.8rem;color:var(--text-heading);" class="text-truncate">{{ auth()->user()->name ?? 'User' }}</div>
                            <div style="font-size:0.7rem;color:var(--text-muted);" class="text-truncate">
                                {{ auth()->check() && auth()->user()->isSuperAdmin() ? 'Super Admin' : (auth()->check() && auth()->user()->isBranchAdmin() ? 'Branch Admin' : (auth()->check() && auth()->user()->isStaff() ? 'Staff' : 'Administrator')) }}
                            </div>
                        </div>
                        <i class="bi bi-chevron-down text-muted small d-none d-sm-inline" style="font-size: 0.65rem;"></i>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end border mt-1 p-2" style="min-width: 220px; z-index: 1060;">
                        <li class="px-2 py-2 mb-1 border-bottom">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                @if(auth()->user()?->profile_image_url)
                                    <img src="{{ auth()->user()->profile_image_url }}" alt="{{ auth()->user()->name }}" class="border border-1 border-secondary border-opacity-25 bg-white p-0.5 rounded-circle flex-shrink-0" style="width: 32px; height: 32px; object-fit: cover;">
                                @endif
                                <div class="min-w-0">
                                    <div class="fw-bold text-truncate" style="color:var(--text-heading); font-size: 0.88rem;">{{ auth()->user()->name ?? 'User' }}</div>
                                    <div class="small text-muted text-truncate" style="font-size: 0.72rem;">{{ auth()->user()->email ?? '' }}</div>
                                </div>
                            </div>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace" style="font-size: 0.65rem;">
                                {{ auth()->check() && auth()->user()->isSuperAdmin() ? 'SUPER ADMIN' : (auth()->check() && auth()->user()->isBranchAdmin() ? 'BRANCH ADMIN' : (auth()->check() && auth()->user()->isStaff() ? 'STAFF' : 'ADMIN')) }}
                            </span>
                        </li>
                        <li>
                            <a class="dropdown-item py-2 d-flex align-items-center gap-2 small" href="{{ route('superadmin.profile') }}">
                                <i class="bi bi-person text-muted"></i>
                                <span>My Profile</span>
                            </a>
                        </li>
                        @if(auth()->check() && auth()->user()->isSuperAdmin())
                        <li>
                            <a class="dropdown-item py-2 d-flex align-items-center gap-2 small" href="{{ route('superadmin.branches.index') }}">
                                <i class="bi bi-building text-muted"></i>
                                <span>Branches</span>
                            </a>
                        </li>
                        @endif
                        @if(auth()->check() && auth()->user()->isBranchAdmin())
                        <li>
                            <a class="dropdown-item py-2 d-flex align-items-center gap-2 small" href="{{ route('branch-admin.notifications') }}">
                                <i class="bi bi-bell text-muted"></i>
                                <span>Notifications</span>
                            </a>
                        </li>
                        @endif
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <form action="{{ route('superadmin.logout') }}" method="POST" class="m-0 p-0">
                                @csrf
                                <button type="submit" class="dropdown-item py-2 d-flex align-items-center gap-2 small text-danger fw-semibold">
                                    <i class="bi bi-box-arrow-right"></i>
                                    <span>Sign Out</span>
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            @endif
        </div>
    </header>

    <!-- Content -->
    <main class="content-wrapper">
        @include('partials.toasts')

        @if(auth()->check() && auth()->user()->isSuperAdmin() && !$isAgentUserContext && !request()->routeIs('superadmin.support.*') && ($superAdminUnreadSupportCount ?? 0) > 0)
            <div class="alert alert-warning alert-dismissible fade show d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 py-2.5 px-3 rounded-4 border shadow-sm"
                 role="alert"
                 style="border-left: 4px solid #dc3545 !important;">
                <div class="d-flex align-items-center gap-2.5">
                    <span class="rounded-circle bg-danger text-white d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width: 30px; height: 30px;">
                        <i class="bi bi-headset"></i>
                    </span>
                    <div class="small">
                        <strong class="text-dark">Agent Help &amp; Support Notice:</strong>
                        You have <strong>{{ $superAdminUnreadSupportCount }}</strong> unread {{ \Illuminate\Support\Str::plural('message', $superAdminUnreadSupportCount) }}
                        across <strong>{{ $superAdminOpenSupportCount }}</strong> active {{ \Illuminate\Support\Str::plural('ticket', $superAdminOpenSupportCount) }}.
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="{{ route('superadmin.support.index') }}" class="btn btn-dark btn-sm rounded-pill px-3">
                        View &amp; Reply
                    </a>
                    <button type="button" class="btn-close btn-sm position-static m-0" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
        @endif

        @yield('content')
    </main>

    @if((auth()->check() && auth()->user()->isAgent() && !auth()->user()->isAdmin()) || request()->is('agent*'))
    <!-- Agent Mobile Bottom App Navigation Bar -->
    <nav class="agent-mobile-bottom-nav d-flex d-md-none" aria-label="Mobile Navigation">
        <a href="{{ route('agent.dashboard') }}" class="mobile-nav-item {{ request()->routeIs('agent.dashboard') ? 'active' : '' }}">
            <i class="bi {{ request()->routeIs('agent.dashboard') ? 'bi-grid-fill' : 'bi-grid' }}"></i>
            <span>Home</span>
        </a>

        <a href="{{ route('agent.leads.index') }}" class="mobile-nav-item {{ (request()->is('agent/leads*') && !request()->routeIs('agent.leads.create')) ? 'active' : '' }}">
            <i class="bi {{ (request()->is('agent/leads*') && !request()->routeIs('agent.leads.create')) ? 'bi-briefcase-fill' : 'bi-briefcase' }}"></i>
            <span>Leads</span>
        </a>

        <!-- Center Floating Action Button (FAB) -->
        <a href="{{ route('agent.leads.create') }}" class="mobile-nav-fab {{ request()->routeIs('agent.leads.create') ? 'active' : '' }}" title="Add New Lead" aria-label="Add New Lead">
            <div class="mobile-nav-fab-btn">
                <i class="bi bi-plus-lg"></i>
            </div>
            <span>Add</span>
        </a>

        <a href="{{ route('agent.agents.index') }}" class="mobile-nav-item {{ request()->is('agent/agents*') ? 'active' : '' }}">
            <i class="bi {{ request()->is('agent/agents*') ? 'bi-people-fill' : 'bi-people' }}"></i>
            <span>Team</span>
        </a>

        <a href="{{ route('agent.performance') }}" class="mobile-nav-item {{ (request()->routeIs('agent.performance*') || request()->routeIs('agent.progress*') || request()->routeIs('agent.promotion-history*')) ? 'active' : '' }}">
            <i class="bi {{ (request()->routeIs('agent.performance*') || request()->routeIs('agent.progress*') || request()->routeIs('agent.promotion-history*')) ? 'bi-award-fill' : 'bi-award' }}"></i>
            <span>Career</span>
        </a>
    </nav>
    @endif
</div>

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@include('partials.confirm-modal')
@include('partials.loading-overlay')
@include('partials.live-search-filter')
<script>
function isMobile() {
    return window.innerWidth < 768;
}

function hideSidebarTooltip() {
    const tooltip = document.getElementById('sidebar-floating-tooltip');
    if (tooltip) {
        tooltip.classList.remove('visible');
        tooltip.setAttribute('aria-hidden', 'true');
    }
}

function toggleSidebar() {
    const sb = document.getElementById('sidebar');
    const bd = document.getElementById('sidebar-backdrop');
    hideSidebarTooltip();

    if (isMobile()) {
        const isOpen = sb && (sb.classList.contains('open') || document.body.classList.contains('sidebar-mobile-open'));
        if (isOpen) {
            closeSidebar();
        } else {
            if (sb) sb.classList.add('open');
            document.body.classList.add('sidebar-mobile-open');
            if (bd) bd.classList.add('show');
        }
    } else {
        document.body.classList.toggle('sidebar-collapsed');
        document.documentElement.classList.toggle('sidebar-collapsed', document.body.classList.contains('sidebar-collapsed'));
        const isCollapsed = document.body.classList.contains('sidebar-collapsed');
        try {
            localStorage.setItem('multicred_sidebar_collapsed', isCollapsed ? '1' : '0');
        } catch (e) {}
    }
}

function closeSidebar() {
    const sb = document.getElementById('sidebar');
    const bd = document.getElementById('sidebar-backdrop');
    if (sb) sb.classList.remove('open');
    document.body.classList.remove('sidebar-mobile-open');
    if (bd) bd.classList.remove('show');
    hideSidebarTooltip();
}

document.addEventListener('DOMContentLoaded', function() {
    if (document.documentElement.classList.contains('sidebar-collapsed')) {
        document.body.classList.add('sidebar-collapsed');
    }

    const tooltipEl = document.getElementById('sidebar-floating-tooltip');
    const navContainer = document.querySelector('.sidebar-nav-container');

    // Populate data-tooltip and title attributes, plus floating hover tooltip when collapsed
    document.querySelectorAll('#sidebar .tree-root-item, #sidebar .nav-link-item, #sidebar .sidebar-context-widget, #sidebar .sidebar-user-info, #sidebar .sidebar-signout-btn').forEach(function(item) {
        if (!item.getAttribute('data-tooltip')) {
            const textEl = item.querySelector('span span, span:last-child') || item.querySelector('span');
            const label = textEl ? textEl.textContent.trim() : item.textContent.trim();
            if (label) {
                item.setAttribute('data-tooltip', label);
            }
        }
        const tipLabel = item.getAttribute('data-tooltip');
        if (tipLabel && !item.getAttribute('title')) {
            item.setAttribute('title', tipLabel);
        }

        if (tooltipEl && tipLabel) {
            item.addEventListener('mouseenter', function() {
                const collapsed = document.body.classList.contains('sidebar-collapsed') || document.documentElement.classList.contains('sidebar-collapsed');
                if (!collapsed || isMobile()) {
                    return;
                }
                const rect = item.getBoundingClientRect();
                tooltipEl.textContent = tipLabel;
                tooltipEl.style.left = (rect.right + 10) + 'px';
                tooltipEl.style.top = (rect.top + rect.height / 2) + 'px';
                tooltipEl.setAttribute('aria-hidden', 'false');
                tooltipEl.classList.add('visible');
            });
            item.addEventListener('mouseleave', hideSidebarTooltip);
        }
    });

    if (navContainer) {
        navContainer.addEventListener('scroll', hideSidebarTooltip, { passive: true });
        const activeLink = navContainer.querySelector('.tree-link-node.active, a.tree-root-item.active');
        if (activeLink) {
            activeLink.scrollIntoView({ block: 'nearest' });
        }
    }

    // Close mobile sidebar on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && isMobile()) {
            closeSidebar();
        }
    });

    // Safe Lucide and Flowbite initialization
    if (typeof window.refreshIcons === 'function') {
        try { window.refreshIcons(); } catch (e) {}
    } else if (window.lucide && typeof window.lucide.createIcons === 'function') {
        try { window.lucide.createIcons({ icons: window.lucide.icons || {} }); } catch (e) {}
    }
    if (typeof window.initFlowbite === 'function') {
        try { window.initFlowbite(); } catch (e) {}
    }
});

let _lastViewportIsMobile = isMobile();
window.addEventListener('resize', function() {
    const nowMobile = isMobile();
    hideSidebarTooltip();
    if (!nowMobile) {
        closeSidebar();
        if (localStorage.getItem('multicred_sidebar_collapsed') === '1') {
            document.body.classList.add('sidebar-collapsed');
            document.documentElement.classList.add('sidebar-collapsed');
        } else {
            document.body.classList.remove('sidebar-collapsed');
            document.documentElement.classList.remove('sidebar-collapsed');
        }
    } else {
        if (!_lastViewportIsMobile) {
            closeSidebar();
        }
        document.body.classList.remove('sidebar-collapsed');
        document.documentElement.classList.remove('sidebar-collapsed');
    }
    _lastViewportIsMobile = nowMobile;
});

function toggleNavGroup(el) {
    const isCollapsed = document.body.classList.contains('sidebar-collapsed') || document.documentElement.classList.contains('sidebar-collapsed');
    const inner = el.nextElementSibling;
    if (isCollapsed && !isMobile()) {
        toggleSidebar();
        el.classList.add('open');
        if (inner) {
            inner.classList.add('show');
        }
        return;
    }
    el.classList.toggle('open');
    if (inner) {
        inner.classList.toggle('show');
    }
}
function toggleNavTree(el, event) {
    if (event) {
        event.stopPropagation();
    }
    el.classList.toggle('open');
    const inner = el.nextElementSibling;
    if (inner) {
        inner.classList.toggle('show');
    }
}
function toggleNavSubgroup(el, event) {
    toggleNavTree(el, event);
}

function toggleTheme() {
    const isDark = document.documentElement.classList.contains('dark') || document.documentElement.getAttribute('data-theme') === 'dark';
    const next = isDark ? 'light' : 'dark';
    const metaTheme = document.querySelector('meta[name="theme-color"]');
    try {
        localStorage.setItem('multicred_theme', next);
    } catch (e) {}
    if (next === 'dark') {
        document.documentElement.classList.add('dark');
        document.documentElement.setAttribute('data-theme', 'dark');
        document.documentElement.setAttribute('data-bs-theme', 'dark');
        if (document.body) document.body.classList.add('dark');
        if (metaTheme) metaTheme.setAttribute('content', '#090F0C');
    } else {
        document.documentElement.classList.remove('dark');
        document.documentElement.setAttribute('data-theme', 'light');
        document.documentElement.setAttribute('data-bs-theme', 'light');
        if (document.body) document.body.classList.remove('dark');
        if (metaTheme) metaTheme.setAttribute('content', '#14532D');
    }
    window.dispatchEvent(new CustomEvent('theme-changed', { detail: { theme: next } }));
}

// Seamless Dark Mode Print Switcher: ensures clean white ink-friendly paper output
(function() {
    let wasDarkBeforePrint = false;
    window.addEventListener('beforeprint', function() {
        const root = document.documentElement;
        if (root.classList.contains('dark') || root.getAttribute('data-theme') === 'dark') {
            wasDarkBeforePrint = true;
            root.classList.remove('dark');
            root.setAttribute('data-theme', 'light');
            root.setAttribute('data-bs-theme', 'light');
            if (document.body) document.body.classList.remove('dark');
        } else {
            wasDarkBeforePrint = false;
        }
    });
    window.addEventListener('afterprint', function() {
        if (wasDarkBeforePrint) {
            const root = document.documentElement;
            root.classList.add('dark');
            root.setAttribute('data-theme', 'dark');
            root.setAttribute('data-bs-theme', 'dark');
            if (document.body) document.body.classList.add('dark');
            wasDarkBeforePrint = false;
        }
    });
})();

// Global Card Fullscreen Handler
function toggleCardFullscreen(cardId) {
    const card = typeof cardId === 'string' ? document.getElementById(cardId) : cardId;
    if (!card) return;

    const btn = card.querySelector('.btn-card-fullscreen');
    const isFull = card.classList.toggle('card-fullscreen');
    document.body.classList.toggle('overflow-hidden', isFull);

    if (btn) {
        if (isFull) {
            btn.innerHTML = '<i class="bi bi-fullscreen-exit me-1"></i> Exit Full Screen';
            btn.classList.remove('btn-outline-dark');
            btn.classList.add('btn-dark');
        } else {
            btn.innerHTML = '<i class="bi bi-arrows-fullscreen me-1"></i> Full Screen';
            btn.classList.remove('btn-dark');
            btn.classList.add('btn-outline-dark');
        }
    }
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const fullCard = document.querySelector('.card-fullscreen');
        if (fullCard) {
            toggleCardFullscreen(fullCard.id);
        }
    }
});
</script>

<!-- Cropper.js Library -->
<script src="{{ asset('vendor/cropperjs/cropper.min.js') }}"></script>
@stack('scripts')
</body>
</html>
