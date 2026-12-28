@extends('superadmin.layouts.app')

@section('page-title', 'Collection Agents')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Collection Agents</h1>
        <div class="page-breadcrumb">Pigmi Collection / Dedicated Collection Agents &amp; Activated Normal Agents</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.agents.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-person-vcard me-1"></i> Normal Agents
        </a>
        @if(auth()->user()?->isSuperAdmin())
        <a href="{{ route('superadmin.agent-passwords.index', ['type' => 'pigmi']) }}" class="btn btn-outline-success btn-sm">
            <i class="bi bi-key-fill me-1"></i> Agent Passwords
        </a>
        <a href="{{ route('admin.pigmi.agents.activate-existing') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-person-check me-1"></i> Option A: Activate Existing Agent
        </a>
        <a href="{{ route('admin.pigmi.agents.create-collection-agent') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-person-plus me-1"></i> Option B: Create New Collection Agent
        </a>
        @endif
    </div>
</div>

@include('admin.pigmi._nav')

@if(isset($stats))
<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon dark"><i class="bi bi-person-badge-fill"></i></div>
            <div>
                <div class="stat-value num-tabular">{{ number_format($stats['total_collection_agents']) }}</div>
                <div class="stat-label">Total Collection Agents</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon emerald"><i class="bi bi-wallet2"></i></div>
            <div>
                <div class="stat-value num-tabular">{{ number_format($stats['dedicated_count']) }}</div>
                <div class="stat-label">Dedicated Collection Agents</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-people-fill"></i></div>
            <div>
                <div class="stat-value num-tabular">{{ number_format($stats['dual_role_count']) }}</div>
                <div class="stat-label">Normal Agents + Pigmi</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon emerald"><i class="bi bi-check-circle-fill"></i></div>
            <div>
                <div class="stat-value num-tabular">{{ number_format($stats['enabled_count']) }}</div>
                <div class="stat-label">Pigmi Access Enabled</div>
            </div>
        </div>
    </div>
</div>
@endif

@if(session('generated_pigmi_credentials'))
    @php $creds = session('generated_pigmi_credentials'); @endphp
    <div class="alert alert-success border shadow-sm mb-4">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
            <h6 class="fw-bold mb-0"><i class="bi bi-key-fill me-1"></i> Login details for the new agent</h6>
            <button type="button" class="btn btn-sm btn-outline-dark"
                    data-copy="Agent ID: {{ $creds['agent_id'] }}&#10;Email: {{ $creds['email'] }}&#10;Password: {{ $creds['password'] }}"
                    onclick="navigator.clipboard.writeText(this.dataset.copy).then(() => this.textContent = 'Copied')">
                Copy login details
            </button>
        </div>
        <div class="small">
            <strong>Name:</strong> {{ $creds['name'] }} &bull;
            <strong>Agent ID:</strong> <span class="font-monospace">{{ $creds['agent_id'] }}</span> &bull;
            <strong>Login Email:</strong> <span class="font-monospace">{{ $creds['email'] }}</span> &bull;
            <strong>Password:</strong> <code class="fs-6 px-2 py-1 bg-white border rounded">{{ $creds['password'] }}</code>
            @if($creds['email_dispatched'])
                <span class="badge bg-dark ms-2">Welcome email on its way</span>
            @endif
        </div>
    </div>
@endif

<div class="card mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" action="{{ route('admin.pigmi.agents') }}" class="d-flex gap-2 flex-wrap align-items-end">
            <div style="min-width: 220px;">
                <label class="form-label text-muted small mb-1">Search Agent</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Name, Agent ID, phone...">
            </div>
            <div style="min-width: 170px;">
                <label class="form-label text-muted small mb-1">Agent Mode</label>
                <select name="mode" class="form-select form-select-sm">
                    <option value="">All Modes</option>
                    <option value="existing" {{ request('mode') === 'existing' ? 'selected' : '' }}>Existing Agent (Full + Pigmi)</option>
                    <option value="pigmi_only" {{ request('mode') === 'pigmi_only' ? 'selected' : '' }}>Dedicated (Pigmi Only)</option>
                </select>
            </div>
            <div style="min-width: 140px;">
                <label class="form-label text-muted small mb-1">Permission</label>
                <select name="enabled" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="1" {{ request('enabled') === '1' ? 'selected' : '' }}>Enabled</option>
                    <option value="0" {{ request('enabled') === '0' ? 'selected' : '' }}>Disabled</option>
                </select>
            </div>
            <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i> Filter</button>
            <a href="{{ route('admin.pigmi.agents') }}" class="btn btn-outline-dark btn-sm">Reset</a>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold">Pigmi Collection Agents</h6>
        <span class="small text-muted">{{ $agents->total() }} {{ Str::plural('agent', $agents->total()) }}</span>
    </div>
    <div class="card-body p-0">
        @if($agents->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Agent</th>
                            <th>Type</th>
                            <th>Branch</th>
                            <th class="text-center">Customers</th>
                            <th class="text-end">Per Txn / Daily Limit</th>
                            <th class="text-end">Verified Collection</th>
                            <th>Pigmi Access</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($agents as $agent)
                            @php
                                $setting = $agent->pigmiSetting;
                                $ver = $verifiedTotals->get($agent->id);
                                $pend = (int) ($pendingCounts->get($agent->id) ?? 0);
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('admin.pigmi.agents.show', $agent) }}" class="fw-semibold text-decoration-none text-dark">
                                        {{ $agent->name }}
                                    </a>
                                    <div class="small text-muted font-monospace">{{ $agent->agent_id }} &bull; {{ $agent->phone }}</div>
                                </td>
                                <td>
                                    @if($setting?->is_pigmi_only)
                                        <span class="badge bg-info text-dark">Dedicated Pigmi Only</span>
                                    @else
                                        <span class="badge bg-light text-dark border">Existing Agent</span>
                                    @endif
                                </td>
                                <td>{{ $agent->branch?->name ?? 'Free Field' }}</td>
                                <td class="text-center">
                                    <a href="{{ route('admin.pigmi.customers', ['agent_id' => $agent->id]) }}" class="badge bg-light text-dark border text-decoration-none">
                                        {{ $agent->assigned_customers_count }} customers
                                    </a>
                                </td>
                                <td class="text-end num-tabular small">
                                    <div>Txn: {{ $setting?->per_transaction_limit !== null ? '₹'.number_format((float) $setting->per_transaction_limit, 0) : 'Unlimited' }}</div>
                                    <div class="text-muted">Day: {{ $setting?->daily_collection_limit !== null ? '₹'.number_format((float) $setting->daily_collection_limit, 0) : 'Unlimited' }} ({{ $setting?->daily_transaction_limit !== null ? $setting->daily_transaction_limit.' txns' : 'Unlimited txns' }})</div>
                                </td>
                                <td class="text-end num-tabular">
                                    <div class="fw-bold text-success">₹{{ number_format((float) ($ver?->verified_total ?? 0), 2) }}</div>
                                    @if($pend > 0)
                                        <div class="small text-warning-emphasis">{{ $pend }} pending</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $setting?->is_pigmi_enabled ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $setting?->is_pigmi_enabled ? 'Enabled' : 'Disabled' }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.pigmi.agents.show', $agent) }}" class="btn btn-dark btn-sm">
                                        <i class="bi bi-eye me-1"></i> View
                                    </a>
                                    <a href="{{ route('admin.pigmi.verifications', ['status' => 'ALL', 'agent_id' => $agent->id]) }}" class="btn btn-outline-dark btn-sm">Collections</a>
                                    @if(auth()->user()?->isSuperAdmin())
                                        <form method="POST" action="{{ route('admin.pigmi.agents.toggle-status', $agent) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm {{ $setting?->is_pigmi_enabled ? 'btn-outline-warning' : 'btn-outline-success' }}">
                                                {{ $setting?->is_pigmi_enabled ? 'Disable' : 'Enable' }}
                                            </button>
                                        </form>
                                        <a href="{{ route('admin.pigmi.limits', ['agent_id' => $agent->id]) }}" class="btn btn-outline-dark btn-sm">Limits</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($agents->hasPages())
                <div class="p-3 border-top">{{ $agents->links() }}</div>
            @endif
        @else
            <div class="p-5 text-center text-muted">
                No Pigmi collection agents configured yet. Use <strong>Option A (Activate Existing Agent)</strong> or <strong>Option B (Create New Collection Agent)</strong>.
            </div>
        @endif
    </div>
</div>
@endsection
