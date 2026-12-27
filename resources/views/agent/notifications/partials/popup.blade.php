<!-- Modern Agent Notification Popup Component -->
<div class="dropdown position-relative" id="agentNotificationWrapper">
    <button type="button"
            class="topbar-icon-btn position-relative agent-notif-trigger-btn"
            id="agentNotificationBell"
            data-bs-toggle="dropdown"
            data-bs-auto-close="outside"
            aria-expanded="false"
            title="Operational Notifications">
        <i class="bi bi-bell"></i>
        @php
            $unreadCount = $agentUnreadNotifCount ?? 0;
            $initialNotifs = $agentInitialNotifications ?? [];
            $counts = $agentNotifCounts ?? ['total' => 0, 'unread' => 0];
        @endphp
        <span class="agent-notif-pill {{ $unreadCount > 0 ? '' : 'd-none' }}" id="agentTopNotifBadge">
            {{ $unreadCount > 99 ? '99+' : $unreadCount }}
        </span>
        <span class="agent-notif-ping {{ $unreadCount > 0 ? '' : 'd-none' }}" id="agentTopNotifPing"></span>
    </button>

    <!-- Floating Dropdown Popup Container -->
    <div class="dropdown-menu dropdown-menu-end p-0 border-0 agent-notif-popup-card shadow-lg"
         id="agentNotificationPopup"
         aria-labelledby="agentNotificationBell">

        <!-- 1. Header Bar -->
        <div class="agent-notif-header">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <div class="agent-notif-header-icon-box">
                    <i class="bi bi-bell-fill"></i>
                </div>
                <div class="min-w-0">
                    <div class="d-flex align-items-center gap-2">
                        <span class="agent-notif-header-title">Notifications</span>
                        <span class="agent-notif-unread-chip {{ $unreadCount > 0 ? '' : 'all-read' }}" id="agentNotifHeaderPill">
                            {{ $unreadCount > 0 ? ($unreadCount . ' Unread') : 'All Caught Up' }}
                        </span>
                    </div>
                    <div class="agent-notif-header-sub">Operational & Performance Updates</div>
                </div>
            </div>

            <!-- Header Quick Actions -->
            <div class="d-flex align-items-center gap-1 flex-shrink-0">
                <button type="button"
                        class="agent-notif-action-btn"
                        id="agentNotifRefreshBtn"
                        onclick="refreshAgentNotifications(event)"
                        title="Refresh notifications">
                    <i class="bi bi-arrow-clockwise"></i>
                </button>
                <button type="button"
                        class="agent-notif-action-btn"
                        id="agentNotifMarkAllBtn"
                        onclick="markAllAgentNotificationsAsRead(event)"
                        title="Mark all as read">
                    <i class="bi bi-check2-all text-success"></i>
                </button>
            </div>
        </div>

        <!-- 2. Category Filter Chips -->
        <div class="agent-notif-tabs-bar">
            <div class="agent-notif-tabs-scroll">
                <button type="button" class="agent-notif-tab-chip active" data-category="all" onclick="filterAgentNotifCategory('all', this)">
                    <span>All</span>
                    <span class="tab-chip-count" id="chipCount-all">{{ $counts['total'] ?? count($initialNotifs) }}</span>
                </button>
                <button type="button" class="agent-notif-tab-chip" data-category="commissions" onclick="filterAgentNotifCategory('commissions', this)">
                    <i class="bi bi-percent text-success"></i>
                    <span>Commissions</span>
                    <span class="tab-chip-count" id="chipCount-commissions">{{ $counts['commissions'] ?? 0 }}</span>
                </button>
                <button type="button" class="agent-notif-tab-chip" data-category="deposits" onclick="filterAgentNotifCategory('deposits', this)">
                    <i class="bi bi-piggy-bank text-info"></i>
                    <span>Deposits</span>
                    <span class="tab-chip-count" id="chipCount-deposits">{{ $counts['deposits'] ?? 0 }}</span>
                </button>
                <button type="button" class="agent-notif-tab-chip" data-category="shares" onclick="filterAgentNotifCategory('shares', this)">
                    <i class="bi bi-pie-chart text-success"></i>
                    <span>Shares</span>
                    <span class="tab-chip-count" id="chipCount-shares">{{ $counts['shares'] ?? 0 }}</span>
                </button>
                <button type="button" class="agent-notif-tab-chip" data-category="career" onclick="filterAgentNotifCategory('career', this)">
                    <i class="bi bi-award text-warning"></i>
                    <span>Career</span>
                    <span class="tab-chip-count" id="chipCount-career">{{ $counts['career'] ?? 0 }}</span>
                </button>
                <button type="button" class="agent-notif-tab-chip" data-category="leads" onclick="filterAgentNotifCategory('leads', this)">
                    <i class="bi bi-telephone-outbound text-primary"></i>
                    <span>Leads</span>
                    <span class="tab-chip-count" id="chipCount-leads">{{ $counts['leads'] ?? 0 }}</span>
                </button>
                <button type="button" class="agent-notif-tab-chip" data-category="notices" onclick="filterAgentNotifCategory('notices', this)">
                    <i class="bi bi-megaphone text-secondary"></i>
                    <span>Notices</span>
                    <span class="tab-chip-count" id="chipCount-notices">{{ $counts['notices'] ?? 0 }}</span>
                </button>
            </div>
        </div>

        <!-- 3. Notifications List Body -->
        <div class="agent-notif-body-wrap" id="agentNotifBodyWrap">
            <!-- Loading Indicator (hidden by default) -->
            <div class="agent-notif-loader d-none" id="agentNotifLoader">
                <div class="spinner-border spinner-border-sm text-success" role="status"></div>
                <span class="small ms-2 text-muted">Syncing alerts...</span>
            </div>

            <!-- List of items -->
            <div class="agent-notif-items-list" id="agentNotifItemsList">
                @forelse($initialNotifs as $notif)
                    <div class="agent-notif-item {{ $notif['is_read'] ? 'read' : 'unread' }}"
                         id="notif-item-{{ $notif['id'] }}"
                         data-id="{{ $notif['id'] }}"
                         data-category="{{ $notif['category'] }}"
                         data-link="{{ $notif['link'] ?? '' }}"
                         onclick="handleAgentNotifItemClick(event, {{ $notif['id'] }}, '{{ $notif['link'] ?? '' }}')">
                        <!-- Left Icon -->
                        <div class="agent-notif-icon-bubble category-{{ $notif['icon_bg'] ?? $notif['category'] }}">
                            <i class="bi {{ $notif['icon'] }}"></i>
                        </div>

                        <!-- Content Column -->
                        <div class="agent-notif-content min-w-0 flex-grow-1">
                            <div class="d-flex align-items-center justify-content-between gap-1 mb-1">
                                <span class="agent-notif-title text-truncate">{{ $notif['title'] }}</span>
                                <span class="agent-notif-time text-nowrap">
                                    <i class="bi bi-clock me-1"></i>{{ $notif['time_ago'] }}
                                </span>
                            </div>
                            <div class="agent-notif-body text-truncate-2">
                                {{ $notif['body'] }}
                            </div>
                            <div class="d-flex align-items-center justify-content-between gap-2 mt-1">
                                <span class="badge {{ $notif['badge_class'] ?? 'bg-secondary-subtle text-secondary' }} agent-notif-status-badge">
                                    {{ $notif['status'] }}
                                </span>
                                @if(!empty($notif['link']))
                                    <span class="agent-notif-link-hint">
                                        <span>Open</span>
                                        <i class="bi bi-chevron-right"></i>
                                    </span>
                                @endif
                            </div>
                        </div>

                        <!-- Right Unread Indicator & Mark Read Button -->
                        <div class="agent-notif-item-actions ms-2 flex-shrink-0 d-flex flex-column align-items-center justify-content-between">
                            @if(!$notif['is_read'])
                                <span class="agent-notif-unread-dot" title="Unread"></span>
                            @else
                                <span class="agent-notif-dot-placeholder"></span>
                            @endif
                            <button type="button"
                                    class="agent-notif-single-read-btn"
                                    onclick="markSingleAgentNotifRead(event, {{ $notif['id'] }})"
                                    title="Mark as read">
                                <i class="bi bi-check2"></i>
                            </button>
                        </div>
                    </div>
                @empty
                    <div class="agent-notif-empty-state" id="agentNotifEmptyState">
                        <div class="agent-notif-empty-icon">
                            <i class="bi bi-bell-slash"></i>
                        </div>
                        <h6 class="agent-notif-empty-title">All Caught Up!</h6>
                        <p class="agent-notif-empty-sub">No operational alerts or pending items right now.</p>
                    </div>
                @endforelse
            </div>

            <!-- Dynamic Empty State (shown when filter yields no results) -->
            <div class="agent-notif-empty-state d-none" id="agentNotifFilterEmptyState">
                <div class="agent-notif-empty-icon">
                    <i class="bi bi-inbox"></i>
                </div>
                <h6 class="agent-notif-empty-title">No notifications here</h6>
                <p class="agent-notif-empty-sub">There are no items matching this category filter.</p>
            </div>
        </div>

        <!-- 4. Footer Bar -->
        <div class="agent-notif-footer">
            <a href="{{ route('agent.notifications') }}" class="agent-notif-footer-link">
                <span>View Full Notification Center</span>
                <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>
    </div>
</div>

<!-- Modern Toast Notification for New / Pending Operational Alerts -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index: 1090;">
    <div id="agentOperationalToast" class="toast align-items-center border-0 shadow-lg agent-modern-toast" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex align-items-center p-2">
            <div class="agent-toast-icon-box me-2">
                <i class="bi bi-bell-fill"></i>
            </div>
            <div class="toast-body p-0 flex-grow-1 min-w-0 pe-2">
                <div class="fw-semibold text-truncate" id="agentToastTitle">New Operational Alert</div>
                <div class="small text-muted text-truncate" id="agentToastMessage">You have actionable updates waiting.</div>
            </div>
            <button type="button" class="btn btn-sm btn-primary py-1 px-2 me-2 text-nowrap rounded-2" onclick="openAgentNotificationPopup(event)" style="font-size: 0.75rem;">
                View
            </button>
            <button type="button" class="btn-close btn-close-sm" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>

<!-- Embedded Modern Scoped Styles -->
<style>
/* ── Modern Notification Bell Button & Ping ────────────────────────────── */
.agent-notif-trigger-btn {
    position: relative;
    outline: none !important;
}

.agent-notif-pill {
    position: absolute;
    top: -3px;
    right: -4px;
    padding: 2px 5px;
    font-size: 0.65rem;
    font-weight: 700;
    line-height: 1;
    color: #FFFFFF;
    background: #DC2626;
    border: 2px solid var(--card-bg, #FFFFFF);
    border-radius: 9999px;
    font-family: monospace;
    z-index: 2;
    transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.2s ease;
}

.agent-notif-ping {
    position: absolute;
    top: -2px;
    right: -3px;
    width: 14px;
    height: 14px;
    border-radius: 50%;
    background-color: rgba(220, 38, 38, 0.6);
    animation: notif-ping-pulse 1.8s cubic-bezier(0, 0, 0.2, 1) infinite;
    pointer-events: none;
    z-index: 1;
}

@keyframes notif-ping-pulse {
    0% { transform: scale(0.8); opacity: 0.8; }
    70%, 100% { transform: scale(2.2); opacity: 0; }
}

/* ── Modern Popup Card ─────────────────────────────────────────────────── */
.agent-notif-popup-card {
    width: 410px !important;
    max-width: calc(100vw - 20px) !important;
    background: var(--card-bg, #FFFFFF);
    border: 1px solid var(--border-color, #E2E8E4) !important;
    border-radius: 16px !important;
    overflow: hidden;
    margin-top: 8px !important;
    box-shadow: 0 20px 40px -12px rgba(15, 23, 42, 0.16), 0 0 0 1px rgba(15, 23, 42, 0.05) !important;
    animation: agentNotifSlideIn 0.22s cubic-bezier(0.16, 1, 0.3, 1);
    z-index: 1070;
}

@keyframes agentNotifSlideIn {
    from {
        opacity: 0;
        transform: translateY(-8px) scale(0.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

/* ── Header ───────────────────────────────────────────────────────────── */
.agent-notif-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 14px 16px;
    background: var(--card-bg, #FFFFFF);
    border-bottom: 1px solid var(--border-color, #E2E8E4);
}

.agent-notif-header-icon-box {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    background: var(--color-primary-light, #ECFDF5);
    color: var(--color-primary, #14532D);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.95rem;
    flex-shrink: 0;
}

.agent-notif-header-title {
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--text-heading, #0F172A);
    letter-spacing: -0.01em;
}

.agent-notif-header-sub {
    font-size: 0.72rem;
    color: var(--text-muted, #64748B);
}

.agent-notif-unread-chip {
    font-size: 0.68rem;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 9999px;
    background: var(--color-primary-light, #ECFDF5);
    color: var(--color-primary, #14532D);
    border: 1px solid var(--color-primary-border, #A7F3D0);
    font-family: monospace;
    white-space: nowrap;
}

.agent-notif-unread-chip.all-read {
    background: var(--surface-subtle, #F1F5F3);
    color: var(--text-secondary, #475569);
    border-color: var(--border-color, #E2E8E4);
}

.agent-notif-action-btn {
    width: 28px;
    height: 28px;
    border-radius: 8px;
    border: 1px solid var(--border-color, #E2E8E4);
    background: var(--card-bg, #FFFFFF);
    color: var(--text-secondary, #475569);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.82rem;
    cursor: pointer;
    transition: all 0.15s ease;
}

.agent-notif-action-btn:hover {
    background: var(--surface-subtle, #F1F5F3);
    color: var(--text-heading, #0F172A);
    border-color: var(--border-strong, #CBD5D0);
}

.agent-notif-action-btn.spinning i {
    animation: notifSpin 0.7s linear infinite;
}

@keyframes notifSpin {
    100% { transform: rotate(360deg); }
}

/* ── Category Tabs Bar ─────────────────────────────────────────────────── */
.agent-notif-tabs-bar {
    padding: 8px 12px;
    background: var(--surface-subtle, #F8FAF9);
    border-bottom: 1px solid var(--border-color, #E2E8E4);
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.agent-notif-tabs-scroll {
    display: flex;
    gap: 6px;
    min-width: max-content;
}

.agent-notif-tab-chip {
    border: 1px solid var(--border-color, #E2E8E4);
    background: var(--card-bg, #FFFFFF);
    color: var(--text-secondary, #475569);
    font-size: 0.74rem;
    font-weight: 500;
    padding: 4px 9px;
    border-radius: 9999px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    cursor: pointer;
    transition: all 0.15s ease;
    white-space: nowrap;
}

.agent-notif-tab-chip:hover {
    background: var(--surface-subtle, #F1F5F3);
    color: var(--text-heading, #0F172A);
}

.agent-notif-tab-chip.active {
    background: var(--text-heading, #0F172A);
    color: #FFFFFF;
    border-color: var(--text-heading, #0F172A);
}

.agent-notif-tab-chip.active i {
    color: #FFFFFF !important;
}

.tab-chip-count {
    font-size: 0.65rem;
    padding: 1px 4px;
    border-radius: 9999px;
    background: rgba(15, 23, 42, 0.08);
    font-family: monospace;
}

.agent-notif-tab-chip.active .tab-chip-count {
    background: rgba(255, 255, 255, 0.25);
    color: #FFFFFF;
}

/* ── Notification Items Body ───────────────────────────────────────────── */
.agent-notif-body-wrap {
    max-height: 380px;
    overflow-y: auto;
    overflow-x: hidden;
    position: relative;
    background: var(--card-bg, #FFFFFF);
}

.agent-notif-body-wrap::-webkit-scrollbar {
    width: 5px;
}
.agent-notif-body-wrap::-webkit-scrollbar-thumb {
    background: var(--border-strong, #CBD5D0);
    border-radius: 10px;
}

.agent-notif-loader {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 12px;
    background: var(--surface-subtle, #F8FAF9);
    border-bottom: 1px solid var(--border-color, #E2E8E4);
}

.agent-notif-items-list {
    display: flex;
    flex-direction: column;
}

.agent-notif-item {
    display: flex;
    align-items: flex-start;
    padding: 12px 16px;
    border-bottom: 1px solid var(--border-color, #E2E8E4);
    cursor: pointer;
    transition: all 0.15s ease;
    position: relative;
    text-decoration: none;
    color: inherit;
}

.agent-notif-item:last-child {
    border-bottom: none;
}

.agent-notif-item:hover {
    background: var(--surface-subtle, #F8FAF9);
}

.agent-notif-item.unread {
    background: rgba(20, 83, 45, 0.035);
}

html.dark .agent-notif-item.unread {
    background: rgba(16, 185, 129, 0.07);
}

/* Category Avatar Bubbles */
.agent-notif-icon-bubble {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.95rem;
    flex-shrink: 0;
    margin-right: 12px;
}

.agent-notif-icon-bubble.category-commissions {
    background: #ECFDF5;
    color: #059669;
    border: 1px solid #A7F3D0;
}

.agent-notif-icon-bubble.category-deposits {
    background: #F0F9FF;
    color: #0284C7;
    border: 1px solid #BAE6FD;
}

.agent-notif-icon-bubble.category-career {
    background: #FFFBEB;
    color: #D97706;
    border: 1px solid #FDE68A;
}

.agent-notif-icon-bubble.category-leads {
    background: #FAF5FF;
    color: #7C3AED;
    border: 1px solid #E9D5FF;
}

.agent-notif-icon-bubble.category-notices {
    background: #F1F5F9;
    color: #475569;
    border: 1px solid #CBD5E1;
}

html.dark .agent-notif-icon-bubble.category-commissions {
    background: rgba(5, 150, 105, 0.2);
    color: #34D399;
    border-color: rgba(52, 211, 153, 0.3);
}

html.dark .agent-notif-icon-bubble.category-deposits {
    background: rgba(2, 132, 199, 0.2);
    color: #38BDF8;
    border-color: rgba(56, 189, 248, 0.3);
}

html.dark .agent-notif-icon-bubble.category-career {
    background: rgba(217, 119, 6, 0.2);
    color: #FBBF24;
    border-color: rgba(251, 191, 36, 0.3);
}

html.dark .agent-notif-icon-bubble.category-leads {
    background: rgba(124, 58, 237, 0.2);
    color: #C084FC;
    border-color: rgba(192, 132, 252, 0.3);
}

html.dark .agent-notif-icon-bubble.category-notices {
    background: rgba(71, 85, 105, 0.25);
    color: #94A3B8;
    border-color: rgba(148, 163, 184, 0.3);
}

.agent-notif-title {
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--text-heading, #0F172A);
}

.agent-notif-time {
    font-size: 0.68rem;
    color: var(--text-muted, #64748B);
    display: inline-flex;
    align-items: center;
}

.agent-notif-body {
    font-size: 0.74rem;
    color: var(--text-secondary, #475569);
    line-height: 1.35;
    margin-bottom: 2px;
}

.text-truncate-2 {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.agent-notif-status-badge {
    font-size: 0.62rem;
    font-weight: 600;
    padding: 2px 6px;
    border-radius: 4px;
    letter-spacing: 0.02em;
}

.agent-notif-link-hint {
    font-size: 0.68rem;
    color: var(--color-primary, #14532D);
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 2px;
}

/* Item Action Elements */
.agent-notif-unread-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #DC2626;
    display: inline-block;
    box-shadow: 0 0 0 2px rgba(220, 38, 38, 0.2);
}

.agent-notif-dot-placeholder {
    width: 8px;
    height: 8px;
    display: inline-block;
}

.agent-notif-single-read-btn {
    width: 20px;
    height: 20px;
    border-radius: 6px;
    border: none;
    background: transparent;
    color: var(--text-muted, #64748B);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.85rem;
    opacity: 0;
    transition: all 0.15s ease;
    cursor: pointer;
    margin-top: 14px;
}

.agent-notif-item:hover .agent-notif-single-read-btn {
    opacity: 1;
}

.agent-notif-single-read-btn:hover {
    background: var(--surface-subtle, #F1F5F3);
    color: #059669;
}

/* Empty State */
.agent-notif-empty-state {
    padding: 36px 20px;
    text-align: center;
}

.agent-notif-empty-icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: var(--surface-subtle, #F1F5F3);
    color: var(--text-muted, #64748B);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.3rem;
    margin-bottom: 10px;
}

.agent-notif-empty-title {
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--text-heading, #0F172A);
    margin-bottom: 4px;
}

.agent-notif-empty-sub {
    font-size: 0.75rem;
    color: var(--text-muted, #64748B);
    margin: 0;
}

/* ── Footer ───────────────────────────────────────────────────────────── */
.agent-notif-footer {
    padding: 10px 16px;
    background: var(--surface-subtle, #F8FAF9);
    border-top: 1px solid var(--border-color, #E2E8E4);
    text-align: center;
}

.agent-notif-footer-link {
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--color-primary, #14532D);
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: all 0.15s ease;
}

.agent-notif-footer-link:hover {
    color: var(--color-primary-hover, #0F3F22);
    transform: translateX(2px);
}

/* ── Modern Toast Styling ─────────────────────────────────────────────── */
.agent-modern-toast {
    background: var(--card-bg, #FFFFFF) !important;
    border: 1px solid var(--border-color, #E2E8E4) !important;
    border-radius: 12px !important;
    max-width: 350px;
    box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.15) !important;
}

.agent-toast-icon-box {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: var(--color-primary-light, #ECFDF5);
    color: var(--color-primary, #14532D);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.9rem;
    flex-shrink: 0;
}

/* ── Mobile Responsive Overlay Tweaks (< 576px) ────────────────────────── */
@media (max-width: 575.98px) {
    .agent-notif-popup-card {
        width: calc(100vw - 16px) !important;
        position: fixed !important;
        left: 8px !important;
        right: 8px !important;
        top: 60px !important;
        margin-top: 0 !important;
        max-height: calc(100vh - 120px) !important;
    }

    .agent-notif-body-wrap {
        max-height: calc(100vh - 270px) !important;
    }
}
</style>

<!-- Embedded Client Scripts for Instant Interactivity -->
<script>
window.agentNotifCurrentCategory = 'all';

/**
 * Filter items by category tab.
 */
function filterAgentNotifCategory(category, buttonEl) {
    window.agentNotifCurrentCategory = category;

    // Update active tab chip
    const tabs = document.querySelectorAll('.agent-notif-tab-chip');
    tabs.forEach(tab => tab.classList.remove('active'));
    if (buttonEl) buttonEl.classList.add('active');

    const items = document.querySelectorAll('.agent-notif-item');
    let visibleCount = 0;

    items.forEach(item => {
        const itemCat = item.getAttribute('data-category');
        if (category === 'all' || itemCat === category) {
            item.classList.remove('d-none');
            visibleCount++;
        } else {
            item.classList.add('d-none');
        }
    });

    const emptyFilter = document.getElementById('agentNotifFilterEmptyState');
    const emptyMain = document.getElementById('agentNotifEmptyState');

    if (visibleCount === 0) {
        if (emptyFilter) emptyFilter.classList.remove('d-none');
        if (emptyMain) emptyMain.classList.add('d-none');
    } else {
        if (emptyFilter) emptyFilter.classList.add('d-none');
    }
}

/**
 * Programmatically open or toggle the notifications popup.
 */
function openAgentNotificationPopup(event) {
    if (event) {
        event.preventDefault();
        event.stopPropagation();
    }
    const bellBtn = document.getElementById('agentNotificationBell');
    if (!bellBtn) return;

    if (window.bootstrap && bootstrap.Dropdown) {
        const dropdown = bootstrap.Dropdown.getOrCreateInstance(bellBtn);
        dropdown.show();
    } else {
        bellBtn.click();
    }
}

/**
 * Handle clicking on a notification row.
 */
function handleAgentNotifItemClick(event, notifId, linkUrl) {
    // If user clicked the single mark read button, let its handler handle it
    if (event.target.closest('.agent-notif-single-read-btn')) {
        return;
    }

    // Mark as read in background
    markSingleAgentNotifRead(event, notifId, false);

    // If destination URL exists, navigate there
    if (linkUrl && linkUrl.trim() !== '') {
        window.location.href = linkUrl;
    }
}

/**
 * Mark a single notification as read.
 */
function markSingleAgentNotifRead(event, notifId, reloadUI = true) {
    if (event) {
        event.stopPropagation();
    }

    const itemEl = document.getElementById(`notif-item-${notifId}`);
    if (itemEl) {
        itemEl.classList.remove('unread');
        itemEl.classList.add('read');
        const dot = itemEl.querySelector('.agent-notif-unread-dot');
        if (dot) {
            dot.outerHTML = '<span class="agent-notif-dot-placeholder"></span>';
        }
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    fetch(`/agent/notifications/${notifId}/mark-read`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            updateAgentNotifBadges(data.unread_count);
        }
    })
    .catch(() => {});
}

/**
 * Mark all notifications as read.
 */
function markAllAgentNotificationsAsRead(event) {
    if (event) event.stopPropagation();

    const markAllBtn = document.getElementById('agentNotifMarkAllBtn');
    if (markAllBtn) markAllBtn.classList.add('spinning');

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    fetch('{{ route("agent.notifications.mark-all-read") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            // Update all visual items to read
            document.querySelectorAll('.agent-notif-item').forEach(item => {
                item.classList.remove('unread');
                item.classList.add('read');
                const dot = item.querySelector('.agent-notif-unread-dot');
                if (dot) dot.outerHTML = '<span class="agent-notif-dot-placeholder"></span>';
            });
            updateAgentNotifBadges(0);
        }
    })
    .catch(() => {})
    .finally(() => {
        if (markAllBtn) markAllBtn.classList.remove('spinning');
    });
}

/**
 * Refresh notifications via AJAX feed.
 */
function refreshAgentNotifications(event) {
    if (event) event.stopPropagation();

    const refreshBtn = document.getElementById('agentNotifRefreshBtn');
    const loader = document.getElementById('agentNotifLoader');

    if (refreshBtn) refreshBtn.classList.add('spinning');
    if (loader) loader.classList.remove('d-none');

    fetch('{{ route("agent.notifications.feed") }}?category=all&limit=25', {
        headers: {
            'Accept': 'application/json'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            updateAgentNotifBadges(data.unread_count);
            updateAgentCategoryCounts(data.counts);
            renderAgentNotifItems(data.notifications);
        }
    })
    .catch(() => {})
    .finally(() => {
        if (refreshBtn) refreshBtn.classList.remove('spinning');
        if (loader) loader.classList.add('d-none');
    });
}

/**
 * Update unread count badges across navbar & popup header.
 */
function updateAgentNotifBadges(count) {
    const topBadge = document.getElementById('agentTopNotifBadge');
    const topPing = document.getElementById('agentTopNotifPing');
    const headerPill = document.getElementById('agentNotifHeaderPill');
    const dashBadge = document.getElementById('dashboardNotifBadge');

    if (count > 0) {
        const text = count > 99 ? '99+' : count;
        if (topBadge) {
            topBadge.textContent = text;
            topBadge.classList.remove('d-none');
        }
        if (topPing) topPing.classList.remove('d-none');
        if (dashBadge) {
            dashBadge.textContent = text;
            dashBadge.classList.remove('d-none');
        }
        if (headerPill) {
            headerPill.textContent = `${count} Unread`;
            headerPill.classList.remove('all-read');
        }
    } else {
        if (topBadge) topBadge.classList.add('d-none');
        if (topPing) topPing.classList.add('d-none');
        if (dashBadge) dashBadge.classList.add('d-none');
        if (headerPill) {
            headerPill.textContent = 'All Caught Up';
            headerPill.classList.add('all-read');
        }
    }
}

/**
 * Update counts in category tabs.
 */
function updateAgentCategoryCounts(counts) {
    if (!counts) return;
    Object.keys(counts).forEach(cat => {
        const chipCount = document.getElementById(`chipCount-${cat}`);
        if (chipCount) {
            chipCount.textContent = counts[cat];
        }
    });
}

/**
 * Render dynamic notification items.
 */
function renderAgentNotifItems(items) {
    const list = document.getElementById('agentNotifItemsList');
    if (!list) return;

    if (!items || items.length === 0) {
        list.innerHTML = `
            <div class="agent-notif-empty-state" id="agentNotifEmptyState">
                <div class="agent-notif-empty-icon">
                    <i class="bi bi-bell-slash"></i>
                </div>
                <h6 class="agent-notif-empty-title">All Caught Up!</h6>
                <p class="agent-notif-empty-sub">No operational alerts or pending items right now.</p>
            </div>
        `;
        return;
    }

    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    let html = '';
    items.forEach(notif => {
        const unreadClass = notif.is_read ? 'read' : 'unread';
        const rightDot = notif.is_read
            ? '<span class="agent-notif-dot-placeholder"></span>'
            : '<span class="agent-notif-unread-dot" title="Unread"></span>';
        const linkHint = notif.link
            ? `<span class="agent-notif-link-hint"><span>Open</span><i class="bi bi-chevron-right"></i></span>`
            : '';

        html += `
            <div class="agent-notif-item ${unreadClass}"
                 id="notif-item-${notif.id}"
                 data-id="${notif.id}"
                 data-category="${esc(notif.category)}"
                 data-link="${esc(notif.link)}"
                 onclick="handleAgentNotifItemClick(event, ${notif.id}, this.dataset.link)">
                <div class="agent-notif-icon-bubble category-${notif.icon_bg || notif.category}">
                    <i class="bi ${notif.icon}"></i>
                </div>
                <div class="agent-notif-content min-w-0 flex-grow-1">
                    <div class="d-flex align-items-center justify-content-between gap-1 mb-1">
                        <span class="agent-notif-title text-truncate">${esc(notif.title)}</span>
                        <span class="agent-notif-time text-nowrap">
                            <i class="bi bi-clock me-1"></i>${esc(notif.time_ago)}
                        </span>
                    </div>
                    <div class="agent-notif-body text-truncate-2">
                        ${esc(notif.body)}
                    </div>
                    <div class="d-flex align-items-center justify-content-between gap-2 mt-1">
                        <span class="badge ${notif.badge_class || 'bg-secondary-subtle text-secondary'} agent-notif-status-badge">
                            ${esc(notif.status)}
                        </span>
                        ${linkHint}
                    </div>
                </div>
                <div class="agent-notif-item-actions ms-2 flex-shrink-0 d-flex flex-column align-items-center justify-content-between">
                    ${rightDot}
                    <button type="button"
                            class="agent-notif-single-read-btn"
                            onclick="markSingleAgentNotifRead(event, ${notif.id})"
                            title="Mark as read">
                        <i class="bi bi-check2"></i>
                    </button>
                </div>
            </div>
        `;
    });

    list.innerHTML = html;

    // Reapply current category filter
    filterAgentNotifCategory(window.agentNotifCurrentCategory || 'all', document.querySelector(`.agent-notif-tab-chip[data-category="${window.agentNotifCurrentCategory || 'all'}"]`));
}

// Show subtle toast on load if unread items exist (once per session)
document.addEventListener('DOMContentLoaded', function() {
    try {
        const unreadCount = parseInt("{{ $unreadCount }}", 10) || 0;
        if (unreadCount > 0 && !sessionStorage.getItem('agent_notif_toast_shown')) {
            const toastEl = document.getElementById('agentOperationalToast');
            if (toastEl && window.bootstrap && bootstrap.Toast) {
                const msgEl = document.getElementById('agentToastMessage');
                if (msgEl) {
                    msgEl.textContent = `You have ${unreadCount} unread operational alert${unreadCount > 1 ? 's' : ''}.`;
                }
                const toast = new bootstrap.Toast(toastEl, { delay: 6000 });
                toast.show();
                sessionStorage.setItem('agent_notif_toast_shown', '1');
            }
        }
    } catch(e) {}
});
</script>
