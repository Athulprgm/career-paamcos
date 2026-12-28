@extends('superadmin.layouts.app')

@section('page-title', 'Mail Inbox — ' . ($mailboxAddress ?: 'Super Admin'))

@section('content')
<style>
    .gm-workspace {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
    }

    .gm-topbar-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 16px;
        padding: 0.65rem 0.95rem;
        box-shadow: var(--shadow-subtle);
    }

    .gm-topbar-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.65rem 0.9rem;
    }

    .gm-mailbox-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        padding: 0.34rem 0.75rem;
        border-radius: 9999px;
        background: var(--surface-subtle);
        border: 1px solid var(--border-color);
        font-size: 0.8rem;
        font-weight: 600;
        color: var(--text-heading);
        white-space: nowrap;
        max-width: 240px;
    }

    .gm-search-form {
        flex: 1 1 260px;
        max-width: 520px;
        min-width: 0;
    }

    .gm-search-pill {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        background: var(--surface-subtle);
        border: 1px solid var(--border-color);
        border-radius: 9999px;
        padding: 0.25rem 0.5rem 0.25rem 0.85rem;
        min-height: 38px;
        transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
    }

    .gm-search-pill:focus-within {
        background: var(--card-bg);
        border-color: var(--color-accent);
        box-shadow: var(--focus-ring);
    }

    /* Reset Flowbite [type=text] & [type=text]:focus rules inside search pill */
    .gm-search-input,
    .gm-search-input:focus {
        border: 0 !important;
        background: transparent !important;
        outline: none !important;
        box-shadow: none !important;
        padding: 0.15rem 0 !important;
        margin: 0 !important;
        width: 100%;
        min-width: 0;
        font-size: 0.85rem !important;
        line-height: 1.4 !important;
        color: var(--text-heading) !important;
        height: auto !important;
    }

    .gm-search-input::placeholder {
        color: var(--text-muted);
    }

    .gm-filter-group {
        display: inline-flex;
        align-items: center;
        gap: 2px;
        padding: 3px;
        border-radius: 9999px;
        background: var(--surface-subtle);
        border: 1px solid var(--border-color);
    }

    .gm-filter-chip {
        border: none;
        background: transparent;
        color: var(--text-secondary);
        font-size: 0.78rem;
        font-weight: 600;
        padding: 0.28rem 0.72rem;
        border-radius: 9999px;
        line-height: 1.25;
        cursor: pointer;
        transition: background-color 0.14s ease, color 0.14s ease, box-shadow 0.14s ease;
        white-space: nowrap;
    }

    .gm-filter-chip:hover {
        color: var(--text-heading);
        background: rgba(15, 23, 42, 0.05);
    }

    html.dark .gm-filter-chip:hover {
        background: rgba(255, 255, 255, 0.06);
    }

    .gm-filter-chip.active {
        background: var(--color-primary);
        color: #ffffff !important;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.18);
    }

    .gm-shell {
        position: relative;
        display: flex;
        flex: 1;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 18px;
        box-shadow: var(--shadow-card);
        overflow: hidden;
        min-height: 520px;
    }

    @media (min-width: 992px) {
        .gm-shell {
            height: calc(100dvh - 190px);
            min-height: 520px;
        }
    }

    .gm-rail {
        width: 216px;
        flex-shrink: 0;
        border-right: 1px solid var(--border-color);
        background: var(--surface-subtle);
        padding: 0.9rem 0.7rem;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 1rem;
        overflow-y: auto;
    }

    .gm-rail-backdrop {
        display: none;
        position: absolute;
        inset: 0;
        background: rgba(15, 23, 42, 0.42);
        z-index: 25;
    }

    .gm-rail-backdrop.show {
        display: block;
    }

    .gm-compose-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.55rem;
        width: 100%;
        padding: 0.72rem 1rem;
        border-radius: 14px;
        border: none;
        font-weight: 600;
        font-size: 0.88rem;
        background: linear-gradient(135deg, #14532D 0%, #059669 100%);
        color: #ffffff;
        box-shadow: 0 4px 14px -3px rgba(20, 83, 45, 0.42);
        transition: transform 0.14s ease, box-shadow 0.14s ease, filter 0.14s ease;
        cursor: pointer;
    }

    .gm-compose-btn:hover {
        transform: translateY(-1px);
        filter: brightness(1.06);
        box-shadow: 0 8px 18px -4px rgba(20, 83, 45, 0.48);
    }

    .gm-folder-btn {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.5rem 0.8rem;
        border-radius: 9999px;
        border: none;
        background: transparent;
        color: var(--text-body);
        font-size: 0.85rem;
        font-weight: 500;
        text-align: left;
        cursor: pointer;
        transition: background-color 0.12s ease, color 0.12s ease;
    }

    .gm-folder-btn:hover {
        background: rgba(15, 23, 42, 0.06);
    }

    html.dark .gm-folder-btn:hover {
        background: rgba(255, 255, 255, 0.06);
    }

    .gm-folder-btn.active {
        background: var(--color-primary-light);
        color: var(--color-primary);
        font-weight: 700;
    }

    .gm-folder-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 22px;
        padding: 0.15rem 0.48rem;
        border-radius: 9999px;
        font-size: 0.7rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        background: var(--border-color);
        color: var(--text-heading);
    }

    .gm-folder-badge.is-primary {
        background: var(--color-primary);
        color: #ffffff;
    }

    .gm-main-panes {
        flex: 1;
        min-width: 0;
        display: flex;
        position: relative;
        overflow: hidden;
    }

    .gm-list-pane {
        flex: 1;
        min-width: 0;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }

    .gm-shell.has-reader .gm-list-pane {
        flex: 0 0 360px;
        max-width: 360px;
        border-right: 1px solid var(--border-color);
    }

    @media (min-width: 1200px) and (max-width: 1399.98px) {
        .gm-shell.has-reader .gm-list-pane {
            flex: 0 0 300px;
            max-width: 300px;
        }
    }

    .gm-shell.reader-expanded .gm-list-pane {
        display: none;
    }

    .gm-list-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.5rem 0.85rem;
        border-bottom: 1px solid var(--border-color);
        background: var(--card-bg);
        min-height: 48px;
        flex-wrap: wrap;
        flex-shrink: 0;
    }

    .gm-list-scroll {
        flex: 1;
        overflow-y: auto;
        min-height: 0;
    }

    /* Fix Flowbite checkbox override inside mail workspace */
    .gm-workspace .form-check-input {
        width: 1rem;
        height: 1rem;
        border-radius: 4px !important;
        border: 1.5px solid var(--border-strong);
        background-color: var(--card-bg);
        color: var(--color-accent);
        cursor: pointer;
        flex-shrink: 0;
    }

    .gm-workspace .form-check-input:checked {
        background-color: var(--color-accent) !important;
        border-color: var(--color-accent) !important;
    }

    .gm-workspace .form-check-input:focus {
        box-shadow: var(--focus-ring) !important;
        border-color: var(--color-accent) !important;
    }

    .gm-row {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        padding: 0.68rem 0.85rem;
        border-bottom: 1px solid var(--border-color);
        cursor: pointer;
        transition: background-color 0.1s ease, box-shadow 0.1s ease;
        position: relative;
        min-width: 0;
    }

    .gm-row.is-unread {
        background: rgba(5, 150, 105, 0.045);
    }

    html.dark .gm-row.is-unread {
        background: rgba(16, 185, 129, 0.08);
    }

    .gm-row:hover {
        background: var(--surface-subtle);
        box-shadow: inset 3px 0 0 var(--color-accent);
    }

    .gm-row.is-selected {
        background: var(--color-primary-light) !important;
        box-shadow: inset 3px 0 0 var(--color-primary);
    }

    .gm-row-actions {
        display: none;
        align-items: center;
        gap: 0.2rem;
        position: absolute;
        right: 0.65rem;
        top: 50%;
        transform: translateY(-50%);
        padding: 0.15rem 0.25rem;
        border-radius: 9999px;
        background: var(--surface-subtle);
        box-shadow: -14px 0 14px var(--surface-subtle);
        z-index: 2;
    }

    .gm-row.is-selected .gm-row-actions {
        background: var(--color-primary-light);
        box-shadow: -14px 0 14px var(--color-primary-light);
    }

    @media (hover: hover) {
        .gm-row:hover .gm-row-actions {
            display: inline-flex;
        }
    }

    .gm-icon-btn {
        width: 32px;
        height: 32px;
        border-radius: 9999px;
        border: none;
        background: transparent;
        color: var(--text-muted);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        transition: background-color 0.12s ease, color 0.12s ease;
    }

    .gm-icon-btn:hover:not(:disabled) {
        background: rgba(100, 116, 139, 0.16);
        color: var(--text-heading);
    }

    .gm-icon-btn:disabled {
        opacity: 0.35;
        cursor: not-allowed;
        pointer-events: none;
    }

    .gm-star-btn {
        border: none;
        background: transparent;
        padding: 0.15rem;
        color: var(--text-muted);
        font-size: 0.95rem;
        line-height: 1;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .gm-star-btn.starred {
        color: #f59e0b;
    }

    .gm-star-btn.starred .mc-svg-icon {
        fill: currentColor;
    }

    @keyframes gm-spin {
        from { transform: rotate(0deg); }
        to { transform: rotate(360deg); }
    }

    .spin {
        animation: gm-spin 0.8s linear infinite;
    }

    .gm-avatar {
        width: 34px;
        height: 34px;
        border-radius: 9999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 0.78rem;
        color: #ffffff;
        flex-shrink: 0;
        letter-spacing: 0.02em;
    }

    .gm-reader-pane {
        flex: 1;
        min-width: 0;
        display: none;
        flex-direction: column;
        background: var(--card-bg);
        overflow: hidden;
    }

    .gm-shell.has-reader .gm-reader-pane {
        display: flex;
    }

    .gm-reader-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.5rem 1rem;
        border-bottom: 1px solid var(--border-color);
        min-height: 48px;
        flex-wrap: wrap;
        flex-shrink: 0;
    }

    .gm-reader-scroll {
        flex: 1;
        overflow-y: auto;
        padding: 1.25rem 1.4rem;
        min-height: 0;
    }

    .gm-email-frame {
        display: block;
        width: 100%;
        min-height: 360px;
        border: 1px solid var(--border-color);
        border-radius: 12px;
        background: #ffffff;
    }

    .gm-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.28rem 0.65rem;
        border-radius: 9999px;
        font-size: 0.76rem;
        font-weight: 500;
        background: var(--surface-subtle);
        color: var(--text-heading);
        border: 1px solid var(--border-color);
    }

    .gm-compose-dock {
        position: fixed;
        right: 1.25rem;
        bottom: 0;
        width: 580px;
        max-width: calc(100vw - 2.5rem);
        max-height: calc(100dvh - 20px);
        background: var(--card-bg);
        border: 1px solid var(--border-strong);
        border-bottom: none;
        border-radius: 14px 14px 0 0;
        box-shadow: 0 18px 42px rgba(15, 23, 42, 0.28);
        z-index: 1080;
        display: none;
        flex-direction: column;
        overflow: hidden;
    }

    .gm-compose-dock.open {
        display: flex;
    }

    .gm-compose-dock.maximized {
        right: 50%;
        bottom: 50%;
        transform: translate(50%, 50%);
        width: min(860px, calc(100vw - 2rem));
        height: min(84vh, 720px);
        max-height: calc(100dvh - 2rem);
        border-bottom: 1px solid var(--border-strong);
        border-radius: 16px;
    }

    .gm-compose-dock.minimized .gm-compose-body,
    .gm-compose-dock.minimized .gm-compose-footer {
        display: none;
    }

    .gm-compose-header {
        background: #14532D;
        color: #ffffff;
        padding: 0.6rem 0.9rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        cursor: pointer;
        flex-shrink: 0;
    }

    .gm-compose-win-btn {
        width: 28px;
        height: 28px;
        border-radius: 6px;
        border: none;
        background: transparent;
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: background-color 0.12s ease;
    }

    .gm-compose-win-btn:hover {
        background: rgba(255, 255, 255, 0.16);
    }

    .gm-compose-row {
        padding: 0.42rem 0.9rem;
        border-bottom: 1px solid var(--border-color);
        display: flex;
        align-items: center;
        gap: 0.5rem;
        position: relative;
        flex-shrink: 0;
    }

    .gm-compose-input,
    .gm-compose-input:focus {
        border: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        outline: none !important;
        padding: 0.2rem 0 !important;
        margin: 0 !important;
        height: auto !important;
        min-height: 0 !important;
        width: 100%;
        min-width: 0;
        font-size: 0.86rem !important;
        line-height: 1.4 !important;
        color: var(--text-heading) !important;
    }

    .gm-compose-input::placeholder {
        color: var(--text-muted);
    }

    .gm-editor-area {
        min-height: 190px;
        max-height: 320px;
        overflow-y: auto;
        padding: 0.75rem 0.9rem;
        outline: none;
        font-size: 0.9rem;
        line-height: 1.55;
        color: var(--text-heading);
        flex: 1;
    }

    .gm-editor-area:empty::before {
        content: attr(data-placeholder);
        color: var(--text-muted);
        pointer-events: none;
    }

    .gm-compose-dock.maximized .gm-editor-area {
        max-height: none;
    }

    .gm-contact-suggestions {
        position: absolute;
        left: 0;
        right: 0;
        top: 100%;
        background: var(--card-bg);
        border: 1px solid var(--border-strong);
        border-radius: 10px;
        box-shadow: var(--shadow-dropdown);
        z-index: 1090;
        max-height: 210px;
        overflow-y: auto;
    }

    .gm-suggestion-item {
        width: 100%;
        border: none;
        background: transparent;
        color: var(--text-heading);
        padding: 0.45rem 0.85rem;
        font-size: 0.82rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        text-align: left;
        cursor: pointer;
    }

    .gm-suggestion-item:hover {
        background: var(--surface-subtle);
    }

    .gm-toast {
        position: fixed;
        left: 1.5rem;
        bottom: 1.25rem;
        z-index: 1100;
        background: #0F172A;
        color: #F8FAFC;
        padding: 0.65rem 1rem;
        border-radius: 10px;
        font-size: 0.84rem;
        font-weight: 500;
        box-shadow: 0 10px 25px rgba(15, 23, 42, 0.25);
        display: none;
        align-items: center;
        gap: 0.6rem;
    }

    .gm-toast.show {
        display: inline-flex;
    }

    @media (max-width: 1199.98px) {
        .gm-shell.has-reader .gm-list-pane {
            display: none;
        }
    }

    @media (max-width: 991.98px) {
        .gm-shell {
            min-height: 480px;
            height: calc(100dvh - 210px);
        }
        .gm-rail {
            display: none;
        }
        .gm-rail.mobile-open {
            display: flex;
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 240px;
            z-index: 30;
            box-shadow: 8px 0 24px rgba(15, 23, 42, 0.24);
        }
    }

    @media (max-width: 639.98px) {
        .gm-compose-dock {
            left: 0.75rem;
            right: 0.75rem;
            width: auto;
            max-width: none;
            max-height: calc(100dvh - 16px);
        }
        .gm-compose-dock.maximized {
            left: 0.5rem;
            right: 0.5rem;
            top: 0.5rem;
            bottom: 0.5rem;
            transform: none;
            width: auto;
            height: auto;
            max-height: none;
        }
    }
</style>

<div class="gm-workspace" id="gmMailApp"
     data-folder="{{ $currentFolder }}"
     data-filter="{{ $currentFilter }}"
     data-search="{{ $search }}"
     data-page="{{ $listing['page'] }}"
     data-mailbox="{{ $mailboxAddress }}"
     data-from-name="{{ $fromName }}">

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-4 border-0 shadow-sm mb-0 py-2.5 px-3" role="alert">
            <i class="bi bi-check2-circle me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show rounded-4 border-0 shadow-sm mb-0 py-2.5 px-3" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ $errors->first() }}
            <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if($connectionError)
        <div class="alert alert-warning d-flex align-items-center justify-content-between gap-3 rounded-4 border mb-0 py-2.5 px-3">
            <div class="small">
                <i class="bi bi-wifi-off me-2"></i>
                <strong>Mailbox Connection Notice:</strong> {{ $connectionError }}
            </div>
            <button type="button" class="btn btn-sm btn-outline-dark rounded-pill" onclick="gmApp.refreshCurrentFolder()">
                <i class="bi bi-arrow-clockwise me-1"></i> Retry
            </button>
        </div>
    @endif

    <!-- Top Gmail Search & Controls Bar -->
    <div class="gm-topbar-card">
        <div class="gm-topbar-row">
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <button type="button" class="gm-icon-btn d-lg-none" onclick="gmApp.toggleMobileRail()" title="Folders" aria-label="Toggle folders">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <button type="button" class="btn btn-sm btn-success rounded-pill d-lg-none fw-semibold px-3" onclick="gmApp.openCompose()">
                    <i class="bi bi-pencil-square me-1"></i> Compose
                </button>
                <div class="gm-mailbox-pill d-none d-sm-inline-flex" title="{{ $mailboxAddress ?: 'Not configured' }}">
                    <span class="rounded-circle d-inline-block flex-shrink-0" style="width: 8px; height: 8px; background: {{ $connectionError ? '#dc2626' : '#10b981' }};"></span>
                    <span class="text-truncate">{{ $mailboxAddress ?: 'Not configured' }}</span>
                </div>
            </div>

            <!-- Search Bar -->
            <form id="gmSearchForm" class="gm-search-form" onsubmit="gmApp.handleSearch(event)">
                <div class="gm-search-pill">
                    <i class="bi bi-search text-muted flex-shrink-0"></i>
                    <input type="text" id="gmSearchInput" class="gm-search-input" value="{{ $search }}"
                           placeholder="Search mail (sender, subject, keyword)..." autocomplete="off">
                    <button type="button" id="gmSearchClearBtn" class="gm-icon-btn {{ $search === '' ? 'd-none' : '' }}" style="width:24px;height:24px;" onclick="gmApp.clearSearch()" title="Clear search">
                        <i class="bi bi-x-lg" style="font-size:0.75rem;"></i>
                    </button>
                </div>
            </form>

            <!-- Filter & Pagination -->
            <div class="d-flex align-items-center gap-2 flex-wrap flex-shrink-0 ms-auto">
                <div class="gm-filter-group" role="group" aria-label="Quick filters">
                    @foreach(['all' => 'All', 'unread' => 'Unread', 'starred' => 'Starred'] as $fKey => $fLabel)
                        <button type="button"
                                class="gm-filter-chip {{ $currentFilter === $fKey ? 'active' : '' }}"
                                data-filter="{{ $fKey }}"
                                onclick="gmApp.setFilter('{{ $fKey }}')">
                            {{ $fLabel }}
                        </button>
                    @endforeach
                </div>

                <span class="small text-muted font-monospace ms-1" id="gmPaginationLabel">
                    @if($listing['total'] > 0)
                        {{ (($listing['page'] - 1) * $listing['per_page']) + 1 }}–{{ min($listing['total'], $listing['page'] * $listing['per_page']) }} of {{ $listing['total'] }}
                    @else
                        0 of 0
                    @endif
                </span>
                <div class="d-inline-flex align-items-center gap-1">
                    <button type="button" class="gm-icon-btn" id="gmPrevPageBtn" onclick="gmApp.changePage(-1)" title="Newer" {{ $listing['page'] <= 1 ? 'disabled' : '' }}>
                        <i class="bi bi-chevron-left"></i>
                    </button>
                    <button type="button" class="gm-icon-btn" id="gmNextPageBtn" onclick="gmApp.changePage(1)" title="Older" {{ $listing['page'] >= $listing['last_page'] ? 'disabled' : '' }}>
                        <i class="bi bi-chevron-right"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Main 3-Pane Gmail Shell -->
    <div class="gm-shell {{ $selectedMessage ? 'has-reader' : '' }}" id="gmShell">
        <div class="gm-rail-backdrop" id="gmRailBackdrop" onclick="gmApp.closeMobileRail()"></div>
        <!-- Left Folder Navigation Rail -->
        <aside class="gm-rail" id="gmRail">
            <div>
                <div class="d-flex d-lg-none align-items-center justify-content-between mb-2 pb-2 border-bottom" style="border-color: var(--border-color) !important;">
                    <span class="small fw-bold text-uppercase text-muted" style="letter-spacing: 0.04em;">Folders</span>
                    <button type="button" class="gm-icon-btn" style="width:28px;height:28px;" onclick="gmApp.closeMobileRail()" aria-label="Close folders">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <button type="button" class="gm-compose-btn mb-3" onclick="gmApp.openCompose()">
                    <i class="bi bi-pencil-square"></i>
                    <span>Compose</span>
                </button>

                @php
                    $folderIcons = [
                        'inbox' => 'bi-inbox-fill',
                        'starred' => 'bi-star-fill',
                        'sent' => 'bi-send-fill',
                        'drafts' => 'bi-file-earmark-text',
                        'archive' => 'bi-archive',
                        'spam' => 'bi-exclamation-octagon',
                        'trash' => 'bi-trash3',
                    ];
                @endphp

                <div class="d-flex flex-column gap-1" id="gmFolderList">
                    @foreach($folders as $key => $meta)
                        @php
                            $badgeCount = $key === 'inbox' ? $meta['unseen'] : ($key === 'drafts' || $key === 'spam' || $key === 'starred' ? $meta['messages'] : 0);
                        @endphp
                        <button type="button"
                                class="gm-folder-btn {{ $currentFolder === $key ? 'active' : '' }}"
                                data-folder-btn="{{ $key }}"
                                onclick="gmApp.switchFolder('{{ $key }}')">
                            <span class="d-flex align-items-center gap-2">
                                <i class="bi {{ $folderIcons[$key] ?? 'bi-folder' }}"></i>
                                <span>{{ $meta['label'] }}</span>
                            </span>
                            <span class="gm-folder-badge {{ $key === 'inbox' && $badgeCount > 0 ? 'is-primary' : '' }} {{ $badgeCount > 0 ? '' : 'd-none' }}"
                                  data-folder-badge="{{ $key }}">
                                {{ $badgeCount }}
                            </span>
                        </button>
                    @endforeach
                </div>
            </div>

            <!-- Quota / Account Info -->
            <div class="pt-3 border-top" style="border-color: var(--border-color) !important;">
                <div class="small fw-semibold text-truncate mb-1" style="color: var(--text-heading);" title="{{ $mailboxAddress }}">
                    {{ $mailboxAddress }}
                </div>
                <div id="gmQuotaBox" class="{{ $quota ? '' : 'd-none' }}">
                    @if($quota)
                        <div class="progress mb-1" style="height: 5px;">
                            <div class="progress-bar bg-success" role="progressbar" style="width: {{ $quota['percent'] }}%;"></div>
                        </div>
                        <div class="text-muted" style="font-size: 0.72rem;" id="gmQuotaText">
                            {{ round($quota['used_kb'] / 1024, 2) }} MB of {{ round($quota['limit_kb'] / 1024, 0) }} MB used
                        </div>
                    @endif
                </div>
            </div>
        </aside>

        <!-- Center List + Right Reader -->
        <div class="gm-main-panes">
            <!-- Message List Pane -->
            <section class="gm-list-pane" aria-label="Message list">
                <div class="gm-list-toolbar">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <input type="checkbox" class="form-check-input m-0" id="gmSelectAllCheckbox" onchange="gmApp.toggleSelectAll(this.checked)" title="Select all">

                        <div id="gmDefaultToolbarActions" class="d-flex align-items-center gap-1">
                            <button type="button" class="gm-icon-btn" onclick="gmApp.refreshCurrentFolder()" title="Refresh">
                                <i class="bi bi-arrow-clockwise" id="gmRefreshIcon"></i>
                            </button>
                            <span class="small fw-semibold text-uppercase text-muted ms-1" style="letter-spacing: 0.04em; font-size: 0.72rem;" id="gmFolderTitle">
                                {{ $folders[$currentFolder]['label'] ?? 'Inbox' }}
                            </span>
                        </div>

                        <div id="gmBulkToolbarActions" class="d-none align-items-center gap-1 flex-wrap">
                            <span class="badge bg-dark text-white rounded-pill me-1" id="gmSelectedCountBadge">0 selected</span>
                            <button type="button" class="gm-icon-btn" onclick="gmApp.bulkAction('archive')" title="Archive">
                                <i class="bi bi-archive"></i>
                            </button>
                            <button type="button" class="gm-icon-btn" onclick="gmApp.bulkAction('spam')" title="Report spam">
                                <i class="bi bi-exclamation-octagon"></i>
                            </button>
                            <button type="button" class="gm-icon-btn" onclick="gmApp.bulkAction('trash')" title="Move to Trash" id="gmBulkTrashBtn">
                                <i class="bi bi-trash3"></i>
                            </button>
                            <button type="button" class="gm-icon-btn d-none text-success" onclick="gmApp.bulkAction('restore')" title="Restore to Inbox" id="gmBulkRestoreBtn">
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </button>
                            <button type="button" class="gm-icon-btn d-none text-danger" onclick="gmApp.bulkAction('delete_forever')" title="Delete forever" id="gmBulkDeleteForeverBtn">
                                <i class="bi bi-x-octagon"></i>
                            </button>
                            <button type="button" class="gm-icon-btn" onclick="gmApp.bulkAction('mark_read')" title="Mark as read">
                                <i class="bi bi-envelope-open"></i>
                            </button>
                            <button type="button" class="gm-icon-btn" onclick="gmApp.bulkAction('mark_unread')" title="Mark as unread">
                                <i class="bi bi-envelope"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="gm-list-scroll" id="gmMessageList">
                    {{-- Rendered server-side on initial load, updated smoothly via JS --}}
                </div>
            </section>

            <!-- Reading Pane -->
            <section class="gm-reader-pane" id="gmReaderPane" aria-label="Email reading pane">
                <div class="gm-reader-toolbar">
                    <div class="d-flex align-items-center gap-1">
                        <button type="button" class="gm-icon-btn" onclick="gmApp.closeReader()" title="Back to list">
                            <i class="bi bi-arrow-left"></i>
                        </button>
                        <button type="button" class="gm-icon-btn" onclick="gmApp.singleAction('archive')" title="Archive">
                            <i class="bi bi-archive"></i>
                        </button>
                        <button type="button" class="gm-icon-btn" onclick="gmApp.singleAction('spam')" title="Report spam">
                            <i class="bi bi-exclamation-octagon"></i>
                        </button>
                        <button type="button" class="gm-icon-btn" onclick="gmApp.singleAction('trash')" title="Move to Trash" id="gmReaderTrashBtn">
                            <i class="bi bi-trash3"></i>
                        </button>
                        <button type="button" class="gm-icon-btn d-none text-success" onclick="gmApp.singleAction('restore')" title="Restore to Inbox" id="gmReaderRestoreBtn">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </button>
                        <button type="button" class="gm-icon-btn d-none text-danger" onclick="gmApp.singleAction('delete_forever')" title="Delete forever" id="gmReaderDeleteForeverBtn">
                            <i class="bi bi-x-octagon"></i>
                        </button>
                        <button type="button" class="gm-icon-btn" onclick="gmApp.singleAction('mark_unread')" title="Mark as unread">
                            <i class="bi bi-envelope"></i>
                        </button>
                        <button type="button" class="gm-star-btn ms-1" id="gmReaderStarBtn" onclick="gmApp.toggleReaderStar()" title="Star">
                            <i class="bi bi-star"></i>
                        </button>
                    </div>

                    <div class="d-flex align-items-center gap-1">
                        <button type="button" class="gm-icon-btn d-none d-xl-inline-flex" id="gmExpandReaderBtn" onclick="gmApp.toggleExpandReader()" title="Toggle full-width reader">
                            <i class="bi bi-arrows-angle-expand"></i>
                        </button>
                        <button type="button" class="gm-icon-btn" onclick="gmApp.printCurrentMessage()" title="Print email">
                            <i class="bi bi-printer"></i>
                        </button>
                    </div>
                </div>

                <div class="gm-reader-scroll" id="gmReaderBody">
                    {{-- Populated dynamically via JS --}}
                </div>
            </section>
        </div>
    </div>
</div>

<!-- Floating Gmail Compose Dock -->
<div class="gm-compose-dock" id="gmComposeDock" role="dialog" aria-label="Compose email">
    <div class="gm-compose-header" onclick="gmApp.toggleMinimizeCompose()">
        <span class="fw-semibold small d-flex align-items-center gap-2">
            <i class="bi bi-envelope-plus"></i>
            <span id="gmComposeTitle">New Message</span>
        </span>
        <div class="d-flex align-items-center gap-1" onclick="event.stopPropagation()">
            <button type="button" class="gm-compose-win-btn" onclick="gmApp.toggleMinimizeCompose()" title="Minimize" aria-label="Minimize">
                <i class="bi bi-dash-lg"></i>
            </button>
            <button type="button" class="gm-compose-win-btn" onclick="gmApp.toggleMaximizeCompose()" title="Full screen" aria-label="Full screen">
                <i class="bi bi-arrows-fullscreen"></i>
            </button>
            <button type="button" class="gm-compose-win-btn" onclick="gmApp.closeCompose()" title="Close" aria-label="Close">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    </div>

    <form id="gmComposeForm" class="d-flex flex-column flex-grow-1 overflow-hidden" style="min-height: 0;" onsubmit="gmApp.sendCompose(event)">
        <input type="hidden" id="gmComposeDraftUid" value="">
        <input type="hidden" id="gmComposeInReplyTo" value="">
        <input type="hidden" id="gmComposeReferences" value="">

        <div class="gm-compose-body d-flex flex-column flex-grow-1 overflow-hidden" style="min-height: 0;">
            <!-- From info -->
            <div class="px-3 py-2 border-bottom small text-muted d-flex justify-content-between align-items-center gap-2 flex-shrink-0" style="border-color: var(--border-color) !important;">
                <span class="text-truncate">From: <strong style="color: var(--text-heading);">{{ $fromName }} &lt;{{ $mailboxAddress }}&gt;</strong></span>
                <div class="d-flex gap-2 flex-shrink-0">
                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="gmApp.toggleField('cc')">Cc</button>
                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="gmApp.toggleField('bcc')">Bcc</button>
                </div>
            </div>

            <!-- To -->
            <div class="gm-compose-row">
                <span class="small text-muted flex-shrink-0" style="width: 44px;">To</span>
                <input type="text" id="gmComposeTo" class="gm-compose-input"
                       placeholder="recipient@example.com (comma-separated for multiple)"
                       oninput="gmApp.searchContacts(this.value)" autocomplete="off" required>
                <div class="gm-contact-suggestions d-none" id="gmContactSuggestions"></div>
            </div>

            <!-- Cc -->
            <div class="gm-compose-row d-none" id="gmComposeCcRow">
                <span class="small text-muted flex-shrink-0" style="width: 44px;">Cc</span>
                <input type="text" id="gmComposeCc" class="gm-compose-input" placeholder="cc@example.com">
            </div>

            <!-- Bcc -->
            <div class="gm-compose-row d-none" id="gmComposeBccRow">
                <span class="small text-muted flex-shrink-0" style="width: 44px;">Bcc</span>
                <input type="text" id="gmComposeBcc" class="gm-compose-input" placeholder="bcc@example.com">
            </div>

            <!-- Subject -->
            <div class="gm-compose-row">
                <span class="small text-muted flex-shrink-0" style="width: 54px;">Subject</span>
                <input type="text" id="gmComposeSubject" class="gm-compose-input fw-medium" placeholder="Subject">
            </div>

            <!-- Formatting Toolbar -->
            <div class="px-3 py-1 border-bottom d-flex align-items-center gap-1 flex-wrap flex-shrink-0" style="background: var(--surface-subtle); border-color: var(--border-color) !important;">
                <button type="button" class="gm-icon-btn" style="width:28px;height:28px;" onclick="gmApp.execFormat('bold')" title="Bold"><strong>B</strong></button>
                <button type="button" class="gm-icon-btn" style="width:28px;height:28px;" onclick="gmApp.execFormat('italic')" title="Italic"><em>I</em></button>
                <button type="button" class="gm-icon-btn" style="width:28px;height:28px;" onclick="gmApp.execFormat('underline')" title="Underline"><u>U</u></button>
                <button type="button" class="gm-icon-btn" style="width:28px;height:28px;" onclick="gmApp.execFormat('insertUnorderedList')" title="Bulleted list"><i class="bi bi-list-ul"></i></button>
                <button type="button" class="gm-icon-btn" style="width:28px;height:28px;" onclick="gmApp.execFormat('insertOrderedList')" title="Numbered list"><i class="bi bi-list-ol"></i></button>
                <button type="button" class="gm-icon-btn" style="width:28px;height:28px;" onclick="gmApp.insertLink()" title="Insert link"><i class="bi bi-link-45deg"></i></button>
                <button type="button" class="gm-icon-btn" style="width:28px;height:28px;" onclick="gmApp.execFormat('removeFormat')" title="Clear formatting"><i class="bi bi-eraser"></i></button>
            </div>

            <!-- Rich Text Body -->
            <div id="gmComposeEditor" class="gm-editor-area" contenteditable="true" data-placeholder="Write your message..." aria-label="Email body"></div>

            <!-- Selected Attachments Chips -->
            <div id="gmAttachmentChips" class="px-3 pb-2 d-flex flex-wrap gap-1.5 flex-shrink-0"></div>
        </div>

        <div class="gm-compose-footer px-3 py-2 border-top d-flex align-items-center justify-content-between gap-2 flex-shrink-0" style="background: var(--surface-subtle); border-color: var(--border-color) !important;">
            <div class="d-flex align-items-center gap-2">
                <button type="submit" id="gmSendBtn" class="btn btn-success btn-sm rounded-pill px-3.5 fw-semibold d-inline-flex align-items-center gap-1.5">
                    <i class="bi bi-send-fill"></i>
                    <span>Send</span>
                </button>

                <label class="gm-icon-btn mb-0 cursor-pointer" title="Attach files (max 5 files, 10MB each)">
                    <i class="bi bi-paperclip fs-6"></i>
                    <input type="file" id="gmComposeFiles" class="d-none" multiple onchange="gmApp.handleFilesSelected(this.files)">
                </label>

                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-2.5" onclick="gmApp.saveDraft()" title="Save to Drafts">
                    Save Draft
                </button>
            </div>

            <button type="button" class="gm-icon-btn text-danger" onclick="gmApp.discardCompose()" title="Discard draft">
                <i class="bi bi-trash3"></i>
            </button>
        </div>
    </form>
</div>

<!-- Toast Notification -->
<div class="gm-toast" id="gmToast">
    <i class="bi bi-info-circle text-success"></i>
    <span id="gmToastText"></span>
</div>

@php
    $gmInitialState = [
        'folder' => $currentFolder,
        'filter' => $currentFilter,
        'search' => $search,
        'folders' => $folders,
        'quota' => $quota,
        'listing' => $listing,
        'selectedMessage' => $selectedMessage,
        'routes' => [
            'index' => route('superadmin.mail.index'),
            'send' => route('superadmin.mail.send'),
            'draft' => route('superadmin.mail.draft'),
            'bulkAction' => route('superadmin.mail.bulk-action'),
            'contacts' => route('superadmin.mail.contacts'),
            'base' => url('/superadmin/mail'),
        ],
    ];
@endphp
<script>
window.gmInitialState = @json($gmInitialState, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

(function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const state = {
        folder: window.gmInitialState.folder,
        filter: window.gmInitialState.filter,
        search: window.gmInitialState.search,
        folders: window.gmInitialState.folders,
        quota: window.gmInitialState.quota,
        listing: window.gmInitialState.listing,
        selectedMessage: window.gmInitialState.selectedMessage,
        selectedUids: new Set(),
        composeFiles: [],
        readerMode: 'html',
        showHeaders: false,
        contactTimer: null,
    };

    const avatarPalette = ['#14532D', '#0369A1', '#7C3AED', '#C2410C', '#B91C1C', '#0F766E', '#4338CA', '#9D174D'];

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function sanitizeEmailUrl(rawUrl, isImageSrc = false) {
        let candidate = String(rawUrl ?? '').trim();
        if (!candidate) return null;

        if (isImageSrc && /^data:image\/(?:png|jpeg|jpg|gif|webp);base64,[A-Za-z0-9+/=\s]+$/i.test(candidate)) {
            return candidate;
        }

        let decoded = candidate;
        for (let i = 0; i < 3; i++) {
            let next = decoded
                .replace(/&#x([0-9a-f]+);?/gi, (_, hex) => String.fromCodePoint(parseInt(hex, 16)))
                .replace(/&#([0-9]+);?/g, (_, dec) => String.fromCodePoint(parseInt(dec, 10)))
                .replace(/&colon;/gi, ':')
                .replace(/&tab;/gi, '\t')
                .replace(/&newline;/gi, '\n')
                .replace(/&amp;/gi, '&');
            try {
                next = decodeURIComponent(next);
            } catch (e) {}
            if (next === decoded) break;
            decoded = next;
        }

        const normalized = decoded.replace(/[\x00-\x20\x7F]+/g, '');
        if (!normalized || normalized.startsWith('//') || normalized.startsWith('\\\\')) {
            return null;
        }

        const allowedSchemes = isImageSrc
            ? ['http', 'https']
            : ['http', 'https', 'mailto', 'tel'];

        const colonIdx = normalized.indexOf(':');
        if (colonIdx !== -1) {
            const firstDelim = normalized.search(/[/?#]/);
            if (firstDelim === -1 || colonIdx < firstDelim) {
                const scheme = normalized.slice(0, colonIdx).toLowerCase();
                if (!allowedSchemes.includes(scheme)) {
                    return null;
                }
            }
        }

        if (/[\x00-\x1F\x7F]/.test(candidate)) {
            return null;
        }

        return candidate;
    }

    function sanitizeEmailStyle(rawStyle) {
        const allowedProps = new Set([
            'color', 'background-color', 'font-size', 'font-family', 'font-weight',
            'font-style', 'text-align', 'text-decoration', 'line-height', 'letter-spacing',
            'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
            'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
            'border', 'border-top', 'border-right', 'border-bottom', 'border-left',
            'border-color', 'border-width', 'border-style', 'border-radius',
            'border-collapse', 'border-spacing', 'width', 'max-width', 'min-width',
            'height', 'max-height', 'min-height', 'vertical-align', 'white-space',
            'word-break', 'overflow-wrap', 'display', 'list-style-type',
        ]);
        const allowedDisplays = new Set(['block', 'inline', 'inline-block', 'table', 'table-row', 'table-cell', 'none']);

        const safe = [];
        String(rawStyle ?? '').split(';').forEach(decl => {
            const colonIdx = decl.indexOf(':');
            if (colonIdx === -1) return;
            const prop = decl.slice(0, colonIdx).trim().toLowerCase();
            const val = decl.slice(colonIdx + 1).trim();
            if (!prop || !val || !allowedProps.has(prop)) return;
            const checkVal = val.toLowerCase().replace(/[\x00-\x20\x7F]+/g, '');
            if (/(?:expression|url\(|javascript|vbscript|data:|behavior|@import|-moz-binding|binding|\\|\/\*|\*\/|<|>)/i.test(checkVal)) {
                return;
            }
            if (prop === 'display' && !allowedDisplays.has(val.toLowerCase())) {
                return;
            }
            safe.push(`${prop}: ${val}`);
        });

        return safe.join('; ');
    }

    function sanitizeEmailHtml(rawHtml) {
        if (!rawHtml || String(rawHtml).trim() === '') return '';

        const parser = new DOMParser();
        const doc = parser.parseFromString(String(rawHtml), 'text/html');

        const dropWithChildren = new Set([
            'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed',
            'applet', 'svg', 'math', 'form', 'input', 'button', 'select', 'textarea',
            'option', 'optgroup', 'meta', 'link', 'base', 'title', 'head', 'noscript',
            'template', 'audio', 'video', 'source', 'track', 'canvas', 'portal',
        ]);

        const allowedTags = new Set([
            'a', 'abbr', 'b', 'blockquote', 'br', 'caption', 'center', 'cite', 'code',
            'col', 'colgroup', 'dd', 'del', 'details', 'div', 'dl', 'dt', 'em',
            'figcaption', 'figure', 'font', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
            'hr', 'i', 'img', 'ins', 'kbd', 'li', 'mark', 'ol', 'p', 'pre', 'q',
            's', 'samp', 'small', 'span', 'strike', 'strong', 'sub', 'summary', 'sup',
            'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul',
        ]);

        const globalAttrs = new Set(['title', 'dir', 'lang', 'align', 'valign', 'style']);
        const tagAttrs = {
            a: new Set(['href', 'target', 'rel', 'name']),
            img: new Set(['src', 'alt', 'width', 'height', 'border', 'align']),
            table: new Set(['border', 'cellpadding', 'cellspacing', 'width', 'height', 'align', 'bgcolor', 'summary']),
            thead: new Set(['align', 'valign', 'bgcolor']),
            tbody: new Set(['align', 'valign', 'bgcolor']),
            tfoot: new Set(['align', 'valign', 'bgcolor']),
            tr: new Set(['align', 'valign', 'bgcolor']),
            td: new Set(['colspan', 'rowspan', 'width', 'height', 'align', 'valign', 'bgcolor', 'nowrap', 'scope']),
            th: new Set(['colspan', 'rowspan', 'width', 'height', 'align', 'valign', 'bgcolor', 'nowrap', 'scope']),
            col: new Set(['span', 'width']),
            colgroup: new Set(['span', 'width']),
            font: new Set(['color', 'size', 'face']),
            ol: new Set(['start', 'type', 'reversed']),
            hr: new Set(['width', 'size', 'align', 'noshade']),
        };

        function cleanNode(parent) {
            const children = Array.from(parent.childNodes);
            children.forEach(node => {
                if (node.nodeType === Node.COMMENT_NODE || node.nodeType === Node.PROCESSING_INSTRUCTION_NODE) {
                    parent.removeChild(node);
                    return;
                }
                if (node.nodeType !== Node.ELEMENT_NODE) {
                    return;
                }
                const tag = node.tagName.toLowerCase();
                if (dropWithChildren.has(tag)) {
                    parent.removeChild(node);
                    return;
                }
                cleanNode(node);
                if (!allowedTags.has(tag)) {
                    while (node.firstChild) {
                        parent.insertBefore(node.firstChild, node);
                    }
                    parent.removeChild(node);
                    return;
                }

                const specific = tagAttrs[tag] || null;
                let hasSafeHref = false;
                Array.from(node.attributes).forEach(attr => {
                    const name = attr.name.toLowerCase();
                    if (name.startsWith('on') || name === 'srcdoc' || (!globalAttrs.has(name) && !(specific && specific.has(name)))) {
                        node.removeAttribute(attr.name);
                        return;
                    }
                    if (name === 'style') {
                        const safeStyle = sanitizeEmailStyle(attr.value);
                        if (safeStyle) {
                            node.setAttribute('style', safeStyle);
                        } else {
                            node.removeAttribute(attr.name);
                        }
                        return;
                    }
                    if (name === 'href' && tag === 'a') {
                        const safeUrl = sanitizeEmailUrl(attr.value, false);
                        if (safeUrl) {
                            node.setAttribute('href', safeUrl);
                            hasSafeHref = true;
                        } else {
                            node.removeAttribute(attr.name);
                        }
                        return;
                    }
                    if (name === 'src' && tag === 'img') {
                        const safeUrl = sanitizeEmailUrl(attr.value, true);
                        if (safeUrl) {
                            node.setAttribute('src', safeUrl);
                        } else {
                            node.removeAttribute(attr.name);
                        }
                        return;
                    }
                    if ((name === 'bgcolor' || name === 'color') && !/^(?:#[0-9a-f]{3,8}|[a-z]{3,20})$/i.test(attr.value.trim())) {
                        node.removeAttribute(attr.name);
                    }
                });

                if (tag === 'a') {
                    if (hasSafeHref) {
                        node.setAttribute('rel', 'noopener noreferrer');
                        const href = (node.getAttribute('href') || '').toLowerCase();
                        if (href.startsWith('http://') || href.startsWith('https://')) {
                            node.setAttribute('target', '_blank');
                        }
                    } else {
                        node.removeAttribute('target');
                        node.removeAttribute('rel');
                    }
                }
            });
        }

        cleanNode(doc.body);
        return doc.body.innerHTML;
    }

    function avatarColor(seed) {
        let hash = 0;
        const s = String(seed || 'U');
        for (let i = 0; i < s.length; i++) {
            hash = ((hash << 5) - hash) + s.charCodeAt(i);
            hash |= 0;
        }
        return avatarPalette[Math.abs(hash) % avatarPalette.length];
    }

    function initials(name) {
        const parts = String(name || 'U').trim().split(/\s+/).filter(Boolean);
        if (parts.length === 0) return 'U';
        if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }

    function showToast(msg) {
        const el = document.getElementById('gmToast');
        const txt = document.getElementById('gmToastText');
        if (!el || !txt) return;
        txt.textContent = msg;
        el.classList.add('show');
        clearTimeout(el._timer);
        el._timer = setTimeout(() => el.classList.remove('show'), 3600);
    }

    function updateGlobalBadges() {
        const unread = state.folders?.inbox?.unseen ?? 0;
        ['sidebarMailUnreadBadge', 'topbarMailUnreadBadge'].forEach(id => {
            const b = document.getElementById(id);
            if (!b) return;
            if (unread > 0) {
                b.textContent = unread > 99 ? '99+' : String(unread);
                b.classList.remove('d-none');
            } else {
                b.classList.add('d-none');
            }
        });
    }

    function renderFolders() {
        Object.entries(state.folders || {}).forEach(([key, meta]) => {
            const btn = document.querySelector(`[data-folder-btn="${key}"]`);
            if (btn) {
                btn.classList.toggle('active', state.folder === key);
            }
            const badge = document.querySelector(`[data-folder-badge="${key}"]`);
            if (badge) {
                const count = key === 'inbox' ? meta.unseen : (['drafts', 'spam', 'starred'].includes(key) ? meta.messages : 0);
                badge.textContent = count;
                badge.classList.toggle('is-primary', key === 'inbox' && count > 0);
                badge.classList.toggle('d-none', count <= 0);
            }
        });

        const titleEl = document.getElementById('gmFolderTitle');
        if (titleEl) {
            titleEl.textContent = state.folders?.[state.folder]?.label || state.folder;
        }
        updateGlobalBadges();
    }

    function renderPagination() {
        const l = state.listing;
        const label = document.getElementById('gmPaginationLabel');
        const prev = document.getElementById('gmPrevPageBtn');
        const next = document.getElementById('gmNextPageBtn');
        if (label) {
            if (l.total > 0) {
                const start = ((l.page - 1) * l.per_page) + 1;
                const end = Math.min(l.total, l.page * l.per_page);
                label.textContent = `${start}–${end} of ${l.total}`;
            } else {
                label.textContent = '0 of 0';
            }
        }
        if (prev) prev.disabled = l.page <= 1;
        if (next) next.disabled = l.page >= l.last_page;
    }

    function syncBulkToolbar() {
        const count = state.selectedUids.size;
        const def = document.getElementById('gmDefaultToolbarActions');
        const bulk = document.getElementById('gmBulkToolbarActions');
        const badge = document.getElementById('gmSelectedCountBadge');
        const selectAll = document.getElementById('gmSelectAllCheckbox');

        if (selectAll) {
            const totalRows = (state.listing.messages || []).length;
            selectAll.checked = totalRows > 0 && count === totalRows;
        }

        if (count > 0) {
            def?.classList.add('d-none');
            bulk?.classList.remove('d-none');
            bulk?.classList.add('d-flex');
            if (badge) badge.textContent = `${count} selected`;
        } else {
            def?.classList.remove('d-none');
            bulk?.classList.add('d-none');
            bulk?.classList.remove('d-flex');
        }

        const isTrashOrSpam = state.folder === 'trash' || state.folder === 'spam';
        document.getElementById('gmBulkTrashBtn')?.classList.toggle('d-none', isTrashOrSpam);
        document.getElementById('gmBulkRestoreBtn')?.classList.toggle('d-none', !isTrashOrSpam);
        document.getElementById('gmBulkDeleteForeverBtn')?.classList.toggle('d-none', !isTrashOrSpam);
    }

    function renderMessageList() {
        const container = document.getElementById('gmMessageList');
        if (!container) return;

        const rows = state.listing.messages || [];
        if (rows.length === 0) {
            container.innerHTML = `
                <div class="text-center py-5 px-4 text-muted">
                    <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                    <div class="fw-semibold mb-1">No conversations in ${escapeHtml(state.folders?.[state.folder]?.label || state.folder)}</div>
                    <div class="small">${state.search ? 'Try clearing or changing your search query.' : 'Incoming and organized emails will appear right here.'}</div>
                </div>
            `;
            syncBulkToolbar();
            return;
        }

        const selectedUid = state.selectedMessage?.uid || 0;
        const isSentOrDraft = state.folder === 'sent' || state.folder === 'drafts';

        container.innerHTML = rows.map(msg => {
            const peer = isSentOrDraft && msg.to && msg.to.length > 0
                ? { name: 'To: ' + msg.to.map(r => r.name || r.email).join(', '), email: msg.to[0].email }
                : (msg.from || { name: 'Unknown', email: '' });
            const isSelected = selectedUid === msg.uid;
            const isChecked = state.selectedUids.has(msg.uid);
            const unreadClass = msg.is_seen ? '' : 'is-unread';
            const weightClass = msg.is_seen ? 'fw-normal' : 'fw-bold';
            const color = avatarColor(peer.email || peer.name);

            return `
                <div class="gm-row ${unreadClass} ${isSelected ? 'is-selected' : ''}"
                     data-uid="${msg.uid}"
                     onclick="gmApp.openMessage(${msg.uid})">
                    <div class="d-flex align-items-center gap-2" onclick="event.stopPropagation()">
                        <input type="checkbox" class="form-check-input m-0" ${isChecked ? 'checked' : ''}
                               onchange="gmApp.toggleRowSelection(${msg.uid}, this.checked)" aria-label="Select email">
                        <button type="button" class="gm-star-btn ${msg.is_starred ? 'starred' : ''}"
                                onclick="gmApp.toggleStar(${msg.uid}, ${!msg.is_starred})" title="${msg.is_starred ? 'Unstar' : 'Star'}">
                            <i class="bi ${msg.is_starred ? 'bi-star-fill' : 'bi-star'}"></i>
                        </button>
                    </div>

                    <div class="gm-avatar" style="background: ${color};">${escapeHtml(initials(peer.name))}</div>

                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <span class="text-truncate small ${weightClass}" style="color: var(--text-heading);">
                                ${escapeHtml(peer.name)}
                            </span>
                            <div class="d-flex align-items-center gap-1.5 flex-shrink-0">
                                ${msg.has_attachments ? '<i class="bi bi-paperclip text-muted" title="Has attachment"></i>' : ''}
                                <span class="gm-row-date small ${msg.is_seen ? 'text-muted' : 'fw-bold'}" style="font-size: 0.75rem;">
                                    ${escapeHtml(msg.date_short || '')}
                                </span>
                            </div>
                        </div>
                        <div class="text-truncate small ${weightClass}" style="color: var(--text-body);">
                            ${escapeHtml(msg.subject)}
                        </div>
                    </div>

                    <div class="gm-row-actions" onclick="event.stopPropagation()">
                        <button type="button" class="gm-icon-btn" onclick="gmApp.rowQuickAction(${msg.uid}, 'archive')" title="Archive">
                            <i class="bi bi-archive"></i>
                        </button>
                        <button type="button" class="gm-icon-btn" onclick="gmApp.rowQuickAction(${msg.uid}, '${state.folder === 'trash' ? 'delete_forever' : 'trash'}')" title="${state.folder === 'trash' ? 'Delete forever' : 'Delete'}">
                            <i class="bi bi-trash3"></i>
                        </button>
                        <button type="button" class="gm-icon-btn" onclick="gmApp.rowQuickAction(${msg.uid}, '${msg.is_seen ? 'mark_unread' : 'mark_read'}')" title="${msg.is_seen ? 'Mark as unread' : 'Mark as read'}">
                            <i class="bi ${msg.is_seen ? 'bi-envelope' : 'bi-envelope-open'}"></i>
                        </button>
                    </div>
                </div>
            `;
        }).join('');

        syncBulkToolbar();
        if (typeof window.refreshIcons === 'function') {
            window.refreshIcons(container);
        }
    }

    function renderReader() {
        const shell = document.getElementById('gmShell');
        const body = document.getElementById('gmReaderBody');
        const msg = state.selectedMessage;

        if (!shell || !body) return;

        if (!msg) {
            shell.classList.remove('has-reader', 'reader-expanded');
            body.innerHTML = '';
            return;
        }

        shell.classList.add('has-reader');

        const isTrashOrSpam = state.folder === 'trash' || state.folder === 'spam';
        document.getElementById('gmReaderTrashBtn')?.classList.toggle('d-none', isTrashOrSpam);
        document.getElementById('gmReaderRestoreBtn')?.classList.toggle('d-none', !isTrashOrSpam);
        document.getElementById('gmReaderDeleteForeverBtn')?.classList.toggle('d-none', !isTrashOrSpam);

        const starBtn = document.getElementById('gmReaderStarBtn');
        if (starBtn) {
            starBtn.classList.toggle('starred', !!msg.is_starred);
            starBtn.innerHTML = `<i class="bi ${msg.is_starred ? 'bi-star-fill' : 'bi-star'}"></i>`;
        }

        const from = msg.from || { name: 'Unknown', email: '', display: 'Unknown' };
        const toText = (msg.to || []).map(r => r.display || r.email).join(', ') || 'me';
        const ccText = (msg.cc || []).map(r => r.display || r.email).join(', ');
        const hasHtml = Boolean(msg.html && msg.html.trim() !== '');
        const hasText = Boolean(msg.text && msg.text.trim() !== '');

        const attachmentsHtml = (msg.attachments && msg.attachments.length > 0)
            ? `
                <div class="mt-4 pt-3 border-top" style="border-color: var(--border-color) !important;">
                    <div class="small fw-semibold mb-2 text-muted">
                        <i class="bi bi-paperclip me-1"></i>${msg.attachments.length} Attachment${msg.attachments.length > 1 ? 's' : ''}
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        ${msg.attachments.map(att => {
                            const url = `${window.gmInitialState.routes.base}/${encodeURIComponent(state.folder)}/${msg.uid}/attachments/${att.index}`;
                            return `
                                <a href="${url}" class="d-inline-flex align-items-center gap-2 px-3 py-2 rounded-3 border text-decoration-none"
                                   style="background: var(--surface-subtle); border-color: var(--border-color) !important; color: var(--text-heading);">
                                    <i class="bi bi-file-earmark-arrow-down text-success fs-5"></i>
                                    <div class="min-w-0">
                                        <div class="small fw-semibold text-truncate" style="max-width: 210px;">${escapeHtml(att.filename)}</div>
                                        <div class="text-muted" style="font-size: 0.7rem;">${escapeHtml(att.size_human)}</div>
                                    </div>
                                </a>
                            `;
                        }).join('')}
                    </div>
                </div>
            `
            : '';

        const modeToggleHtml = (hasHtml && hasText)
            ? `
                <div class="gm-filter-group">
                    <button type="button" class="gm-filter-chip ${state.readerMode === 'html' ? 'active' : ''}" onclick="gmApp.setReaderMode('html')">Rich HTML</button>
                    <button type="button" class="gm-filter-chip ${state.readerMode === 'text' ? 'active' : ''}" onclick="gmApp.setReaderMode('text')">Plain Text</button>
                </div>
            `
            : '';

        const draftResumeHtml = (state.folder === 'drafts' || msg.is_draft)
            ? `
                <button type="button" class="btn btn-primary btn-sm rounded-pill px-3" onclick="gmApp.resumeDraft()">
                    <i class="bi bi-pencil me-1"></i> Resume Draft
                </button>
            `
            : '';

        body.innerHTML = `
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <h2 class="h5 fw-bold mb-0" style="color: var(--text-heading);">${escapeHtml(msg.subject)}</h2>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="gm-chip">${escapeHtml(state.folders?.[state.folder]?.label || state.folder)}</span>
                    ${modeToggleHtml}
                    ${draftResumeHtml}
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 pb-3 mb-3 border-bottom" style="border-color: var(--border-color) !important;">
                <div class="d-flex align-items-start gap-2.5 min-w-0">
                    <div class="gm-avatar" style="width:40px;height:40px;font-size:0.88rem;background:${avatarColor(from.email || from.name)};">
                        ${escapeHtml(initials(from.name))}
                    </div>
                    <div class="min-w-0">
                        <div class="d-flex flex-wrap align-items-baseline gap-1.5">
                            <span class="fw-bold" style="color: var(--text-heading);">${escapeHtml(from.name)}</span>
                            <span class="small text-muted">&lt;${escapeHtml(from.email)}&gt;</span>
                        </div>
                        <div class="small text-muted">To: ${escapeHtml(toText)}</div>
                        ${ccText ? `<div class="small text-muted">Cc: ${escapeHtml(ccText)}</div>` : ''}
                    </div>
                </div>

                <div class="text-end">
                    <div class="small text-muted">${escapeHtml(msg.date_human || '')}</div>
                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="gmApp.toggleHeaders()">
                        ${state.showHeaders ? 'Hide headers' : 'Show headers'}
                    </button>
                </div>
            </div>

            <pre class="p-3 rounded-3 border small mb-3 ${state.showHeaders ? '' : 'd-none'}"
                 style="background: var(--surface-subtle); border-color: var(--border-color) !important; white-space: pre-wrap; max-height: 220px; overflow: auto;">${escapeHtml(msg.raw_headers || '')}</pre>

            <div id="gmEmailBodyContainer"></div>

            ${attachmentsHtml}

            <div class="mt-4 pt-3 border-top d-flex flex-wrap gap-2" style="border-color: var(--border-color) !important;">
                <button type="button" class="btn btn-outline-dark btn-sm rounded-pill px-3" onclick="gmApp.openReply('reply')">
                    <i class="bi bi-reply-fill me-1"></i> Reply
                </button>
                <button type="button" class="btn btn-outline-dark btn-sm rounded-pill px-3" onclick="gmApp.openReply('reply_all')">
                    <i class="bi bi-reply-all-fill me-1"></i> Reply All
                </button>
                <button type="button" class="btn btn-outline-dark btn-sm rounded-pill px-3" onclick="gmApp.openReply('forward')">
                    <i class="bi bi-forward-fill me-1"></i> Forward
                </button>
            </div>
        `;

        const bodyContainer = document.getElementById('gmEmailBodyContainer');
        if (bodyContainer) {
            if (hasHtml && (state.readerMode === 'html' || !hasText)) {
                const iframe = document.createElement('iframe');
                iframe.className = 'gm-email-frame';
                iframe.setAttribute('sandbox', 'allow-same-origin allow-popups allow-popups-to-escape-sandbox');
                iframe.setAttribute('referrerpolicy', 'no-referrer');
                const lt = '\x3C';
                iframe.srcdoc = [
                    lt + '!DOCTYPE html>',
                    lt + 'html>' + lt + 'head>',
                    lt + 'meta charset="utf-8">',
                    lt + 'base target="_blank">',
                    lt + 'style>html,body{margin:0;padding:18px;background:#ffffff;color:#1e293b;font-family:Inter,system-ui,-apple-system,sans-serif;font-size:14px;line-height:1.6;overflow-wrap:anywhere;word-break:break-word;overflow-x:auto;}img{max-width:100%;height:auto;}table{max-width:100%;}pre{white-space:pre-wrap;overflow-x:auto;}' + lt + '/style>',
                    lt + '/head>' + lt + 'body>',
                    sanitizeEmailHtml(msg.html),
                    lt + '/body>' + lt + '/html>',
                ].join('');
                const syncFrameHeight = function () {
                    try {
                        const doc = iframe.contentDocument || iframe.contentWindow?.document;
                        if (doc && doc.body) {
                            const h = Math.max(360, Math.min(doc.documentElement.scrollHeight + 12, 2400));
                            iframe.style.height = h + 'px';
                        }
                    } catch (e) {}
                };
                iframe.onload = function () {
                    syncFrameHeight();
                    try {
                        const doc = iframe.contentDocument || iframe.contentWindow?.document;
                        doc?.querySelectorAll('img').forEach(img => {
                            if (!img.complete) {
                                img.addEventListener('load', syncFrameHeight, { once: true });
                                img.addEventListener('error', syncFrameHeight, { once: true });
                            }
                        });
                    } catch (e) {}
                };
                bodyContainer.appendChild(iframe);
            } else {
                const pre = document.createElement('div');
                pre.className = 'p-3 rounded-3 border';
                pre.style.cssText = 'background: var(--surface-subtle); border-color: var(--border-color) !important; white-space: pre-wrap; font-size: 0.9rem; line-height: 1.6;';
                pre.textContent = msg.text || '(Empty message body)';
                bodyContainer.appendChild(pre);
            }
        }

        if (typeof window.refreshIcons === 'function') {
            window.refreshIcons(document.getElementById('gmReaderPane'));
        }
    }

    async function fetchFolder(params = {}) {
        const query = new URLSearchParams({
            folder: params.folder ?? state.folder,
            page: String(params.page ?? state.listing.page ?? 1),
            search: params.search ?? state.search ?? '',
            filter: params.filter ?? state.filter ?? 'all',
        });
        if (params.uid) {
            query.set('uid', String(params.uid));
        }

        const refreshIcon = document.getElementById('gmRefreshIcon');
        refreshIcon?.classList.add('spin');

        try {
            const resp = await fetch(`${window.gmInitialState.routes.index}?${query.toString()}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await resp.json();
            if (!data.success && data.error) {
                showToast(data.error);
            }
            state.folder = data.listing?.folder || state.folder;
            state.folders = data.folders || state.folders;
            state.quota = data.quota || state.quota;
            state.listing = data.listing || state.listing;
            if (params.keepReader !== true) {
                state.selectedMessage = data.selectedMessage || null;
            }
            state.selectedUids.clear();

            renderFolders();
            renderPagination();
            renderMessageList();
            renderReader();

            const url = new URL(window.location.href);
            url.searchParams.set('folder', state.folder);
            url.searchParams.set('page', String(state.listing.page));
            if (state.search) url.searchParams.set('search', state.search); else url.searchParams.delete('search');
            if (state.filter !== 'all') url.searchParams.set('filter', state.filter); else url.searchParams.delete('filter');
            if (state.selectedMessage?.uid) url.searchParams.set('uid', String(state.selectedMessage.uid)); else url.searchParams.delete('uid');
            window.history.replaceState({}, '', url.toString());
        } catch (err) {
            showToast('Failed to sync mailbox.');
        } finally {
            refreshIcon?.classList.remove('spin');
        }
    }

    window.gmApp = {
        init() {
            renderFolders();
            renderPagination();
            renderMessageList();
            renderReader();
        },

        toggleMobileRail() {
            const rail = document.getElementById('gmRail');
            const backdrop = document.getElementById('gmRailBackdrop');
            const isOpen = rail?.classList.toggle('mobile-open');
            backdrop?.classList.toggle('show', !!isOpen);
        },

        closeMobileRail() {
            document.getElementById('gmRail')?.classList.remove('mobile-open');
            document.getElementById('gmRailBackdrop')?.classList.remove('show');
        },

        switchFolder(folderKey) {
            state.folder = folderKey;
            state.selectedMessage = null;
            this.closeMobileRail();
            fetchFolder({ folder: folderKey, page: 1 });
        },

        refreshCurrentFolder() {
            fetchFolder({ keepReader: true });
            showToast('Mailbox synced');
        },

        handleSearch(e) {
            e.preventDefault();
            state.search = document.getElementById('gmSearchInput')?.value.trim() || '';
            document.getElementById('gmSearchClearBtn')?.classList.toggle('d-none', state.search === '');
            state.selectedMessage = null;
            fetchFolder({ page: 1, search: state.search });
        },

        clearSearch() {
            const input = document.getElementById('gmSearchInput');
            if (input) input.value = '';
            state.search = '';
            document.getElementById('gmSearchClearBtn')?.classList.add('d-none');
            fetchFolder({ page: 1, search: '' });
        },

        setFilter(filterKey) {
            state.filter = filterKey;
            document.querySelectorAll('.gm-filter-chip[data-filter]').forEach(btn => {
                const active = btn.getAttribute('data-filter') === filterKey;
                btn.classList.toggle('active', active);
            });
            fetchFolder({ page: 1, filter: filterKey });
        },

        changePage(delta) {
            const nextPage = (state.listing.page || 1) + delta;
            if (nextPage < 1 || nextPage > (state.listing.last_page || 1)) return;
            fetchFolder({ page: nextPage });
        },

        async openMessage(uid) {
            try {
                const url = `${window.gmInitialState.routes.base}/${encodeURIComponent(state.folder)}/${uid}`;
                const resp = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await resp.json();
                if (!data.success) {
                    showToast(data.error || 'Could not open email.');
                    return;
                }
                state.selectedMessage = data.message;
                state.folders = data.folders || state.folders;
                state.showHeaders = false;
                state.readerMode = 'html';

                const row = (state.listing.messages || []).find(m => m.uid === uid);
                if (row) row.is_seen = true;

                renderFolders();
                renderMessageList();
                renderReader();

                const browserUrl = new URL(window.location.href);
                browserUrl.searchParams.set('uid', String(uid));
                window.history.replaceState({}, '', browserUrl.toString());
            } catch (e) {
                showToast('Unable to load message.');
            }
        },

        closeReader() {
            state.selectedMessage = null;
            renderMessageList();
            renderReader();
            const browserUrl = new URL(window.location.href);
            browserUrl.searchParams.delete('uid');
            window.history.replaceState({}, '', browserUrl.toString());
        },

        toggleExpandReader() {
            document.getElementById('gmShell')?.classList.toggle('reader-expanded');
        },

        setReaderMode(mode) {
            state.readerMode = mode;
            renderReader();
        },

        toggleHeaders() {
            state.showHeaders = !state.showHeaders;
            renderReader();
        },

        printCurrentMessage() {
            const frame = document.querySelector('.gm-email-frame');
            if (frame && frame.contentWindow) {
                frame.contentWindow.print();
                return;
            }
            window.print();
        },

        toggleRowSelection(uid, checked) {
            if (checked) state.selectedUids.add(uid);
            else state.selectedUids.delete(uid);
            syncBulkToolbar();
        },

        toggleSelectAll(checked) {
            state.selectedUids.clear();
            if (checked) {
                (state.listing.messages || []).forEach(m => state.selectedUids.add(m.uid));
            }
            renderMessageList();
        },

        async toggleStar(uid, starred) {
            const row = (state.listing.messages || []).find(m => m.uid === uid);
            if (row) row.is_starred = starred;
            if (state.selectedMessage?.uid === uid) state.selectedMessage.is_starred = starred;
            renderMessageList();
            renderReader();

            const resp = await fetch(`${window.gmInitialState.routes.base}/${encodeURIComponent(state.folder)}/${uid}/star`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ starred }),
            });
            const data = await resp.json();
            if (data.success && data.folders) {
                state.folders = data.folders;
                renderFolders();
            }
        },

        toggleReaderStar() {
            if (!state.selectedMessage) return;
            this.toggleStar(state.selectedMessage.uid, !state.selectedMessage.is_starred);
        },

        async bulkAction(action, overrideUids = null) {
            const uids = overrideUids || Array.from(state.selectedUids);
            if (uids.length === 0) return;

            if (action === 'delete_forever' && !confirm(`Permanently delete ${uids.length} message(s)? This cannot be undone.`)) {
                return;
            }

            const resp = await fetch(window.gmInitialState.routes.bulkAction, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ folder: state.folder, action, uids }),
            });
            const data = await resp.json();
            if (!data.success) {
                showToast(data.error || 'Action failed.');
                return;
            }

            if (state.selectedMessage && uids.includes(state.selectedMessage.uid) && !['mark_read', 'mark_unread', 'star', 'unstar'].includes(action)) {
                state.selectedMessage = null;
            }

            await fetchFolder({ keepReader: true });
            showToast('Updated successfully');
        },

        rowQuickAction(uid, action) {
            this.bulkAction(action, [uid]);
        },

        singleAction(action) {
            if (!state.selectedMessage) return;
            this.bulkAction(action, [state.selectedMessage.uid]);
        },

        openCompose(prefill = {}) {
            const dock = document.getElementById('gmComposeDock');
            dock?.classList.add('open');
            dock?.classList.remove('minimized');

            document.getElementById('gmComposeTitle').textContent = prefill.title || 'New Message';
            document.getElementById('gmComposeDraftUid').value = prefill.draft_uid || '';
            document.getElementById('gmComposeInReplyTo').value = prefill.in_reply_to || '';
            document.getElementById('gmComposeReferences').value = prefill.references || '';
            document.getElementById('gmComposeTo').value = prefill.to || '';
            document.getElementById('gmComposeCc').value = prefill.cc || '';
            document.getElementById('gmComposeBcc').value = prefill.bcc || '';
            document.getElementById('gmComposeSubject').value = prefill.subject || '';
            document.getElementById('gmComposeEditor').innerHTML = sanitizeEmailHtml(prefill.body_html || '');

            document.getElementById('gmComposeCcRow')?.classList.toggle('d-none', !prefill.cc);
            document.getElementById('gmComposeCcRow')?.classList.toggle('d-flex', !!prefill.cc);
            document.getElementById('gmComposeBccRow')?.classList.toggle('d-none', !prefill.bcc);
            document.getElementById('gmComposeBccRow')?.classList.toggle('d-flex', !!prefill.bcc);

            state.composeFiles = [];
            this.renderAttachmentChips();
        },

        closeCompose() {
            document.getElementById('gmComposeDock')?.classList.remove('open', 'maximized', 'minimized');
            document.getElementById('gmContactSuggestions')?.classList.add('d-none');
        },

        discardCompose() {
            this.closeCompose();
            document.getElementById('gmComposeForm')?.reset();
            document.getElementById('gmComposeEditor').innerHTML = '';
            state.composeFiles = [];
            this.renderAttachmentChips();
        },

        toggleMinimizeCompose() {
            document.getElementById('gmComposeDock')?.classList.toggle('minimized');
        },

        toggleMaximizeCompose() {
            const dock = document.getElementById('gmComposeDock');
            dock?.classList.remove('minimized');
            dock?.classList.toggle('maximized');
        },

        toggleField(type) {
            const row = document.getElementById(type === 'cc' ? 'gmComposeCcRow' : 'gmComposeBccRow');
            if (!row) return;
            row.classList.toggle('d-none');
            row.classList.toggle('d-flex');
        },

        execFormat(cmd) {
            document.getElementById('gmComposeEditor')?.focus();
            document.execCommand(cmd, false, null);
        },

        insertLink() {
            const url = prompt('Enter URL (https://...)');
            if (url) {
                document.getElementById('gmComposeEditor')?.focus();
                document.execCommand('createLink', false, url);
            }
        },

        handleFilesSelected(fileList) {
            const added = Array.from(fileList || []);
            state.composeFiles = state.composeFiles.concat(added).slice(0, 5);
            this.renderAttachmentChips();
        },

        removeComposeFile(idx) {
            state.composeFiles.splice(idx, 1);
            this.renderAttachmentChips();
        },

        renderAttachmentChips() {
            const box = document.getElementById('gmAttachmentChips');
            if (!box) return;
            box.innerHTML = state.composeFiles.map((file, idx) => `
                <span class="gm-chip">
                    <i class="bi bi-paperclip"></i>
                    <span class="text-truncate" style="max-width: 150px;">${escapeHtml(file.name)}</span>
                    <button type="button" class="btn-close" style="font-size:0.6rem;" onclick="gmApp.removeComposeFile(${idx})" aria-label="Remove attachment"></button>
                </span>
            `).join('');
        },

        openReply(type) {
            const msg = state.selectedMessage;
            if (!msg) return;

            const selfEmail = (document.getElementById('gmMailApp')?.dataset.mailbox || '').toLowerCase();
            const replyTarget = (msg.reply_to && msg.reply_to.length > 0 ? msg.reply_to : [msg.from])
                .map(r => r?.email).filter(Boolean).join(', ');

            const allCc = [...(msg.to || []), ...(msg.cc || [])]
                .map(r => r.email)
                .filter(e => e && e.toLowerCase() !== selfEmail && e.toLowerCase() !== (msg.from?.email || '').toLowerCase());

            const subj = msg.subject || '';
            const safeBodyHtml = msg.html ? sanitizeEmailHtml(msg.html) : `<pre>${escapeHtml(msg.text || '')}</pre>`;
            const quotedHtml = `<br><br><div style="border-left:2px solid #cbd5e1;padding-left:12px;color:#475569;">` +
                `<div>On ${escapeHtml(msg.date_human || '')}, ${escapeHtml(msg.from?.display || '')} wrote:</div>` +
                `<div>${safeBodyHtml}</div></div>`;

            const refs = [msg.references, msg.message_id].filter(Boolean).join(' ').trim();

            if (type === 'forward') {
                this.openCompose({
                    title: 'Forward Message',
                    to: '',
                    subject: /^fwd?:/i.test(subj) ? subj : `Fwd: ${subj}`,
                    body_html: `<br><br>---------- Forwarded message ---------<br>From: ${escapeHtml(msg.from?.display || '')}<br>Date: ${escapeHtml(msg.date_human || '')}<br>Subject: ${escapeHtml(subj)}<br><br>${safeBodyHtml}`,
                });
                return;
            }

            this.openCompose({
                title: type === 'reply_all' ? 'Reply All' : 'Reply',
                to: replyTarget,
                cc: type === 'reply_all' ? [...new Set(allCc)].join(', ') : '',
                subject: /^re:/i.test(subj) ? subj : `Re: ${subj}`,
                in_reply_to: msg.message_id || '',
                references: refs,
                body_html: quotedHtml,
            });
        },

        resumeDraft() {
            const msg = state.selectedMessage;
            if (!msg) return;
            this.openCompose({
                title: 'Edit Draft',
                draft_uid: msg.uid,
                to: (msg.to || []).map(r => r.email).join(', '),
                cc: (msg.cc || []).map(r => r.email).join(', '),
                subject: msg.subject === '(No subject)' ? '' : msg.subject,
                body_html: msg.html ? sanitizeEmailHtml(msg.html) : `<p>${escapeHtml(msg.text || '')}</p>`,
            });
        },

        async sendCompose(e) {
            e.preventDefault();
            const sendBtn = document.getElementById('gmSendBtn');
            if (sendBtn) sendBtn.disabled = true;

            const fd = new FormData();
            fd.append('to', document.getElementById('gmComposeTo').value);
            fd.append('cc', document.getElementById('gmComposeCc').value);
            fd.append('bcc', document.getElementById('gmComposeBcc').value);
            fd.append('subject', document.getElementById('gmComposeSubject').value);
            fd.append('body_html', document.getElementById('gmComposeEditor').innerHTML);
            fd.append('body_text', document.getElementById('gmComposeEditor').innerText);
            fd.append('in_reply_to', document.getElementById('gmComposeInReplyTo').value);
            fd.append('references', document.getElementById('gmComposeReferences').value);
            const draftUid = document.getElementById('gmComposeDraftUid').value;
            if (draftUid) fd.append('draft_uid', draftUid);

            state.composeFiles.forEach(file => fd.append('attachments[]', file));

            try {
                const resp = await fetch(window.gmInitialState.routes.send, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: fd,
                });
                const data = await resp.json();
                if (!resp.ok || !data.success) {
                    const firstErr = data.errors ? Object.values(data.errors).flat()[0] : data.error;
                    showToast(firstErr || 'Failed to send email.');
                    return;
                }
                this.discardCompose();
                showToast(data.message || 'Email sent!');
                await fetchFolder({ keepReader: true });
            } catch (err) {
                showToast('Network error while sending email.');
            } finally {
                if (sendBtn) sendBtn.disabled = false;
            }
        },

        async saveDraft() {
            try {
                const resp = await fetch(window.gmInitialState.routes.draft, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({
                        to: document.getElementById('gmComposeTo').value,
                        cc: document.getElementById('gmComposeCc').value,
                        bcc: document.getElementById('gmComposeBcc').value,
                        subject: document.getElementById('gmComposeSubject').value,
                        body_html: document.getElementById('gmComposeEditor').innerHTML,
                        body_text: document.getElementById('gmComposeEditor').innerText,
                        draft_uid: document.getElementById('gmComposeDraftUid').value || null,
                    }),
                });
                const data = await resp.json();
                if (!data.success) {
                    showToast(data.error || 'Could not save draft.');
                    return;
                }
                if (data.folders) {
                    state.folders = data.folders;
                    renderFolders();
                }
                this.closeCompose();
                showToast('Draft saved');
                if (state.folder === 'drafts') {
                    await fetchFolder();
                }
            } catch (e) {
                showToast('Failed to save draft.');
            }
        },

        searchContacts(rawVal) {
            clearTimeout(state.contactTimer);
            const parts = String(rawVal || '').split(',');
            const term = parts[parts.length - 1].trim();
            const box = document.getElementById('gmContactSuggestions');
            if (!box || term.length < 2) {
                box?.classList.add('d-none');
                return;
            }

            state.contactTimer = setTimeout(async () => {
                try {
                    const resp = await fetch(`${window.gmInitialState.routes.contacts}?q=${encodeURIComponent(term)}`, {
                        headers: { 'Accept': 'application/json' },
                    });
                    const data = await resp.json();
                    const list = data.contacts || [];
                    if (list.length === 0) {
                        box.classList.add('d-none');
                        return;
                    }
                    box.innerHTML = list.map(c => `
                        <button type="button" class="gm-suggestion-item"
                                data-email="${escapeHtml(c.email)}"
                                onclick="gmApp.pickContact(this.dataset.email)">
                            <span class="text-truncate"><strong>${escapeHtml(c.name)}</strong> &lt;${escapeHtml(c.email)}&gt;</span>
                            <span class="gm-chip flex-shrink-0" style="font-size:0.7rem;padding:0.15rem 0.5rem;">${escapeHtml(c.label)}</span>
                        </button>
                    `).join('');
                    box.classList.remove('d-none');
                } catch (e) {}
            }, 220);
        },

        pickContact(email) {
            const input = document.getElementById('gmComposeTo');
            if (!input) return;
            const parts = input.value.split(',').map(s => s.trim()).filter(Boolean);
            if (parts.length > 0) parts[parts.length - 1] = email;
            else parts.push(email);
            input.value = parts.join(', ') + ', ';
            document.getElementById('gmContactSuggestions')?.classList.add('d-none');
            input.focus();
        },
    };

    document.addEventListener('DOMContentLoaded', () => window.gmApp.init());
})();
</script>
@endsection
