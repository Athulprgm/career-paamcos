@extends('superadmin.layouts.app')

@section('page-title', 'Agent Passwords')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div>
        <h1 class="page-title mb-1">Agent Passwords</h1>
        <div class="page-breadcrumb">People &amp; Team / Super Admin Credentials Directory</div>
    </div>
    <div class="d-flex gap-2 flex-wrap align-items-center">
        <a href="{{ route('admin.agents.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-person-vcard me-1"></i> Agents Directory
        </a>
        <a href="{{ route('admin.pigmi.agents') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-person-badge me-1"></i> Collection Agents
        </a>
        <a href="{{ route('admin.agents.create') }}" class="btn btn-dark btn-sm">
            <i class="bi bi-person-plus-fill me-1"></i> Add Agent
        </a>
    </div>
</div>

<!-- Security Notice -->
<div class="alert alert-light border d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 px-3 mb-3">
    <div class="d-flex align-items-center gap-2 small">
        <i class="bi bi-shield-lock-fill text-success fs-5"></i>
        <span>
            <strong>Super Admin Exclusive Access:</strong> Passwords are encrypted at rest (AES-256) and all reveal/reset actions are audit-logged.
            Legacy agents created earlier will automatically capture their password upon next login, or you can set/reset one immediately.
        </span>
    </div>
</div>

<!-- Summary KPI Cards -->
<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl-3">
        <a href="{{ route('superadmin.agent-passwords.index', request()->except(['password_status', 'status', 'page'])) }}"
           class="text-decoration-none text-reset d-block h-100">
            <div class="stat-card {{ !request('password_status') && !request('status') ? 'border-success' : '' }}">
                <div class="stat-icon dark"><i class="bi bi-people-fill"></i></div>
                <div>
                    <div class="stat-value num-tabular">{{ number_format($totalCount) }}</div>
                    <div class="stat-label">Total Agents</div>
                </div>
            </div>
        </a>
    </div>

    <div class="col-sm-6 col-xl-3">
        <a href="{{ route('superadmin.agent-passwords.index', array_merge(request()->except(['password_status', 'page']), ['password_status' => 'available'])) }}"
           class="text-decoration-none text-reset d-block h-100">
            <div class="stat-card {{ request('password_status') === 'available' ? 'border-success' : '' }}">
                <div class="stat-icon emerald"><i class="bi bi-key-fill"></i></div>
                <div>
                    <div class="stat-value num-tabular">{{ number_format($availableCount) }}</div>
                    <div class="stat-label">Passwords Available</div>
                </div>
            </div>
        </a>
    </div>

    <div class="col-sm-6 col-xl-3">
        <a href="{{ route('superadmin.agent-passwords.index', array_merge(request()->except(['password_status', 'page']), ['password_status' => 'missing'])) }}"
           class="text-decoration-none text-reset d-block h-100">
            <div class="stat-card {{ request('password_status') === 'missing' ? 'border-warning' : '' }}">
                <div class="stat-icon amber"><i class="bi bi-clock-history"></i></div>
                <div>
                    <div class="stat-value num-tabular">{{ number_format($missingCount) }}</div>
                    <div class="stat-label">Not Captured Yet</div>
                </div>
            </div>
        </a>
    </div>

    <div class="col-sm-6 col-xl-3">
        <a href="{{ route('superadmin.agent-passwords.index', array_merge(request()->except(['status', 'page']), ['status' => 'active'])) }}"
           class="text-decoration-none text-reset d-block h-100">
            <div class="stat-card {{ request('status') === 'active' ? 'border-success' : '' }}">
                <div class="stat-icon teal"><i class="bi bi-person-check-fill"></i></div>
                <div>
                    <div class="stat-value num-tabular">{{ number_format($activeCount) }}</div>
                    <div class="stat-label">Active Agents</div>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Search & Filters -->
<div class="card mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('superadmin.agent-passwords.index') }}" class="d-flex gap-2 flex-wrap align-items-center">
            <div class="flex-grow-1" style="min-width: 220px;">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-transparent border-end-0 text-muted">
                        <i class="bi bi-search"></i>
                    </span>
                    <input type="text" name="search" class="form-control border-start-0 ps-0"
                           placeholder="Search name, Agent ID, phone, email…" value="{{ request('search') }}">
                </div>
            </div>

            <div style="min-width: 170px;">
                <select name="type" class="form-select form-select-sm">
                    <option value="">All Agent Types</option>
                    <option value="normal" {{ request('type') === 'normal' ? 'selected' : '' }}>Normal Agents</option>
                    <option value="pigmi_only" {{ request('type') === 'pigmi_only' ? 'selected' : '' }}>Collection Agents (Pigmi Only)</option>
                    <option value="dual" {{ request('type') === 'dual' ? 'selected' : '' }}>Normal + Pigmi Enabled</option>
                </select>
            </div>

            <div style="min-width: 170px;">
                <select name="branch_id" class="form-select form-select-sm">
                    <option value="">All Branches &amp; Free Field</option>
                    <option value="free" {{ request('branch_id') === 'free' ? 'selected' : '' }}>— Free Field Only —</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}" {{ (string) request('branch_id') === (string) $branch->id ? 'selected' : '' }}>
                            {{ $branch->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div style="min-width: 145px;">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                    <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>Rejected</option>
                </select>
            </div>

            <div style="min-width: 155px;">
                <select name="password_status" class="form-select form-select-sm">
                    <option value="">All Password States</option>
                    <option value="available" {{ request('password_status') === 'available' ? 'selected' : '' }}>Password Available</option>
                    <option value="missing" {{ request('password_status') === 'missing' ? 'selected' : '' }}>Not Captured Yet</option>
                </select>
            </div>

            <button type="submit" class="btn btn-dark btn-sm">
                <i class="bi bi-funnel me-1"></i> Filter
            </button>

            @if(request()->hasAny(['search', 'type', 'branch_id', 'status', 'password_status']))
                <a href="{{ route('superadmin.agent-passwords.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-x-lg me-1"></i> Clear
                </a>
            @endif
        </form>
    </div>
</div>

@php
    $pageAgentsWithPasswordIds = $agents->getCollection()
        ->filter(fn (\App\Models\Agent $a): bool => $a->hasViewablePassword())
        ->pluck('id')
        ->values()
        ->all();
@endphp

<!-- Agent Passwords Table -->
<div class="card">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-key-fill text-success"></i>
            <span class="fw-semibold">All Agent Login Credentials</span>
            <span class="badge bg-light text-dark border num-tabular">{{ $agents->total() }} {{ Str::plural('agent', $agents->total()) }}</span>
        </div>

        @if(!empty($pageAgentsWithPasswordIds))
        <div class="d-flex align-items-center gap-2">
            <button type="button"
                    class="btn btn-sm btn-outline-dark d-inline-flex align-items-center gap-1"
                    id="btnRevealAllPagePasswords"
                    data-revealed="0"
                    data-reveal-all-url="{{ route('superadmin.agent-passwords.reveal-all') }}"
                    data-agent-ids="{{ json_encode($pageAgentsWithPasswordIds) }}"
                    onclick="toggleAllPageAgentPasswords(this)">
                <i class="bi bi-eye" id="btnRevealAllIcon"></i>
                <span id="btnRevealAllText">Reveal All on Page</span>
            </button>
        </div>
        @endif
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th style="width:48px;" class="ps-3">#</th>
                        <th style="min-width:220px;">Agent</th>
                        <th style="min-width:165px;">Type &amp; Branch</th>
                        <th style="min-width:190px;">Login Email &amp; Mobile</th>
                        <th style="min-width:105px;">Status</th>
                        <th style="min-width:270px;">Password</th>
                        <th style="min-width:170px;" class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($agents as $agent)
                        @php
                            $hasPassword = $agent->hasViewablePassword();
                            $isPigmiOnly = $agent->isPigmiOnly();
                            $isPigmiEnabled = $agent->isPigmiEnabled();
                            $profileUrl = $isPigmiOnly
                                ? route('admin.pigmi.agents.show', $agent)
                                : route('admin.agents.show', $agent);
                        @endphp
                        <tr>
                            <td class="text-muted font-monospace ps-3 num-tabular" style="font-size:0.8rem;">
                                {{ $agents->firstItem() + $loop->index }}
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    @if($agent->profile_image_url)
                                        <img src="{{ $agent->profile_image_url }}" alt="{{ $agent->name }}"
                                             class="rounded-circle object-fit-cover flex-shrink-0" style="width:36px;height:36px;">
                                    @else
                                        <div class="rounded-circle d-inline-flex align-items-center justify-content-center text-white fw-semibold flex-shrink-0"
                                             style="width:36px;height:36px;background:linear-gradient(135deg,#14532D 0%,#0F3F22 100%);font-size:0.85rem;">
                                            {{ strtoupper(substr($agent->name, 0, 1)) }}
                                        </div>
                                    @endif
                                    <div>
                                        <a href="{{ $profileUrl }}" class="fw-semibold text-decoration-none text-dark">
                                            {{ $agent->name }}
                                        </a>
                                        <div class="d-flex align-items-center gap-1 mt-1 flex-wrap">
                                            <span class="badge bg-light text-dark border font-monospace px-1 py-0 num-tabular" style="font-size:0.7rem;">
                                                {{ $agent->member_code ?? $agent->agent_id }}
                                            </span>
                                            @if($agent->rank)
                                                <span class="text-muted" style="font-size:0.7rem;">&bull; {{ $agent->rank->name }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="mb-1">
                                    @if($isPigmiOnly)
                                        <span class="badge bg-info text-dark" style="font-size:0.7rem;">Collection Agent (Pigmi)</span>
                                    @elseif($isPigmiEnabled)
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size:0.7rem;">Normal + Pigmi</span>
                                    @else
                                        <span class="badge bg-light text-dark border" style="font-size:0.7rem;">Normal Agent</span>
                                    @endif
                                </div>
                                <div class="small text-muted">
                                    {{ $agent->branch?->name ?? 'Free Field' }}
                                </div>
                            </td>
                            <td>
                                @if($agent->email)
                                    <div class="small text-break">
                                        <i class="bi bi-envelope text-muted me-1"></i>{{ $agent->email }}
                                    </div>
                                @endif
                                @if($agent->phone)
                                    <div class="small text-muted num-tabular">
                                        <i class="bi bi-telephone me-1"></i>{{ $agent->phone }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                @if($agent->status === 'active')
                                    <span class="badge-active">Active</span>
                                @elseif($agent->status === 'pending')
                                    <span class="badge-pending">Pending</span>
                                @elseif($agent->status === 'rejected')
                                    <span class="badge-inactive">Rejected</span>
                                @else
                                    <span class="badge-inactive">Inactive</span>
                                @endif
                            </td>
                            <td>
                                @if($hasPassword)
                                    <div class="d-flex align-items-center gap-1 flex-wrap">
                                        <code class="px-2 py-1 rounded border bg-light text-dark font-monospace user-select-all"
                                              id="agent-pwd-{{ $agent->id }}"
                                              data-agent-pwd-id="{{ $agent->id }}"
                                              data-revealed="0"
                                              style="font-size:0.84rem; min-width:118px; display:inline-block;">••••••••••••</code>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-dark px-2 py-1"
                                                id="agent-pwd-toggle-{{ $agent->id }}"
                                                data-agent-id="{{ $agent->id }}"
                                                data-reveal-url="{{ route('superadmin.agent-passwords.reveal', $agent) }}"
                                                onclick="toggleRowAgentPassword(this)"
                                                title="Show / Hide Password">
                                            <i class="bi bi-eye" id="agent-pwd-toggle-icon-{{ $agent->id }}"></i>
                                        </button>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-secondary px-2 py-1"
                                                id="agent-pwd-copy-{{ $agent->id }}"
                                                data-agent-id="{{ $agent->id }}"
                                                data-reveal-url="{{ route('superadmin.agent-passwords.reveal', $agent) }}"
                                                onclick="copyRowAgentPassword(this)"
                                                title="Copy Password">
                                            <i class="bi bi-clipboard" id="agent-pwd-copy-icon-{{ $agent->id }}"></i>
                                        </button>
                                    </div>
                                @else
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"
                                          title="Captures automatically on next agent login, or click Set Password">
                                        <i class="bi bi-clock-history me-1"></i>Not captured yet
                                    </span>
                                @endif
                            </td>
                            <td class="text-end pe-3" style="white-space: nowrap;">
                                <div class="d-inline-flex gap-1 align-items-center">
                                    <button type="button"
                                            class="btn btn-sm {{ $hasPassword ? 'btn-outline-dark' : 'btn-dark' }} px-2 py-1"
                                            data-agent-name="{{ $agent->name }}"
                                            data-agent-code="{{ $agent->member_code ?? $agent->agent_id }}"
                                            data-agent-email="{{ $agent->email }}"
                                            data-reset-url="{{ route('superadmin.agent-passwords.reset', $agent) }}"
                                            onclick="openResetAgentPasswordModal(this)"
                                            title="{{ $hasPassword ? 'Reset Password' : 'Set Password' }}">
                                        <i class="bi bi-arrow-repeat me-1"></i>{{ $hasPassword ? 'Reset' : 'Set Password' }}
                                    </button>
                                    <a href="{{ $profileUrl }}" class="btn btn-action" title="View Agent Profile">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-5">
                                <i class="bi bi-key d-block mb-2 text-secondary opacity-50" style="font-size:2.5rem;"></i>
                                <div class="fw-semibold text-heading">No agents match your filters</div>
                                <p class="small text-muted mt-1">Try clearing filters or add a new agent.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($agents->hasPages())
        <div class="card-footer d-flex justify-content-between align-items-center py-2 px-3 border-top">
            <span class="small text-muted">
                Showing {{ $agents->firstItem() }} to {{ $agents->lastItem() }} of {{ $agents->total() }} agents
            </span>
            {{ $agents->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>

@include('superadmin.agent-passwords._reset-modal')
@endsection

@push('scripts')
<script>
(function() {
    const pwdCache = {};

    async function fetchSinglePassword(agentId, url) {
        if (Object.prototype.hasOwnProperty.call(pwdCache, String(agentId))) {
            return pwdCache[String(agentId)];
        }

        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({})
        });

        if (!res.ok) {
            throw new Error('Failed to fetch password');
        }

        const data = await res.json();
        if (data && data.has_password && typeof data.password === 'string') {
            pwdCache[String(agentId)] = data.password;
            return data.password;
        }

        return null;
    }

    function applyRowRevealedState(agentId, password) {
        const display = document.getElementById('agent-pwd-' + agentId);
        const icon = document.getElementById('agent-pwd-toggle-icon-' + agentId);
        if (!display) return;

        display.textContent = password;
        display.dataset.revealed = '1';
        if (icon) icon.className = 'bi bi-eye-slash';
    }

    function applyRowHiddenState(agentId) {
        const display = document.getElementById('agent-pwd-' + agentId);
        const icon = document.getElementById('agent-pwd-toggle-icon-' + agentId);
        if (!display) return;

        display.textContent = '••••••••••••';
        display.dataset.revealed = '0';
        if (icon) icon.className = 'bi bi-eye';
    }

    window.toggleRowAgentPassword = async function(btn) {
        const agentId = btn.dataset.agentId;
        const display = document.getElementById('agent-pwd-' + agentId);
        if (!display) return;

        if (display.dataset.revealed === '1') {
            applyRowHiddenState(agentId);
            return;
        }

        btn.disabled = true;
        try {
            const pwd = await fetchSinglePassword(agentId, btn.dataset.revealUrl);
            if (pwd !== null) {
                applyRowRevealedState(agentId, pwd);
            } else {
                display.textContent = 'Not captured';
            }
        } catch (e) {
            if (window.Toast && typeof window.Toast.error === 'function') {
                window.Toast.error('Unable to retrieve agent password.');
            }
        } finally {
            btn.disabled = false;
        }
    };

    window.copyRowAgentPassword = async function(btn) {
        const agentId = btn.dataset.agentId;
        const icon = document.getElementById('agent-pwd-copy-icon-' + agentId);
        btn.disabled = true;

        try {
            const pwd = await fetchSinglePassword(agentId, btn.dataset.revealUrl);
            if (pwd === null) return;

            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(pwd);
            } else {
                const ta = document.createElement('textarea');
                ta.value = pwd;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
            }

            if (icon) icon.className = 'bi bi-check-lg text-success';
            setTimeout(function() {
                if (icon) icon.className = 'bi bi-clipboard';
            }, 1800);
        } catch (e) {
            if (window.Toast && typeof window.Toast.error === 'function') {
                window.Toast.error('Unable to copy password.');
            }
        } finally {
            btn.disabled = false;
        }
    };

    window.toggleAllPageAgentPasswords = async function(btn) {
        const icon = document.getElementById('btnRevealAllIcon');
        const text = document.getElementById('btnRevealAllText');
        const ids = JSON.parse(btn.dataset.agentIds || '[]');

        if (btn.dataset.revealed === '1') {
            ids.forEach(function(id) {
                applyRowHiddenState(id);
            });
            btn.dataset.revealed = '0';
            if (icon) icon.className = 'bi bi-eye';
            if (text) text.textContent = 'Reveal All on Page';
            return;
        }

        btn.disabled = true;
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(btn.dataset.revealAllUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ agent_ids: ids })
            });

            if (!res.ok) throw new Error('Bulk reveal failed');

            const data = await res.json();
            const map = data.passwords || {};
            ids.forEach(function(id) {
                const entry = map[String(id)];
                if (entry && entry.has_password && typeof entry.password === 'string') {
                    pwdCache[String(id)] = entry.password;
                    applyRowRevealedState(id, entry.password);
                }
            });

            btn.dataset.revealed = '1';
            if (icon) icon.className = 'bi bi-eye-slash';
            if (text) text.textContent = 'Hide All';
        } catch (e) {
            if (window.Toast && typeof window.Toast.error === 'function') {
                window.Toast.error('Unable to reveal passwords.');
            }
        } finally {
            btn.disabled = false;
        }
    };
})();
</script>
@endpush
