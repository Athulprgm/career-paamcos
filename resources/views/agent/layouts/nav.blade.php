@php
    $navAgent = auth()->user()?->agentProfile;
    $navIsPigmiOnly = (bool) ($navAgent?->isPigmiOnly() ?? false);
    $navIsPigmiEnabled = (bool) ($navAgent?->isPigmiEnabled() ?? false);
    $navAllowRegister = (bool) ($navAgent?->pigmiSetting?->allowsCustomerRegistration() ?? true);
    $navIsPigmiActive = request()->routeIs('agent.pigmi.*');

    $agentSupportUnreadCount = 0;
    try {
        if (\Illuminate\Support\Facades\Schema::hasTable('support_tickets') && $navAgent) {
            $agentSupportUnreadCount = (int) \App\Models\SupportTicket::forAgent((int) $navAgent->id)->sum('agent_unread_count');
        }
    } catch (\Throwable $e) {
        $agentSupportUnreadCount = 0;
    }
@endphp

@if($navIsPigmiOnly)
    <!-- Dedicated Pigmi Collection Agent Navigation (matching Mobile App) -->
    <div class="tree-diagram-wrap">
        <a href="{{ route('agent.pigmi.dashboard') }}"
           class="tree-root-item {{ request()->routeIs('agent.pigmi.dashboard') ? 'active' : '' }}"
           data-tooltip="Pigmi Dashboard">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-wallet2"></i>
                <span>Pigmi Hub</span>
            </span>
        </a>
    </div>

    <div class="nav-section-title">Daily Collection</div>

    <div class="tree-diagram-wrap">
        <a href="{{ route('agent.pigmi.collect') }}"
           class="tree-root-item {{ request()->routeIs('agent.pigmi.collect') ? 'active' : '' }}"
           data-tooltip="Collect Pigmi">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-qr-code-scan"></i>
                <span>Collect Pigmi</span>
            </span>
        </a>
    </div>

    <div class="tree-diagram-wrap">
        <a href="{{ route('agent.pigmi.customers.index') }}"
           class="tree-root-item {{ request()->routeIs('agent.pigmi.customers.index', 'agent.pigmi.customers.show', 'agent.pigmi.customers.edit') ? 'active' : '' }}"
           data-tooltip="My Customers">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-people"></i>
                <span>My Customers</span>
            </span>
        </a>
    </div>

    @if($navAllowRegister)
    <div class="tree-diagram-wrap">
        <a href="{{ route('agent.pigmi.customers.create') }}"
           class="tree-root-item {{ request()->routeIs('agent.pigmi.customers.create') ? 'active' : '' }}"
           data-tooltip="Add Customer">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-person-plus"></i>
                <span>Add Customer</span>
            </span>
        </a>
    </div>
    @endif

    <div class="tree-diagram-wrap">
        <a href="{{ route('agent.pigmi.history') }}"
           class="tree-root-item {{ request()->routeIs('agent.pigmi.history', 'agent.pigmi.collections.*') ? 'active' : '' }}"
           data-tooltip="Pigmi History">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-clock-history"></i>
                <span>Collection History</span>
            </span>
        </a>
    </div>

    <div class="nav-section-title">Deposit Schemes</div>

    <div class="tree-diagram-wrap">
        <a href="{{ route('agent.pigmi.deposits.index') }}"
           class="tree-root-item {{ request()->routeIs('agent.pigmi.deposits.index') ? 'active' : '' }}"
           data-tooltip="Deposit Accounts">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-layers"></i>
                <span>Deposit Accounts</span>
            </span>
        </a>
    </div>

    <div class="tree-diagram-wrap">
        <a href="{{ route('agent.pigmi.deposits.collect') }}"
           class="tree-root-item {{ request()->routeIs('agent.pigmi.deposits.collect', 'agent.pigmi.deposits.collect-account') ? 'active' : '' }}"
           data-tooltip="Collect Deposit">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-cash-stack"></i>
                <span>Collect Deposit</span>
            </span>
        </a>
    </div>

    <div class="tree-diagram-wrap">
        <a href="{{ route('agent.pigmi.deposit-collections.index') }}"
           class="tree-root-item {{ request()->routeIs('agent.pigmi.deposit-collections.*') ? 'active' : '' }}"
           data-tooltip="Deposit History">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-journal-check"></i>
                <span>Deposit History</span>
            </span>
        </a>
    </div>
@else
    <!-- Dashboard -->
    <div class="tree-diagram-wrap">
        <a href="{{ route('agent.dashboard') }}"
           class="tree-root-item {{ request()->routeIs('agent.dashboard') ? 'active' : '' }}"
           data-tooltip="Dashboard">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-speedometer2"></i>
                <span>Dashboard</span>
            </span>
        </a>
    </div>

    <div class="nav-section-title">Operations</div>

    <!-- Business / Leads -->
    <div class="tree-diagram-wrap">
        <a href="{{ route('agent.leads.index') }}"
           class="tree-root-item {{ request()->routeIs('agent.leads.*') ? 'active' : '' }}"
           data-tooltip="My Leads">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-briefcase"></i>
                <span>My Leads</span>
            </span>
        </a>
    </div>

    <!-- My Team / Agents -->
    <div class="tree-diagram-wrap">
        <a href="{{ route('agent.agents.index') }}"
           class="tree-root-item {{ request()->routeIs('agent.agents.*') ? 'active' : '' }}"
           data-tooltip="Downline Network">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-people"></i>
                <span>Downline Network</span>
            </span>
        </a>
    </div>

    <!-- My Shares -->
    <div class="tree-diagram-wrap">
        <a href="{{ route('agent.shares.index') }}"
           class="tree-root-item {{ request()->routeIs('agent.shares.*') ? 'active' : '' }}"
           data-tooltip="My Shares">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-pie-chart"></i>
                <span>My Shares</span>
            </span>
        </a>
    </div>

    @if($navIsPigmiEnabled)
    <!-- Pigmi Collection Module (dual-role field agent) -->
    <div class="tree-diagram-wrap">
        <div class="tree-root-item {{ $navIsPigmiActive ? 'open active' : '' }}"
             onclick="toggleNavGroup(this)"
             data-tooltip="Pigmi Collection">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-wallet2"></i>
                <span>Pigmi Collection</span>
            </span>
            <i class="bi bi-chevron-down nav-group-caret"></i>
        </div>
        <div class="tree-main-trunk {{ $navIsPigmiActive ? 'show' : '' }}">
            <div class="tree-branch-item">
                <a href="{{ route('agent.pigmi.dashboard') }}"
                   class="tree-link-node {{ request()->routeIs('agent.pigmi.dashboard') ? 'active' : '' }}">
                    <i class="bi bi-speedometer2"></i>
                    <span>Pigmi Hub</span>
                </a>
            </div>
            <div class="tree-branch-item">
                <a href="{{ route('agent.pigmi.collect') }}"
                   class="tree-link-node {{ request()->routeIs('agent.pigmi.collect') ? 'active' : '' }}">
                    <i class="bi bi-qr-code-scan"></i>
                    <span>Collect Pigmi</span>
                </a>
            </div>
            <div class="tree-branch-item">
                <a href="{{ route('agent.pigmi.customers.index') }}"
                   class="tree-link-node {{ request()->routeIs('agent.pigmi.customers.*') ? 'active' : '' }}">
                    <i class="bi bi-people"></i>
                    <span>My Customers</span>
                </a>
            </div>
            <div class="tree-branch-item">
                <a href="{{ route('agent.pigmi.history') }}"
                   class="tree-link-node {{ request()->routeIs('agent.pigmi.history', 'agent.pigmi.collections.*') ? 'active' : '' }}">
                    <i class="bi bi-clock-history"></i>
                    <span>Pigmi History</span>
                </a>
            </div>
            <div class="tree-branch-item">
                <a href="{{ route('agent.pigmi.deposits.index') }}"
                   class="tree-link-node {{ request()->routeIs('agent.pigmi.deposits.index') ? 'active' : '' }}">
                    <i class="bi bi-layers"></i>
                    <span>Deposit Accounts</span>
                </a>
            </div>
            <div class="tree-branch-item">
                <a href="{{ route('agent.pigmi.deposits.collect') }}"
                   class="tree-link-node {{ request()->routeIs('agent.pigmi.deposits.collect', 'agent.pigmi.deposits.collect-account') ? 'active' : '' }}">
                    <i class="bi bi-cash-stack"></i>
                    <span>Collect Deposit</span>
                </a>
            </div>
            <div class="tree-branch-item">
                <a href="{{ route('agent.pigmi.deposit-collections.index') }}"
                   class="tree-link-node {{ request()->routeIs('agent.pigmi.deposit-collections.*') ? 'active' : '' }}">
                    <i class="bi bi-journal-check"></i>
                    <span>Deposit History</span>
                </a>
            </div>
        </div>
    </div>
    @endif

    <div class="nav-section-title">Rewards &amp; Growth</div>

    <!-- Commission -->
    @php
        $isAgentCommissionActive = request()->routeIs('admin.commissions.*');
    @endphp
    <div class="tree-diagram-wrap">
        <div class="tree-root-item {{ $isAgentCommissionActive ? 'open active' : '' }}"
             onclick="toggleNavGroup(this)"
             data-tooltip="Commissions">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-percent"></i>
                <span>Commission</span>
            </span>
            <i class="bi bi-chevron-down nav-group-caret"></i>
        </div>
        <div class="tree-main-trunk {{ $isAgentCommissionActive ? 'show' : '' }}">
            <div class="tree-branch-item">
                <a href="{{ route('admin.commissions.overview') }}"
                   class="tree-link-node {{ request()->routeIs('admin.commissions.overview') ? 'active' : '' }}">
                    <i class="bi bi-speedometer2"></i>
                    <span>Overview</span>
                </a>
            </div>
            <div class="tree-branch-item">
                <a href="{{ route('admin.commissions.index') }}"
                   class="tree-link-node {{ request()->routeIs('admin.commissions.index', 'admin.commissions.show', 'admin.commissions.pending', 'admin.commissions.approved', 'admin.commissions.payable', 'admin.commissions.paid', 'admin.commissions.history') ? 'active' : '' }}">
                    <i class="bi bi-cash-coin"></i>
                    <span>All Commissions</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Career & Progression -->
    <div class="tree-diagram-wrap">
        <div class="tree-root-item {{ request()->routeIs('agent.performance*') || request()->routeIs('agent.progress*') || request()->routeIs('agent.promotion-history*') ? 'open active' : '' }}"
             onclick="toggleNavGroup(this)"
             data-tooltip="Career & Promotion">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-award"></i>
                <span>Career &amp; Promotion</span>
            </span>
            <i class="bi bi-chevron-down nav-group-caret"></i>
        </div>
        <div class="tree-main-trunk {{ request()->routeIs('agent.performance*') || request()->routeIs('agent.progress*') || request()->routeIs('agent.promotion-history*') ? 'show' : '' }}">
            <div class="tree-branch-item">
                <a href="{{ route('agent.performance') }}"
                   class="tree-link-node {{ request()->routeIs('agent.performance*') || request()->routeIs('agent.progress*') ? 'active' : '' }}">
                    <i class="bi bi-graph-up-arrow"></i>
                    <span>Performance &amp; Progress</span>
                </a>
            </div>
            <div class="tree-branch-item">
                <a href="{{ route('agent.promotion-history') }}"
                   class="tree-link-node {{ request()->routeIs('agent.promotion-history*') ? 'active' : '' }}">
                    <i class="bi bi-clock-history"></i>
                    <span>Promotion History</span>
                </a>
            </div>
        </div>
    </div>
@endif

<div class="nav-section-title">Account</div>

<!-- Notifications -->
<div class="tree-diagram-wrap">
    <a href="{{ route('agent.notifications') }}"
       class="tree-root-item d-flex align-items-center justify-content-between {{ request()->routeIs('agent.notifications*') ? 'active' : '' }}"
       data-tooltip="Notifications">
        <span class="d-flex align-items-center gap-2">
            <i class="bi bi-bell"></i>
            <span>Notifications</span>
        </span>
        @if(($agentUnreadNotifCount ?? 0) > 0)
            <span class="badge bg-danger rounded-pill font-monospace" style="font-size: 0.68rem; padding: 2px 6px;">{{ ($agentUnreadNotifCount ?? 0) > 99 ? '99+' : $agentUnreadNotifCount }}</span>
        @endif
    </a>
</div>

<!-- Help & Support -->
<div class="tree-diagram-wrap">
    <a href="{{ route('agent.support.index') }}"
       class="tree-root-item d-flex align-items-center justify-content-between {{ request()->routeIs('agent.support.*') ? 'active' : '' }}"
       data-tooltip="Help & Support">
        <span class="d-flex align-items-center gap-2">
            <i class="bi bi-life-preserver"></i>
            <span>Help &amp; Support</span>
        </span>
        @if($agentSupportUnreadCount > 0)
            <span class="badge bg-danger rounded-pill font-monospace" style="font-size: 0.68rem; padding: 2px 6px;">{{ $agentSupportUnreadCount > 99 ? '99+' : $agentSupportUnreadCount }}</span>
        @endif
    </a>
</div>

<!-- Download Agent App -->
<div class="tree-diagram-wrap">
    <a href="{{ route('app.download') }}"
       target="_blank"
       rel="noopener"
       class="tree-root-item"
       data-tooltip="Download Agent App">
        <span class="d-flex align-items-center gap-2">
            <i class="bi bi-phone"></i>
            <span>Download App</span>
        </span>
    </a>
</div>

<!-- Profile -->
<div class="tree-diagram-wrap">
    <a href="{{ route('superadmin.profile') }}"
       class="tree-root-item {{ request()->routeIs('superadmin.profile*') ? 'active' : '' }}"
       data-tooltip="Profile Settings">
        <span class="d-flex align-items-center gap-2">
            <i class="bi bi-person-circle"></i>
            <span>Profile Settings</span>
        </span>
    </a>
</div>
